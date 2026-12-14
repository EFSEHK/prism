<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Area;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\StaffAssignment;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffScopeApiTest extends TestCase
{
    use RefreshDatabase;

    private Section $section;

    private Section $otherSection;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('teacher', 'web');
        Role::findOrCreate('superadmin', 'web');
        foreach (['mark_attendance', 'view_attendance_reports', 'verify_attendance'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        Role::findByName('teacher', 'web')->givePermissionTo([
            'mark_attendance', 'view_attendance_reports',
        ]);

        $year = AcademicYear::query()->create([
            'name' => '2026-27',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'is_current' => true,
        ]);
        $area = Area::query()->create(['academic_year_id' => $year->id, 'name' => 'Middle']);
        $class = SchoolClass::query()->create(['area_id' => $area->id, 'name' => '6']);
        $this->section = Section::query()->create(['school_class_id' => $class->id, 'name' => 'A']);
        $this->otherSection = Section::query()->create(['school_class_id' => $class->id, 'name' => 'B']);

        $this->teacher = User::factory()->create();
        $this->teacher->syncRoles(['teacher']);
    }

    public function test_log_only_allows_unassigned_teacher(): void
    {
        config(['efsc.staff_scope_enforce' => false]);
        Log::spy();
        Sanctum::actingAs($this->teacher);

        $this->getJson('/api/efsc/attendance/summary?section_id='.$this->otherSection->id)
            ->assertOk();

        Log::shouldHaveReceived('info')->withArgs(function ($message) {
            return $message === 'staff_scope.would_deny';
        })->atLeast()->once();
    }

    public function test_enforce_denies_unassigned_teacher(): void
    {
        config(['efsc.staff_scope_enforce' => true]);
        Sanctum::actingAs($this->teacher);

        $this->getJson('/api/efsc/attendance/summary?section_id='.$this->otherSection->id)
            ->assertForbidden();
    }

    public function test_enforce_allows_assigned_teacher(): void
    {
        config(['efsc.staff_scope_enforce' => true]);
        StaffAssignment::query()->create([
            'user_id' => $this->teacher->id,
            'role_in_class' => 'teacher',
            'section_id' => $this->section->id,
        ]);
        Sanctum::actingAs($this->teacher);

        $this->getJson('/api/efsc/attendance/summary?section_id='.$this->section->id)
            ->assertOk();
    }

    public function test_monthly_report_scoped_for_staff(): void
    {
        config(['efsc.staff_scope_enforce' => true]);
        $sg = StudyGroup::query()->create([
            'name' => 'G',
            'school_class_id' => $this->section->school_class_id,
        ]);
        $student = Student::query()->create([
            'first_name' => 'Ali',
            'last_name' => 'Khan',
            'admission_no' => 'ADM-1',
            'section_id' => $this->otherSection->id,
            'study_group_id' => $sg->id,
        ]);
        Sanctum::actingAs($this->teacher);

        $this->getJson('/api/efsc/attendance/reports/monthly?student_id='.$student->id.'&month=2026-06')
            ->assertForbidden();
    }
}
