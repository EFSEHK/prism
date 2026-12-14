<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Area;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ParentStudentLinkTest extends TestCase
{
    use RefreshDatabase;

    private User $roster;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('parent', 'web');
        Role::findOrCreate('teacher', 'web');
        Role::findOrCreate('admin', 'web');
        Permission::findOrCreate('manage_student_roster', 'web');

        $year = AcademicYear::query()->create([
            'name' => '2025-26',
            'starts_on' => '2025-08-01',
            'ends_on' => '2026-06-30',
            'is_current' => true,
        ]);
        $area = Area::query()->create(['academic_year_id' => $year->id, 'name' => 'Junior']);
        $class = SchoolClass::query()->create(['area_id' => $area->id, 'name' => 'Grade 4']);
        $section = Section::query()->create(['school_class_id' => $class->id, 'name' => 'A']);
        $group = StudyGroup::query()->create(['name' => 'Group A']);

        $this->student = Student::query()->create([
            'first_name' => 'Inactive',
            'last_name' => 'Child',
            'admission_no' => 'A-LINK-1',
            'study_group_id' => $group->id,
            'section_id' => $section->id,
            'is_active' => false,
        ]);

        $this->roster = User::factory()->create();
        $this->roster->syncRoles(['admin']);
        $this->roster->givePermissionTo('manage_student_roster');
    }

    public function test_roster_manager_can_attach_and_detach_a_parent_including_inactive_students(): void
    {
        $parent = User::factory()->create();
        $parent->syncRoles(['parent']);
        $stranger = User::factory()->create();
        $stranger->syncRoles(['teacher']);

        Sanctum::actingAs($this->roster);

        $this->postJson('/api/efsc/students/'.$this->student->id.'/parents', [
            'parent_user_id' => $stranger->id,
        ])->assertStatus(422);

        $this->postJson('/api/efsc/students/'.$this->student->id.'/parents', [
            'parent_user_id' => $parent->id,
        ])->assertOk()
            ->assertJsonPath('parents.0.id', $parent->id);

        $this->postJson('/api/efsc/students/'.$this->student->id.'/parents', [
            'parent_user_id' => $parent->id,
        ])->assertOk();

        $this->assertSame(1, $this->student->parents()->count());

        $this->deleteJson('/api/efsc/students/'.$this->student->id.'/parents/'.$parent->id)
            ->assertOk();

        $this->assertSame(0, $this->student->parents()->count());
    }

    public function test_link_endpoints_require_manage_student_roster(): void
    {
        $teacher = User::factory()->create();
        $teacher->syncRoles(['teacher']);
        $parent = User::factory()->create();
        $parent->syncRoles(['parent']);

        Sanctum::actingAs($teacher);

        $this->postJson('/api/efsc/students/'.$this->student->id.'/parents', [
            'parent_user_id' => $parent->id,
        ])->assertForbidden();

        $this->deleteJson('/api/efsc/students/'.$this->student->id.'/parents/'.$parent->id)
            ->assertForbidden();
    }
}
