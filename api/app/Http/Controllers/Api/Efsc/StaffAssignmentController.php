<?php

namespace App\Http\Controllers\Api\Efsc;

use App\Http\Controllers\Controller;
use App\Models\AttendanceBatch;
use App\Models\HomeworkPost;
use App\Models\StaffAssignment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StaffAssignmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->can('manage_academic_structure')
                || app(\App\Services\FeatureAccess::class)->canRead($request->user(), 'configuration'),
            403
        );

        $data = $request->validate([
            'user_id' => 'nullable|exists:users,id',
            'section_id' => 'nullable|exists:sections,id',
            'subject_id' => 'nullable|exists:subjects,id',
            'study_group_id' => 'nullable|exists:study_groups,id',
            'school_class_id' => 'nullable|exists:school_classes,id',
            'area_id' => 'nullable|exists:areas,id',
        ]);

        $q = StaffAssignment::query()
            ->with([
                'user:id,name,email',
                'area:id,name',
                'schoolClass:id,name',
                'section:id,name',
                'studyGroup:id,name',
                'subject:id,name,code',
            ])
            ->when(! empty($data['user_id']), fn ($qq) => $qq->where('user_id', $data['user_id']))
            ->when(! empty($data['section_id']), fn ($qq) => $qq->where('section_id', $data['section_id']))
            ->when(! empty($data['subject_id']), fn ($qq) => $qq->where('subject_id', $data['subject_id']))
            ->when(! empty($data['study_group_id']), fn ($qq) => $qq->where('study_group_id', $data['study_group_id']))
            ->when(! empty($data['school_class_id']), fn ($qq) => $qq->where('school_class_id', $data['school_class_id']))
            ->when(! empty($data['area_id']), fn ($qq) => $qq->where('area_id', $data['area_id']))
            ->orderByDesc('id');

        return response()->json($q->paginate(min((int) $request->query('per_page', 50), 100)));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('manage_academic_structure'), 403);

        $data = $request->validate($this->payloadRules());

        $assignment = StaffAssignment::query()->create($data)->load([
            'user:id,name,email',
            'area:id,name',
            'schoolClass:id,name',
            'section:id,name',
            'studyGroup:id,name',
            'subject:id,name,code',
        ]);

        return response()->json($assignment, 201);
    }

    public function update(Request $request, StaffAssignment $staffAssignment): JsonResponse
    {
        abort_unless($request->user()->can('manage_academic_structure'), 403);

        $data = $request->validate($this->payloadRules());
        $staffAssignment->update($data);

        return response()->json($staffAssignment->fresh()->load([
            'user:id,name,email',
            'area:id,name',
            'schoolClass:id,name',
            'section:id,name',
            'studyGroup:id,name',
            'subject:id,name,code',
        ]));
    }

    public function destroy(Request $request, StaffAssignment $staffAssignment): JsonResponse
    {
        abort_unless($request->user()->can('manage_academic_structure'), 403);
        $staffAssignment->delete();

        return response()->json(null, 204);
    }

    public function bulkStore(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('manage_academic_structure'), 403);

        $data = $request->validate([
            'user_id' => 'required|exists:users,id',
            'role_in_class' => 'required|string|max:32',
            'assignments' => 'required|array|min:1',
            'assignments.*.area_id' => 'nullable|exists:areas,id',
            'assignments.*.school_class_id' => 'nullable|exists:school_classes,id',
            'assignments.*.section_id' => 'nullable|exists:sections,id',
            'assignments.*.study_group_id' => 'nullable|exists:study_groups,id',
            'assignments.*.subject_id' => 'nullable|exists:subjects,id',
        ]);

        $created = [];
        DB::transaction(function () use ($data, &$created) {
            foreach ($data['assignments'] as $row) {
                $payload = array_merge($row, [
                    'user_id' => $data['user_id'],
                    'role_in_class' => $data['role_in_class'],
                ]);
                $created[] = StaffAssignment::query()->create($payload);
            }
        });

        return response()->json([
            'created' => count($created),
            'assignments' => StaffAssignment::query()
                ->whereIn('id', collect($created)->pluck('id'))
                ->with(['user:id,name,email', 'section:id,name', 'subject:id,name'])
                ->get(),
        ], 201);
    }

    /**
     * Suggest staff_assignments from who marked attendance or posted homework.
     * Read-only; admin confirms via store/bulk.
     */
    public function backfillSuggestions(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('manage_academic_structure'), 403);

        $fromAttendance = AttendanceBatch::query()
            ->whereNotNull('submitted_by_user_id')
            ->whereNotNull('section_id')
            ->select('submitted_by_user_id as user_id', 'section_id')
            ->selectRaw("'teacher' as role_in_class")
            ->selectRaw("'attendance' as source")
            ->groupBy('submitted_by_user_id', 'section_id')
            ->get();

        $fromHomework = HomeworkPost::query()
            ->whereNotNull('created_by_user_id')
            ->where(function ($q) {
                $q->whereNotNull('section_id')->orWhereNotNull('study_group_id');
            })
            ->select('created_by_user_id as user_id', 'section_id', 'study_group_id')
            ->selectRaw("'teacher' as role_in_class")
            ->selectRaw("'homework' as source")
            ->groupBy('created_by_user_id', 'section_id', 'study_group_id')
            ->get();

        $existing = StaffAssignment::query()
            ->get(['user_id', 'section_id', 'study_group_id', 'subject_id'])
            ->map(fn ($a) => $a->user_id.'|'.($a->section_id ?? '').'|'.($a->study_group_id ?? ''))
            ->flip();

        $suggestions = collect($fromAttendance)->merge($fromHomework)
            ->map(function ($row) use ($existing) {
                $key = $row->user_id.'|'.($row->section_id ?? '').'|'.($row->study_group_id ?? '');
                $user = User::query()->find($row->user_id, ['id', 'name', 'email']);

                return [
                    'user_id' => (int) $row->user_id,
                    'user' => $user,
                    'role_in_class' => $row->role_in_class,
                    'section_id' => $row->section_id ? (int) $row->section_id : null,
                    'study_group_id' => isset($row->study_group_id) && $row->study_group_id
                        ? (int) $row->study_group_id
                        : null,
                    'source' => $row->source,
                    'already_assigned' => $existing->has($key),
                ];
            })
            ->unique(fn ($s) => $s['user_id'].'|'.$s['section_id'].'|'.$s['study_group_id'].'|'.$s['source'])
            ->values();

        return response()->json(['suggestions' => $suggestions]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadRules(): array
    {
        return [
            'user_id' => 'required|exists:users,id',
            'role_in_class' => ['required', 'string', 'max:32', Rule::in([
                'teacher', 'class_incharge', 'section_head', 'assistant',
            ])],
            'area_id' => 'nullable|exists:areas,id',
            'school_class_id' => 'nullable|exists:school_classes,id',
            'section_id' => 'nullable|exists:sections,id',
            'study_group_id' => 'nullable|exists:study_groups,id',
            'subject_id' => 'nullable|exists:subjects,id',
        ];
    }
}
