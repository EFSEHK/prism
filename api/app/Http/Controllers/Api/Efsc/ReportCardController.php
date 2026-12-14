<?php

namespace App\Http\Controllers\Api\Efsc;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\MarkEntry;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Services\Reports\ReportScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class ReportCardController extends Controller
{
    public function show(Request $request, Student $student, ReportScope $scope)
    {
        abort_unless($request->user()->can('view_marks_reports'), 403);

        $filters = $request->validate([
            'academic_year_id' => 'nullable|integer|exists:academic_years,id',
            'as_of_year' => 'nullable|integer|exists:academic_years,id',
            'include_inactive' => 'nullable|boolean',
        ]);

        $year = null;
        $yearId = $filters['academic_year_id'] ?? $filters['as_of_year'] ?? null;
        if ($yearId) {
            $year = AcademicYear::query()->find($yearId);
        }

        $includeInactive = ! empty($filters['include_inactive'])
            || ($year !== null && ! $year->is_current);

        if (! $student->is_active && ! $includeInactive) {
            abort(404);
        }

        $scope->assertStudentAccess($request->user(), (int) $student->id);

        $student->load(['section.schoolClass', 'studyGroup']);

        $entries = MarkEntry::query()
            ->with(['markSheet.subject', 'markSheet.assessment'])
            ->where('student_id', $student->id)
            ->whereHas('markSheet.assessment', function ($query) use ($year) {
                if ($year) {
                    $query->where('academic_year_id', $year->id);
                }
            })
            ->get()
            ->sortBy(fn (MarkEntry $entry) => sprintf(
                '%s-%s',
                $entry->markSheet?->assessment?->name ?? '',
                $entry->markSheet?->subject?->name ?? ''
            ))
            ->values();

        $settings = SchoolSetting::current();
        $passMark = (int) $settings->pass_mark;

        $rows = $entries->map(function (MarkEntry $entry) use ($passMark) {
            $max = (float) $entry->max_marks;
            $obtained = $entry->marks_obtained === null ? null : (float) $entry->marks_obtained;
            $percent = ($obtained !== null && $max > 0) ? round(($obtained * 100) / $max, 1) : null;

            return [
                'assessment' => $entry->markSheet?->assessment?->name,
                'subject' => $entry->markSheet?->subject?->name,
                'marks_obtained' => $obtained,
                'max_marks' => $max,
                'percent' => $percent,
                'passed' => $percent !== null && $percent >= $passMark,
            ];
        });

        activity('report-export')
            ->causedBy($request->user())
            ->withProperties([
                'report' => 'report-card',
                'student_id' => $student->id,
                'academic_year_id' => $year?->id,
                'include_inactive' => $includeInactive,
            ])
            ->log('Downloaded report card');

        $pdf = Pdf::loadView('reports.report-card', [
            'student' => $student,
            'year' => $year,
            'settings' => $settings,
            'rows' => $rows,
            'passMark' => $passMark,
            'includeInactive' => $includeInactive,
        ]);

        $filename = 'report-card-'.($student->admission_no ?: $student->id).'.pdf';

        return $pdf->download($filename);
    }
}
