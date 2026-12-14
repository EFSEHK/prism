<?php

namespace App\Http\Controllers\Api\Efsc;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\FeeVoucher;
use App\Models\MarkEntry;
use App\Models\SchoolSetting;
use App\Models\Section;
use App\Models\Student;
use App\Services\Reports\ReportScope;
use App\Support\CsvFormulaSanitizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\LazyCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Web reports. Each report is permission-gated. Current operations default to
 * active students. A past academic year (academic_year_id / as_of_year, or an
 * as_of date inside a non-current year) includes inactive students, as does
 * include_inactive=1. Scoped staff are limited to assignments when
 * STAFF_SCOPE_ENFORCE is on; otherwise scope stays log-only via ReportScope.
 */
class ReportController extends Controller
{
    public function attendanceBelowThreshold(Request $request, ReportScope $scope)
    {
        abort_unless($request->user()->can('view_attendance_reports'), 403);

        $filters = $this->validatedFilters($request);
        $this->assertRequestedScope($request, $scope, forFees: false);

        $settings = SchoolSetting::current();
        $threshold = (int) $settings->attendance_threshold_percent;
        [$year, $from, $to] = $this->window($filters);
        $includeInactive = $this->includeInactive($filters, $year);

        $counts = AttendanceRecord::query()
            ->join('attendance_batches', 'attendance_records.attendance_batch_id', '=', 'attendance_batches.id')
            ->where('attendance_batches.status', 'verified')
            ->when($from, fn ($q) => $q->whereDate('attendance_batches.date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('attendance_batches.date', '<=', $to))
            ->groupBy('attendance_records.student_id')
            ->select('attendance_records.student_id')
            ->selectRaw("SUM(CASE WHEN attendance_records.status = 'present' THEN 1 ELSE 0 END) as present_count")
            ->selectRaw("SUM(CASE WHEN attendance_records.status = 'absent' THEN 1 ELSE 0 END) as absent_count")
            ->selectRaw("SUM(CASE WHEN attendance_records.status = 'leave' THEN 1 ELSE 0 END) as leave_count");

        $query = Student::query()
            ->joinSub($counts, 'att', fn ($join) => $join->on('students.id', '=', 'att.student_id'))
            ->select([
                'students.id',
                'students.first_name',
                'students.last_name',
                'students.admission_no',
                'students.is_active',
            ])
            ->selectRaw('att.present_count as present_count')
            ->selectRaw('att.absent_count as absent_count')
            ->selectRaw('att.leave_count as leave_count')
            ->orderBy('students.id');

        $this->applyStudentFilters($query, $filters, $includeInactive);
        $this->constrainStudents($query, $request, $scope, forFees: false);

        $headers = [
            'student_id', 'admission_no', 'first_name', 'last_name', 'is_active',
            'present', 'absent', 'leave', 'percent', 'threshold_percent',
        ];

        $rows = $query->cursor()->map(function (Student $student) use ($threshold) {
            $present = (int) $student->present_count;
            $absent = (int) $student->absent_count;
            $leave = (int) $student->leave_count;
            $total = $present + $absent + $leave;
            if ($total === 0) {
                return null;
            }
            $percent = round(($present * 100) / $total, 1);
            if ($percent >= $threshold) {
                return null;
            }

            return [
                'student_id' => $student->id,
                'admission_no' => $student->admission_no,
                'first_name' => $student->first_name,
                'last_name' => $student->last_name,
                'is_active' => (bool) $student->is_active,
                'present' => $present,
                'absent' => $absent,
                'leave' => $leave,
                'percent' => $percent,
                'threshold_percent' => $threshold,
            ];
        })->filter();

        return $this->respond($request, 'attendance-below-threshold', $headers, $rows, [
            'school_name' => $settings->school_name,
            'address' => $settings->address,
            'threshold_percent' => $threshold,
            'include_inactive' => $includeInactive,
            'academic_year_id' => $year?->id,
            'from' => $from,
            'to' => $to,
        ]);
    }

    public function classResult(Request $request, ReportScope $scope)
    {
        abort_unless($request->user()->can('view_marks_reports'), 403);

        $filters = $this->validatedFilters($request);
        $this->assertRequestedScope($request, $scope, forFees: false);

        $settings = SchoolSetting::current();
        $passMark = (int) $settings->pass_mark;
        [$year, $from, $to] = $this->window($filters);
        $includeInactive = $this->includeInactive($filters, $year);

        $query = MarkEntry::query()
            ->join('students', 'mark_entries.student_id', '=', 'students.id')
            ->join('mark_sheets', 'mark_entries.mark_sheet_id', '=', 'mark_sheets.id')
            ->join('assessments', 'mark_sheets.assessment_id', '=', 'assessments.id')
            ->join('subjects', 'mark_sheets.subject_id', '=', 'subjects.id')
            ->whereNull('students.deleted_at')
            ->whereNull('mark_sheets.deleted_at')
            ->whereNull('assessments.deleted_at')
            ->select([
                'mark_entries.id',
                'students.id as student_id',
                'students.admission_no',
                'students.first_name',
                'students.last_name',
                'students.is_active',
                'assessments.name as assessment_name',
                'subjects.name as subject_name',
                'mark_entries.marks_obtained',
                'mark_entries.max_marks',
            ])
            ->orderBy('mark_entries.id');

        if ($year) {
            $query->where('assessments.academic_year_id', $year->id);
        }
        if (! empty($filters['assessment_id'])) {
            $query->where('mark_sheets.assessment_id', (int) $filters['assessment_id']);
        }
        if (! empty($filters['subject_id'])) {
            $query->where('mark_sheets.subject_id', (int) $filters['subject_id']);
        }
        if (! empty($filters['study_group_id'])) {
            $query->where('mark_sheets.study_group_id', (int) $filters['study_group_id']);
        }
        if ($from) {
            $query->where(function ($q) use ($from) {
                $q->whereNull('assessments.held_on')->orWhereDate('assessments.held_on', '>=', $from);
            });
        }
        if ($to) {
            $query->where(function ($q) use ($to) {
                $q->whereNull('assessments.held_on')->orWhereDate('assessments.held_on', '<=', $to);
            });
        }

        $this->applyStudentFilters($query, $filters, $includeInactive);
        $this->constrainStudents($query, $request, $scope, forFees: false);

        $headers = [
            'student_id', 'admission_no', 'first_name', 'last_name', 'is_active',
            'assessment', 'subject', 'marks_obtained', 'max_marks', 'percent', 'pass_mark', 'passed',
        ];

        $rows = $query->cursor()->map(function (MarkEntry $entry) use ($passMark) {
            $max = (float) $entry->max_marks;
            $obtained = $entry->marks_obtained === null ? null : (float) $entry->marks_obtained;
            $percent = ($obtained !== null && $max > 0) ? round(($obtained * 100) / $max, 1) : null;

            return [
                'student_id' => (int) $entry->student_id,
                'admission_no' => $entry->admission_no,
                'first_name' => $entry->first_name,
                'last_name' => $entry->last_name,
                'is_active' => (bool) $entry->is_active,
                'assessment' => $entry->assessment_name,
                'subject' => $entry->subject_name,
                'marks_obtained' => $obtained,
                'max_marks' => $max,
                'percent' => $percent,
                'pass_mark' => $passMark,
                'passed' => $percent !== null && $percent >= $passMark,
            ];
        });

        return $this->respond($request, 'class-result', $headers, $rows, [
            'school_name' => $settings->school_name,
            'address' => $settings->address,
            'pass_mark' => $passMark,
            'include_inactive' => $includeInactive,
            'academic_year_id' => $year?->id,
            'from' => $from,
            'to' => $to,
        ]);
    }

    public function feeDefaulters(Request $request, ReportScope $scope)
    {
        abort_unless($request->user()->can('view_fee_accounting'), 403);

        $filters = $this->validatedFilters($request);
        $this->assertRequestedScope($request, $scope, forFees: true);

        $settings = SchoolSetting::current();
        [$year, $from, $to] = $this->window($filters);
        $includeInactive = $this->includeInactive($filters, $year);

        $query = FeeVoucher::query()
            ->join('students', 'fee_vouchers.student_id', '=', 'students.id')
            ->whereNull('students.deleted_at')
            ->where('fee_vouchers.payment_status', '!=', 'paid')
            ->where('fee_vouchers.total_due', '>', 0)
            ->whereColumn('fee_vouchers.total_paid', '<', 'fee_vouchers.total_due')
            ->select([
                'fee_vouchers.id',
                'students.id as student_id',
                'students.admission_no',
                'students.first_name',
                'students.last_name',
                'students.is_active',
                'fee_vouchers.voucher_no',
                'fee_vouchers.title',
                'fee_vouchers.payment_status',
                'fee_vouchers.total_due',
                'fee_vouchers.total_paid',
            ])
            ->orderBy('fee_vouchers.id');

        if ($from || $to) {
            $query->where(function ($outer) use ($from, $to) {
                $outer->where(function ($q) use ($from, $to) {
                    $q->whereNotNull('fee_vouchers.voucher_month');
                    if ($from) {
                        $q->whereDate('fee_vouchers.voucher_month', '>=', $from);
                    }
                    if ($to) {
                        $q->whereDate('fee_vouchers.voucher_month', '<=', $to);
                    }
                })->orWhere(function ($q) use ($from, $to) {
                    $q->whereNotNull('fee_vouchers.due_date');
                    if ($from) {
                        $q->whereDate('fee_vouchers.due_date', '>=', $from);
                    }
                    if ($to) {
                        $q->whereDate('fee_vouchers.due_date', '<=', $to);
                    }
                });
            });
        }

        $this->applyStudentFilters($query, $filters, $includeInactive);
        $this->constrainStudents($query, $request, $scope, forFees: true);

        $headers = [
            'student_id', 'admission_no', 'first_name', 'last_name', 'is_active',
            'voucher_id', 'voucher_no', 'title', 'payment_status', 'total_due', 'total_paid', 'balance',
        ];

        $rows = $query->cursor()->map(function (FeeVoucher $voucher) {
            $due = (float) $voucher->total_due;
            $paid = (float) $voucher->total_paid;

            return [
                'student_id' => (int) $voucher->student_id,
                'admission_no' => $voucher->admission_no,
                'first_name' => $voucher->first_name,
                'last_name' => $voucher->last_name,
                'is_active' => (bool) $voucher->is_active,
                'voucher_id' => $voucher->id,
                'voucher_no' => $voucher->voucher_no,
                'title' => $voucher->title,
                'payment_status' => $voucher->payment_status,
                'total_due' => $due,
                'total_paid' => $paid,
                'balance' => round($due - $paid, 2),
            ];
        });

        return $this->respond($request, 'fee-defaulters', $headers, $rows, [
            'school_name' => $settings->school_name,
            'address' => $settings->address,
            'include_inactive' => $includeInactive,
            'academic_year_id' => $year?->id,
            'from' => $from,
            'to' => $to,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'format' => 'nullable|in:json,csv',
            'include_inactive' => 'nullable|boolean',
            'academic_year_id' => 'nullable|integer|exists:academic_years,id',
            'as_of_year' => 'nullable|integer|exists:academic_years,id',
            'as_of' => 'nullable|date',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'section_id' => 'nullable|integer|exists:sections,id',
            'school_class_id' => 'nullable|integer|exists:school_classes,id',
            'area_id' => 'nullable|integer|exists:areas,id',
            'study_group_id' => 'nullable|integer|exists:study_groups,id',
            'subject_id' => 'nullable|integer|exists:subjects,id',
            'assessment_id' => 'nullable|integer|exists:assessments,id',
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: ?AcademicYear, 1: ?string, 2: ?string}
     */
    private function window(array $filters): array
    {
        $year = null;
        $yearId = $filters['academic_year_id'] ?? $filters['as_of_year'] ?? null;
        if ($yearId) {
            $year = AcademicYear::query()->find($yearId);
        } elseif (! empty($filters['as_of'])) {
            $year = AcademicYear::query()
                ->whereDate('starts_on', '<=', $filters['as_of'])
                ->whereDate('ends_on', '>=', $filters['as_of'])
                ->orderByDesc('is_current')
                ->first();
        }

        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;

        if ($year) {
            $yearFrom = $year->starts_on->toDateString();
            $yearTo = $year->ends_on->toDateString();
            $from = $from ? max($from, $yearFrom) : $yearFrom;
            $to = $to ? min($to, $yearTo) : $yearTo;
        }

        if (! empty($filters['as_of'])) {
            $to = $to ? min($to, $filters['as_of']) : $filters['as_of'];
        }

        return [$year, $from, $to];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function includeInactive(array $filters, ?AcademicYear $year): bool
    {
        if (! empty($filters['include_inactive'])) {
            return true;
        }

        return $year !== null && ! $year->is_current;
    }

    /**
     * @param  Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyStudentFilters(Builder $query, array $filters, bool $includeInactive): void
    {
        if (! $includeInactive) {
            $query->where('students.is_active', true);
        }

        if (! empty($filters['section_id'])) {
            $query->where('students.section_id', (int) $filters['section_id']);
        }

        if (! empty($filters['school_class_id'])) {
            $sectionIds = Section::query()
                ->where('school_class_id', (int) $filters['school_class_id'])
                ->pluck('id');
            $query->whereIn('students.section_id', $sectionIds);
        } elseif (! empty($filters['area_id'])) {
            $sectionIds = Section::query()
                ->whereHas('schoolClass', fn ($q) => $q->where('area_id', (int) $filters['area_id']))
                ->pluck('id');
            $query->whereIn('students.section_id', $sectionIds);
        }
    }

    private function assertRequestedScope(Request $request, ReportScope $scope, bool $forFees): void
    {
        $user = $request->user();
        if ($scope->isUnscoped($user, $forFees)) {
            return;
        }

        if ($request->filled('section_id')) {
            $scope->assertSectionAccess($user, (int) $request->query('section_id'));
        }
        if ($request->filled('study_group_id')) {
            $scope->assertStudyGroupAccess($user, (int) $request->query('study_group_id'));
        }
        if ($request->filled('school_class_id') || $request->filled('area_id')) {
            $scope->assertAreaOrClassAccess(
                $user,
                $request->filled('area_id') ? (int) $request->query('area_id') : null,
                $request->filled('school_class_id') ? (int) $request->query('school_class_id') : null,
            );
        }
    }

    /**
     * @param  Builder<\Illuminate\Database\Eloquent\Model>  $query
     */
    private function constrainStudents(Builder $query, Request $request, ReportScope $scope, bool $forFees): void
    {
        $user = $request->user();
        if ($scope->isUnscoped($user, $forFees) || ! $scope->enforceEnabled()) {
            return;
        }

        $sectionIds = $scope->assignedSectionIds($user);
        $studyGroupIds = $scope->assignedStudyGroupIds($user);
        if ($sectionIds === [] && $studyGroupIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function ($inner) use ($sectionIds, $studyGroupIds) {
            if ($sectionIds !== []) {
                $inner->orWhereIn('students.section_id', $sectionIds);
            }
            if ($studyGroupIds !== []) {
                $inner->orWhereIn('students.study_group_id', $studyGroupIds);
            }
        });
    }

    /**
     * @param  LazyCollection<int, array<string, mixed>|null>  $rows
     * @param  list<string>  $headers
     * @param  array<string, mixed>  $meta
     */
    private function respond(Request $request, string $report, array $headers, LazyCollection $rows, array $meta): \Illuminate\Http\JsonResponse|StreamedResponse
    {
        $format = strtolower((string) $request->query('format', 'json'));
        if ($format === 'csv') {
            activity('report-export')
                ->causedBy($request->user())
                ->withProperties([
                    'report' => $report,
                    'format' => 'csv',
                ])
                ->log('Exported '.$report);

            return response()->streamDownload(function () use ($headers, $rows) {
                $out = fopen('php://output', 'w');
                fputcsv($out, $headers);
                foreach ($rows as $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $line = [];
                    foreach ($headers as $key) {
                        $line[] = CsvFormulaSanitizer::cell($row[$key] ?? '');
                    }
                    fputcsv($out, $line);
                }
                fclose($out);
            }, $report.'.csv', [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }

        $data = $rows->values()->all();

        return response()->json([
            'data' => $data,
            'meta' => array_merge($meta, [
                'report' => $report,
                'count' => count($data),
            ]),
        ]);
    }
}
