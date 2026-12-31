<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Area;
use App\Models\Assessment;
use App\Models\AttendanceBatch;
use App\Models\AttendanceRecord;
use App\Models\FeeVoucher;
use App\Models\MarkEntry;
use App\Models\MarkSheet;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Section;
use App\Models\StaffAssignment;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReportApiTest extends TestCase
{
    use RefreshDatabase;

    private User $reporter;

    private Section $section;

    private StudyGroup $studyGroup;

    private AcademicYear $pastYear;

    private AcademicYear $currentYear;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['teacher', 'accountant', 'admin', 'parent'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        foreach (['view_attendance_reports', 'view_marks_reports', 'view_fee_accounting'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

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

        $this->reporter = User::factory()->create();
        $this->reporter->syncRoles(['teacher']);
        $this->reporter->givePermissionTo([
            'view_attendance_reports',
            'view_marks_reports',
            'view_fee_accounting',
        ]);
    }

    public function test_reports_are_permission_gated(): void
    {
        $parent = User::factory()->create();
        $parent->syncRoles(['parent']);
        Sanctum::actingAs($parent);

        $this->getJson('/api/efsc/reports/attendance-below-threshold')->assertForbidden();
        $this->getJson('/api/efsc/reports/class-result')->assertForbidden();
        $this->getJson('/api/efsc/reports/fee-defaulters')->assertForbidden();
    }

    public function test_attendance_default_threshold_excludes_inactive_and_healthy_students(): void
    {
        $low = $this->student('Low', 'Attend', true);
        $high = $this->student('High', 'Attend', true);
        $inactive = $this->student('Old', 'Attend', false);
        $this->mark($low, '2025-09-01', 'absent');
        $this->mark($high, '2025-09-02', 'present');
        $this->mark($inactive, '2025-09-03', 'absent');

        Sanctum::actingAs($this->reporter);
        $response = $this->getJson('/api/efsc/reports/attendance-below-threshold');

        $response->assertOk();
        $response->assertJsonPath('meta.threshold_percent', 75);
        $ids = collect($response->json('data'))->pluck('student_id');
        $this->assertTrue($ids->contains($low->id));
        $this->assertFalse($ids->contains($high->id));
        $this->assertFalse($ids->contains($inactive->id));
        $this->assertDatabaseCount('school_settings', 0);
    }

    public function test_past_academic_year_includes_inactive_students(): void
    {
        $inactive = $this->student('Grad', 'Year', false);
        $this->mark($inactive, '2023-09-04', 'absent');

        Sanctum::actingAs($this->reporter);
        $hidden = $this->getJson('/api/efsc/reports/attendance-below-threshold');
        $this->assertFalse(collect($hidden->json('data'))->pluck('student_id')->contains($inactive->id));

        $shown = $this->getJson('/api/efsc/reports/attendance-below-threshold?academic_year_id='.$this->pastYear->id);
        $shown->assertOk();
        $this->assertTrue($shown->json('meta.include_inactive'));
        $this->assertTrue(collect($shown->json('data'))->pluck('student_id')->contains($inactive->id));
    }

    public function test_current_year_stays_active_only_until_include_inactive(): void
    {
        $inactive = $this->student('Still', 'Here', false);
        $this->mark($inactive, '2025-10-01', 'absent');

        Sanctum::actingAs($this->reporter);
        $current = $this->getJson('/api/efsc/reports/attendance-below-threshold?academic_year_id='.$this->currentYear->id);
        $this->assertFalse($current->json('meta.include_inactive'));
        $this->assertFalse(collect($current->json('data'))->pluck('student_id')->contains($inactive->id));

        $forced = $this->getJson('/api/efsc/reports/attendance-below-threshold?include_inactive=1');
        $this->assertTrue(collect($forced->json('data'))->pluck('student_id')->contains($inactive->id));
    }

    public function test_saved_threshold_changes_who_is_below(): void
    {
        $student = $this->student('Eighty', 'Percent', true);
        $this->mark($student, '2025-09-10', 'present');
        $this->mark($student, '2025-09-11', 'present');
        $this->mark($student, '2025-09-12', 'present');
        $this->mark($student, '2025-09-13', 'present');
        $this->mark($student, '2025-09-14', 'absent');

        Sanctum::actingAs($this->reporter);
        $default = collect($this->getJson('/api/efsc/reports/attendance-below-threshold')->json('data'))->pluck('student_id');
        $this->assertFalse($default->contains($student->id));

        SchoolSetting::query()->create([
            'school_name' => 'EFSC',
            'attendance_threshold_percent' => 90,
            'pass_mark' => 40,
        ]);

        $raised = $this->getJson('/api/efsc/reports/attendance-below-threshold');
        $raised->assertJsonPath('meta.threshold_percent', 90);
        $raised->assertJsonPath('meta.school_name', 'EFSC');
        $this->assertTrue(collect($raised->json('data'))->pluck('student_id')->contains($student->id));
    }

    public function test_csv_export_sanitizes_formulas_and_records_who_exported(): void
    {
        $student = $this->student('=1+1', 'Sheet', true);
        $this->mark($student, '2025-09-20', 'absent');

        Sanctum::actingAs($this->reporter);
        $response = $this->get('/api/efsc/reports/attendance-below-threshold?format=csv');

        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringContainsString('first_name', $csv);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'report-export',
            'description' => 'Exported attendance-below-threshold',
            'causer_id' => $this->reporter->id,
        ]);
    }

    public function test_class_result_uses_pass_mark_default_and_hides_inactive(): void
    {
        $group = $this->studyGroup;
        $subject = Subject::query()->create(['name' => 'Math']);
        $assessment = Assessment::query()->create([
            'academic_year_id' => $this->currentYear->id,
            'type' => 'test',
            'name' => 'Mid',
            'held_on' => '2025-11-01',
        ]);
        $sheet = MarkSheet::query()->create([
            'assessment_id' => $assessment->id,
            'study_group_id' => $group->id,
            'subject_id' => $subject->id,
            'status' => 'verified',
        ]);
        $pass = $this->student('Pass', 'Mark', true);
        $fail = $this->student('Fail', 'Mark', true);
        $gone = $this->student('Gone', 'Mark', false);
        $this->entry($sheet, $pass, 40, 100);
        $this->entry($sheet, $fail, 39, 100);
        $this->entry($sheet, $gone, 10, 100);

        Sanctum::actingAs($this->reporter);
        $response = $this->getJson('/api/efsc/reports/class-result');
        $response->assertOk()->assertJsonPath('meta.pass_mark', 40);

        $byStudent = collect($response->json('data'))->keyBy('student_id');
        $this->assertTrue($byStudent[$pass->id]['passed']);
        $this->assertFalse($byStudent[$fail->id]['passed']);
        $this->assertFalse($byStudent->has($gone->id));

        $withInactive = $this->getJson('/api/efsc/reports/class-result?include_inactive=1');
        $this->assertTrue(collect($withInactive->json('data'))->pluck('student_id')->contains($gone->id));
    }

    public function test_fee_defaulters_skip_paid_and_fail_closed_without_assignment(): void
    {
        $owing = $this->student('Owe', 'Fee', true);
        $settled = $this->student('Paid', 'Fee', true);
        $this->voucher($owing, 'unpaid', 100, 0);
        $this->voucher($settled, 'paid', 100, 100);

        config(['efsc.staff_scope_enforce' => true]);
        Sanctum::actingAs($this->reporter);

        $this->getJson('/api/efsc/reports/fee-defaulters')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        StaffAssignment::query()->create([
            'user_id' => $this->reporter->id,
            'role_in_class' => 'teacher',
            'section_id' => $this->section->id,
        ]);

        $scoped = $this->getJson('/api/efsc/reports/fee-defaulters');
        $ids = collect($scoped->json('data'))->pluck('student_id');
        $this->assertTrue($ids->contains($owing->id));
        $this->assertFalse($ids->contains($settled->id));

        $accountant = User::factory()->create();
        $accountant->syncRoles(['accountant']);
        $accountant->givePermissionTo('view_fee_accounting');
        Sanctum::actingAs($accountant);
        config(['efsc.staff_scope_enforce' => true]);

        $wide = collect($this->getJson('/api/efsc/reports/fee-defaulters')->json('data'))->pluck('student_id');
        $this->assertTrue($wide->contains($owing->id));
    }

    public function test_past_year_fee_defaulters_include_inactive(): void
    {
        $inactive = $this->student('Left', 'Owing', false);
        $this->voucher($inactive, 'unpaid', 80, 10, '2023-09-01');

        Sanctum::actingAs($this->reporter);
        $current = collect($this->getJson('/api/efsc/reports/fee-defaulters')->json('data'))->pluck('student_id');
        $this->assertFalse($current->contains($inactive->id));

        $past = collect($this->getJson('/api/efsc/reports/fee-defaulters?as_of_year='.$this->pastYear->id)->json('data'))->pluck('student_id');
        $this->assertTrue($past->contains($inactive->id));
    }

    private function student(string $first, string $last, bool $active): Student
    {
        return Student::query()->create([
            'first_name' => $first,
            'last_name' => $last,
            'admission_no' => $first.'-'.$last,
            'section_id' => $this->section->id,
            'study_group_id' => $this->studyGroup->id,
            'is_active' => $active,
        ]);
    }

    private function mark(Student $student, string $date, string $status): void
    {
        $batch = AttendanceBatch::query()->create([
            'section_id' => $this->section->id,
            'date' => $date,
            'status' => 'verified',
            'submitted_by_user_id' => $this->reporter->id,
        ]);
        AttendanceRecord::query()->create([
            'attendance_batch_id' => $batch->id,
            'student_id' => $student->id,
            'status' => $status,
        ]);
    }

    private function entry(MarkSheet $sheet, Student $student, float $obtained, float $max): void
    {
        MarkEntry::query()->create([
            'mark_sheet_id' => $sheet->id,
            'student_id' => $student->id,
            'marks_obtained' => $obtained,
            'max_marks' => $max,
        ]);
    }

    private function voucher(Student $student, string $status, float $due, float $paid, ?string $month = null): void
    {
        FeeVoucher::query()->create([
            'student_id' => $student->id,
            'title' => 'Fee',
            'payment_status' => $status,
            'total_due' => $due,
            'total_paid' => $paid,
            'voucher_month' => $month,
            'submission_status' => 'pending',
        ]);
    }
}
