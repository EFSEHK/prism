<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Area;
use App\Models\Assessment;
use App\Models\MarkEntry;
use App\Models\MarkSheet;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReportCardPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $reporter;

    private AcademicYear $pastYear;

    private AcademicYear $currentYear;

    private Section $section;

    private StudyGroup $studyGroup;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('teacher', 'web');
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('parent', 'web');
        Permission::findOrCreate('view_marks_reports', 'web');

        $this->pastYear = AcademicYear::query()->create([
            'name' => '2023-24',
            'starts_on' => '2023-08-01',
            'ends_on' => '2024-06-30',
            'is_current' => false,
        ]);
        $this->currentYear = AcademicYear::query()->create([
            'name' => '2025-26',
            'starts_on' => '2025-08-01',
            'ends_on' => '2026-06-30',
            'is_current' => true,
        ]);
        $area = Area::query()->create([
            'academic_year_id' => $this->currentYear->id,
            'name' => 'Junior',
        ]);
        $class = SchoolClass::query()->create([
            'area_id' => $area->id,
            'name' => 'Grade 4',
        ]);
        $this->section = Section::query()->create([
            'school_class_id' => $class->id,
            'name' => 'A',
        ]);
        $this->studyGroup = StudyGroup::query()->create(['name' => 'Group A']);
        $this->subject = Subject::query()->create(['name' => 'Math', 'code' => 'MTH']);

        $this->reporter = User::factory()->create();
        $this->reporter->syncRoles(['admin']);
        $this->reporter->givePermissionTo('view_marks_reports');
    }

    public function test_report_card_requires_marks_permission(): void
    {
        $parent = User::factory()->create();
        $parent->syncRoles(['parent']);
        $student = $this->student(true);

        Sanctum::actingAs($parent);

        $this->get('/api/efsc/students/'.$student->id.'/report-card')->assertForbidden();
    }

    public function test_past_year_report_card_includes_inactive_student_as_pdf(): void
    {
        $student = $this->student(false);
        $this->marks($student, $this->pastYear, 'Final', 80, 100);

        Sanctum::actingAs($this->reporter);

        $response = $this->get('/api/efsc/students/'.$student->id.'/report-card?academic_year_id='.$this->pastYear->id);

        $response->assertOk();
        $this->assertStringContainsString('pdf', (string) $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_current_year_hides_inactive_student_unless_requested(): void
    {
        $student = $this->student(false);
        $this->marks($student, $this->currentYear, 'Mid', 50, 100);

        Sanctum::actingAs($this->reporter);

        $this->get('/api/efsc/students/'.$student->id.'/report-card?academic_year_id='.$this->currentYear->id)
            ->assertNotFound();

        $this->get('/api/efsc/students/'.$student->id.'/report-card?academic_year_id='.$this->currentYear->id.'&include_inactive=1')
            ->assertOk();
    }

    private function student(bool $active): Student
    {
        return Student::query()->create([
            'first_name' => 'Ayesha',
            'last_name' => 'Khan',
            'admission_no' => 'A-'.uniqid(),
            'study_group_id' => $this->studyGroup->id,
            'section_id' => $this->section->id,
            'is_active' => $active,
        ]);
    }

    private function marks(Student $student, AcademicYear $year, string $name, float $obtained, float $max): void
    {
        $assessment = Assessment::query()->create([
            'academic_year_id' => $year->id,
            'type' => 'exam',
            'name' => $name,
            'held_on' => $year->starts_on,
        ]);
        $sheet = MarkSheet::query()->create([
            'assessment_id' => $assessment->id,
            'study_group_id' => $this->studyGroup->id,
            'subject_id' => $this->subject->id,
            'status' => 'verified',
        ]);
        MarkEntry::query()->create([
            'mark_sheet_id' => $sheet->id,
            'student_id' => $student->id,
            'marks_obtained' => $obtained,
            'max_marks' => $max,
        ]);
    }
}
