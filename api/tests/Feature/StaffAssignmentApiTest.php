<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Area;
use App\Models\AttendanceBatch;
use App\Models\HomeworkPost;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\StaffAssignment;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffAssignmentApiTest extends TestCase
{
    use RefreshDatabase;

    private Section $section;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('superadmin', 'web');
        Role::findOrCreate('teacher', 'web');
        Permission::findOrCreate('manage_academic_structure', 'web');
        Role::findByName('superadmin', 'web')->givePermissionTo('manage_academic_structure');

        $year = AcademicYear::query()->create([
            'name' => '2026-27',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'is_current' => true,
        ]);
        $area = Area::query()->create(['academic_year_id' => $year->id, 'name' => 'Middle']);
        $class = SchoolClass::query()->create(['area_id' => $area->id, 'name' => '6']);
        $this->section = Section::query()->create(['school_class_id' => $class->id, 'name' => 'A']);
        $this->subject = Subject::query()->create(['name' => 'Math', 'code' => 'MATH']);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->syncRoles(['superadmin']);

        return $user;
    }

    public function test_crud_staff_assignment(): void
    {
        $admin = $this->admin();
        $teacher = User::factory()->create();
        Sanctum::actingAs($admin);

        $create = $this->postJson('/api/efsc/staff-assignments', [
            'user_id' => $teacher->id,
            'role_in_class' => 'teacher',
            'section_id' => $this->section->id,
            'subject_id' => $this->subject->id,
        ]);
        $create->assertCreated()->assertJsonPath('user_id', $teacher->id);
        $id = $create->json('id');

        $this->getJson('/api/efsc/staff-assignments?user_id='.$teacher->id)
            ->assertOk()
            ->assertJsonPath('data.0.id', $id);

        $this->putJson('/api/efsc/staff-assignments/'.$id, [
            'user_id' => $teacher->id,
            'role_in_class' => 'class_incharge',
            'section_id' => $this->section->id,
            'subject_id' => $this->subject->id,
        ])->assertOk()->assertJsonPath('role_in_class', 'class_incharge');

        $this->deleteJson('/api/efsc/staff-assignments/'.$id)->assertNoContent();
        $this->assertDatabaseMissing('staff_assignments', ['id' => $id]);
    }

    public function test_bulk_store_creates_multiple_rows(): void
    {
        $admin = $this->admin();
        $teacher = User::factory()->create();
        $section2 = Section::query()->create([
            'school_class_id' => $this->section->school_class_id,
            'name' => 'B',
        ]);
        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/efsc/staff-assignments/bulk', [
            'user_id' => $teacher->id,
            'role_in_class' => 'teacher',
            'assignments' => [
                ['section_id' => $this->section->id, 'subject_id' => $this->subject->id],
                ['section_id' => $section2->id],
            ],
        ]);

        $response->assertCreated()->assertJsonPath('created', 2);
        $this->assertSame(2, StaffAssignment::query()->where('user_id', $teacher->id)->count());
    }

    public function test_backfill_suggestions_from_attendance_and_homework(): void
    {
        $admin = $this->admin();
        $teacher = User::factory()->create();
        Sanctum::actingAs($admin);

        $sg = StudyGroup::query()->create([
            'name' => 'G1',
            'school_class_id' => $this->section->school_class_id,
        ]);

        AttendanceBatch::query()->create([
            'section_id' => $this->section->id,
            'study_group_id' => $sg->id,
            'date' => '2026-06-01',
            'status' => 'draft',
            'submitted_by_user_id' => $teacher->id,
        ]);

        HomeworkPost::query()->create([
            'study_group_id' => $sg->id,
            'title' => 'HW',
            'body' => 'Do it',
            'status' => 'pending_approval',
            'created_by_user_id' => $teacher->id,
        ]);

        $response = $this->getJson('/api/efsc/staff-assignments/backfill-suggestions');
        $response->assertOk();
        $suggestions = collect($response->json('suggestions'));
        $this->assertTrue($suggestions->contains(fn ($s) => $s['user_id'] === $teacher->id && $s['source'] === 'attendance'));
        $this->assertTrue($suggestions->contains(fn ($s) => $s['user_id'] === $teacher->id && $s['source'] === 'homework'));
    }

    public function test_requires_manage_academic_structure(): void
    {
        $teacher = User::factory()->create();
        $teacher->syncRoles(['teacher']);
        Sanctum::actingAs($teacher);

        $this->getJson('/api/efsc/staff-assignments')->assertForbidden();
    }
}
