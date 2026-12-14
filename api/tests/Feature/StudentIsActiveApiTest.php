<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Area;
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

class StudentIsActiveApiTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('superadmin', 'web');
        Role::findOrCreate('student', 'web');
        Permission::findOrCreate('manage_student_roster', 'web');
        Permission::findOrCreate('manage_academic_structure', 'web');
        Permission::findOrCreate('manage_timetable', 'web');
        Role::findByName('superadmin', 'web')->givePermissionTo(Permission::all());

        $this->admin = User::factory()->create();
        $this->admin->syncRoles(['superadmin']);

        $year = AcademicYear::query()->create([
            'name' => '2026-27',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'is_current' => true,
        ]);
        $area = Area::query()->create(['academic_year_id' => $year->id, 'name' => 'M']);
        $class = SchoolClass::query()->create(['area_id' => $area->id, 'name' => '6']);
        $section = Section::query()->create(['school_class_id' => $class->id, 'name' => 'A']);
        $sg = StudyGroup::query()->create(['name' => 'G', 'school_class_id' => $class->id]);

        $linked = User::factory()->create(['password' => 'Stud.Pass1']);
        $linked->syncRoles(['student']);

        $this->student = Student::query()->create([
            'first_name' => 'Ali',
            'last_name' => 'Khan',
            'admission_no' => 'ADM-ACT-1',
            'section_id' => $section->id,
            'study_group_id' => $sg->id,
            'user_id' => $linked->id,
            'is_active' => true,
        ]);
        $linked->createToken('t');
    }

    public function test_deactivate_revokes_tokens_and_hides_from_index(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/efsc/students/'.$this->student->id.'/deactivate')->assertOk()
            ->assertJsonPath('is_active', false);

        $this->assertSame(0, $this->student->user->fresh()->tokens()->count());

        $this->getJson('/api/efsc/students?section_id='.$this->student->section_id)
            ->assertOk()
            ->assertJsonMissing(['id' => $this->student->id]);

        $this->getJson('/api/efsc/students?section_id='.$this->student->section_id.'&include_inactive=1')
            ->assertOk()
            ->assertJsonFragment(['id' => $this->student->id]);
    }

    public function test_subject_deactivate_and_reactivate(): void
    {
        Sanctum::actingAs($this->admin);
        $subject = Subject::query()->create(['name' => 'Physics', 'code' => 'PHY']);

        $this->postJson('/api/efsc/academic/subjects/'.$subject->id.'/deactivate')
            ->assertOk()
            ->assertJsonPath('is_active', false);

        $this->getJson('/api/efsc/academic/subjects')
            ->assertOk()
            ->assertJsonMissing(['id' => $subject->id]);

        $this->postJson('/api/efsc/academic/subjects/'.$subject->id.'/reactivate')
            ->assertOk()
            ->assertJsonPath('is_active', true);
    }

    public function test_timetable_slot_update_and_delete(): void
    {
        Sanctum::actingAs($this->admin);
        $sg = StudyGroup::query()->first();
        $create = $this->postJson('/api/efsc/timetable/slots', [
            'study_group_id' => $sg->id,
            'day_of_week' => 1,
            'start_time' => '08:00',
            'end_time' => '08:45',
        ]);
        $create->assertCreated();
        $id = $create->json('id');

        $this->putJson('/api/efsc/timetable/slots/'.$id, [
            'study_group_id' => $sg->id,
            'day_of_week' => 2,
            'start_time' => '09:00',
            'end_time' => '09:45',
        ])->assertOk()->assertJsonPath('day_of_week', 2);

        $this->deleteJson('/api/efsc/timetable/slots/'.$id)->assertNoContent();
    }
}
