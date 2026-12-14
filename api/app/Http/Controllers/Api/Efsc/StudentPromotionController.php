<?php

namespace App\Http\Controllers\Api\Efsc;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Services\Roster\StudentPromotionService;
use Illuminate\Http\Request;

/**
 * Year-end roster moves (promote, detain/repeat, graduate) and section transfer.
 *
 * Refresh the AIMS source export and re-import it before promotion day.
 * students.section_id and students.study_group_id remain the current mirror
 * that AIMS writes. Enrollment rows here are admin-only history.
 * Do not edit Aims* importers to perform promotion.
 */
class StudentPromotionController extends Controller
{
    public function options(Request $request)
    {
        $this->authorizeRoster($request);

        return response()->json([
            'years' => AcademicYear::query()->orderByDesc('starts_on')->get(),
            'sections' => Section::query()
                ->with(['schoolClass.area.academicYear:id,name'])
                ->orderBy('name')
                ->get(),
            'study_groups' => StudyGroup::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function preview(Request $request, StudentPromotionService $promotions)
    {
        $this->authorizeRoster($request);
        $data = $this->validatedBatch($request);

        return response()->json(
            $promotions->preview((int) $data['to_academic_year_id'], $data['items'])
        );
    }

    public function promote(Request $request, StudentPromotionService $promotions)
    {
        $this->authorizeRoster($request);
        $data = $this->validatedBatch($request);

        return response()->json(
            $promotions->apply((int) $data['to_academic_year_id'], $data['items'])
        );
    }

    public function rollback(Request $request, StudentPromotionService $promotions)
    {
        $this->authorizeRoster($request);
        $data = $request->validate([
            'batch_uuid' => 'nullable|uuid',
        ]);

        return response()->json($promotions->rollback($data['batch_uuid'] ?? null));
    }

    public function transfer(Request $request, Student $student, StudentPromotionService $promotions)
    {
        $this->authorizeRoster($request);
        $data = $request->validate([
            'section_id' => 'required|integer|exists:sections,id',
            'study_group_id' => 'required|integer|exists:study_groups,id',
            'note' => 'nullable|string|max:1000',
        ]);

        return response()->json($promotions->transfer(
            $student,
            (int) $data['section_id'],
            (int) $data['study_group_id'],
            $data['note'] ?? null,
        ));
    }

    public function drift(Request $request, StudentPromotionService $promotions)
    {
        $this->authorizeRoster($request);

        return response()->json($promotions->drift());
    }

    private function authorizeRoster(Request $request): void
    {
        abort_unless($request->user()->can('manage_student_roster'), 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedBatch(Request $request): array
    {
        return $request->validate([
            'to_academic_year_id' => 'required|integer|exists:academic_years,id',
            'items' => 'required|array|min:1',
            'items.*.student_id' => 'required|integer|distinct|exists:students,id',
            'items.*.action' => 'required|string|in:promote,detain,graduate',
            'items.*.section_id' => 'nullable|integer|exists:sections,id',
            'items.*.study_group_id' => 'nullable|integer|exists:study_groups,id',
            'items.*.note' => 'nullable|string|max:1000',
        ]);
    }
}
