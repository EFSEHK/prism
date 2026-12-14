<?php

namespace App\Http\Controllers\Api\Efsc;

use App\Http\Controllers\Controller;
use App\Models\FeeDeposit;
use App\Services\Reports\ReportScope;
use Illuminate\Http\Request;

/**
 * Read-only fee deposits (writes stay on the AIMS importer).
 *
 * Parents see deposits for their own children, including inactive students.
 * Staff need manage_fee_vouchers or view_fee_accounting. When staff scope
 * enforcement is on, staff who are not fee-unscoped (accountant, admin,
 * principal, and the other unscoped roles) only see assigned sections
 * and study groups.
 *
 * Staff query filters: student_id, section_id, payment_status, from, to
 * (fee_date), active_only (hides inactive students; default keeps historical
 * deposits). Parents may narrow by date, payment_status, student_id, and
 * section_id, but active_only is ignored so a child's history stays visible.
 */
class FeeDepositController extends Controller
{
    public function index(Request $request, ReportScope $scope)
    {
        $filters = $request->validate([
            'student_id' => 'nullable|integer',
            'section_id' => 'nullable|integer',
            'payment_status' => 'nullable|string|max:16',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'active_only' => 'nullable|boolean',
            'per_page' => 'nullable|integer|min:1|max:50',
        ]);

        $user = $request->user();
        $isParent = $user->hasRole('parent');

        $q = FeeDeposit::query()->with([
            'student:id,first_name,last_name,admission_no,is_active',
            'feeVoucher:id,student_id,title,payment_status,total_due,total_paid,voucher_no,voucher_month',
        ]);

        if ($isParent) {
            $ids = $user->children()->pluck('students.id');
            $q->whereIn('student_id', $ids);
        } elseif (! $user->can('manage_fee_vouchers') && ! $user->can('view_fee_accounting')) {
            abort(403);
        } elseif (! $scope->isUnscoped($user, forFees: true) && $scope->enforceEnabled()) {
            $sectionIds = $scope->assignedSectionIds($user);
            $studyGroupIds = $scope->assignedStudyGroupIds($user);
            if ($sectionIds === [] && $studyGroupIds === []) {
                $q->whereRaw('1 = 0');
            } else {
                $q->whereHas('student', function ($sq) use ($sectionIds, $studyGroupIds) {
                    $sq->where(function ($inner) use ($sectionIds, $studyGroupIds) {
                        if ($sectionIds !== []) {
                            $inner->orWhereIn('section_id', $sectionIds);
                        }
                        if ($studyGroupIds !== []) {
                            $inner->orWhereIn('study_group_id', $studyGroupIds);
                        }
                    });
                });
            }
        }

        if (! empty($filters['section_id'])) {
            $sectionId = (int) $filters['section_id'];
            if (! $isParent && ! $scope->isUnscoped($user, forFees: true)) {
                $scope->assertSectionAccess($user, $sectionId);
            }
            $q->whereHas('student', fn ($sq) => $sq->where('section_id', $sectionId));
        }

        if (! empty($filters['student_id'])) {
            $q->where('student_id', (int) $filters['student_id']);
        }

        if (! empty($filters['payment_status'])) {
            $status = $filters['payment_status'];
            $q->whereHas('feeVoucher', fn ($vq) => $vq->where('payment_status', $status));
        }

        if (! empty($filters['from'])) {
            $q->whereDate('fee_date', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $q->whereDate('fee_date', '<=', $filters['to']);
        }

        if (! $isParent && $request->boolean('active_only')) {
            $q->whereHas('student', fn ($sq) => $sq->where('is_active', true));
        }

        return response()->json(
            $q->orderByDesc('fee_date')->orderByDesc('id')->paginate(min((int) ($filters['per_page'] ?? 20), 50))
        );
    }
}
