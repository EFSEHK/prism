<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Area;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudyGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PromotionApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private AcademicYear $year;

    private AcademicYear $nextYear;

    private Section $sectionA;

    private Section $sectionB;

    private StudyGroup $groupA;

    private StudyGroup $groupB;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('superadmin', 'web');
        Role::findOrCreate('student', 'web');
        Permission::findOrCreate('manage_student_roster', 'web');
        Role::findByName('superadmin', 'web')->givePermissionTo(Permission::all());

        $this->admin = User::factory()->create();
        $this->admin->syncRoles(['superadmin']);

        $this->year = AcademicYear::query()->create([
            'name' => '2025-26',
            'starts_on' => '2025-04-01',
            'ends_on' => '2026-03-31',
            'is_current' => true,
        ]);
        $this->nextYear = AcademicYear::query()->create([
            'name' => '2026-27',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'is_current' => false,
        ]);

        $area = Area::query()->create(['academic_year_id' => $this->year->id, 'name' => 'M']);
        $nextArea = Area::query()->create(['academic_year_id' => $this->nextYear->id, 'name' => 'M']);
        $class6 = SchoolClass::query()->create(['area_id' => $area->id, 'name' => '6']);
        $class7 = SchoolClass::query()->create(['area_id' => $nextArea->id, 'name' => '7']);
        $this->sectionA = Section::query()->create(['school_class_id' => $class6->id, 'name' => 'A']);
        $this->sectionB = Section::query()->create(['school_class_id' => $class7->id, 'name' => 'A']);
        $this->groupA = StudyGroup::query()->create(['name' => 'G1']);
        $this->groupB = StudyGroup::query()->create(['name' => 'G2']);

        $this->student = $this->makeStudent('ADM-PROM-1', $this->sectionA, $this->groupA, $this->year);
    }

    public function test_promotion_dry_run_writes_nothing(): void
    {
        $roster = User::factory()->create();
        $roster->syncRoles(['superadmin']);
        $roster->givePermissionTo('manage_student_roster');
        Sanctum::actingAs($roster);

        $this->student->user->createToken('device');
        $before = StudentEnrollment::query()->count();
        $sectionId = $this->student->section_id;
        $groupId = $this->student->study_group_id;

        $this->postJson('/api/efsc/promotions/preview', [
            'to_academic_year_id' => $this->nextYear->id,
            'items' => [[
                'student_id' => $this->student->id,
                'action' => 'promote',
                'section_id' => $this->sectionB->id,
                'study_group_id' => $this->groupB->id,
            ]],
        ])->assertOk()
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('batch_uuid', null)
            ->assertJsonPath('summary.promote', 1)
            ->assertJsonPath('changes.0.action', 'promote')
            ->assertJsonPath('changes.0.to_section_id', $this->sectionB->id)
            ->assertJsonPath('changes.0.to_study_group_id', $this->groupB->id)
            ->assertJsonPath('changes.0.close_status', 'promoted')
            ->assertJsonPath('changes.0.student_is_active', true)
            ->assertJsonPath('changes.0.mirror_drift', false);

        $this->postJson('/api/efsc/promotions/preview', [
            'to_academic_year_id' => $this->nextYear->id,
            'items' => [[
                'student_id' => $this->student->id,
                'action' => 'detain',
                'section_id' => $this->sectionB->id,
                'study_group_id' => $this->groupB->id,
            ]],
        ])->assertOk()
            ->assertJsonPath('changes.0.action', 'detain')
            ->assertJsonPath('changes.0.to_section_id', $this->sectionA->id)
            ->assertJsonPath('changes.0.to_study_group_id', $this->groupA->id)
            ->assertJsonPath('changes.0.close_status', 'detained')
            ->assertJsonPath('changes.0.to_academic_year_id', $this->nextYear->id);

        $this->postJson('/api/efsc/promotions/preview', [
            'to_academic_year_id' => $this->nextYear->id,
            'items' => [[
                'student_id' => $this->student->id,
                'action' => 'graduate',
            ]],
        ])->assertOk()
            ->assertJsonPath('changes.0.close_status', 'graduated')
            ->assertJsonPath('changes.0.student_is_active', false)
            ->assertJsonPath('changes.0.to_section_id', $this->sectionA->id);

        $fresh = $this->student->fresh();
        $this->assertSame($before, StudentEnrollment::query()->count());
        $this->assertSame($sectionId, $fresh->section_id);
        $this->assertSame($groupId, $fresh->study_group_id);
        $this->assertTrue($fresh->is_active);
        $this->assertSame(1, $fresh->user->tokens()->count());
        $this->assertSame(
            StudentEnrollment::STATUS_ACTIVE,
            StudentEnrollment::query()->where('student_id', $fresh->id)->value('status')
        );
    }

    public function test_detain_repeats_same_section_in_new_year(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/efsc/promotions', [
            'to_academic_year_id' => $this->nextYear->id,
            'items' => [[
                'student_id' => $this->student->id,
                'action' => 'detain',
                'section_id' => $this->sectionB->id,
                'study_group_id' => $this->groupB->id,
            ]],
        ])->assertOk()
            ->assertJsonPath('dry_run', false)
            ->assertJsonPath('summary.detain', 1);

        $fresh = $this->student->fresh();
        $this->assertSame($this->sectionA->id, $fresh->section_id);
        $this->assertSame($this->groupA->id, $fresh->study_group_id);
        $this->assertTrue($fresh->is_active);

        $closed = StudentEnrollment::query()
            ->where('student_id', $fresh->id)
            ->where('academic_year_id', $this->year->id)
            ->first();
        $opened = StudentEnrollment::query()
            ->where('student_id', $fresh->id)
            ->where('status', StudentEnrollment::STATUS_ACTIVE)
            ->first();

        $this->assertSame(StudentEnrollment::STATUS_DETAINED, $closed->status);
        $this->assertNotNull($closed->ended_at);
        $this->assertSame($this->nextYear->id, $opened->academic_year_id);
        $this->assertSame($this->sectionA->id, $opened->section_id);
        $this->assertSame($this->groupA->id, $opened->study_group_id);
        $this->assertNotNull($opened->batch_uuid);
    }

    public function test_graduate_deactivates_revokes_tokens_and_rollback_reactivates(): void
    {
        Sanctum::actingAs($this->admin);
        $this->student->user->createToken('device');

        $this->postJson('/api/efsc/promotions', [
            'to_academic_year_id' => $this->nextYear->id,
            'items' => [[
                'student_id' => $this->student->id,
                'action' => 'graduate',
                'note' => 'Completed class 6',
            ]],
        ])->assertOk()->assertJsonPath('summary.graduate', 1);

        $fresh = $this->student->fresh();
        $this->assertFalse($fresh->is_active);
        $this->assertSame($this->sectionA->id, $fresh->section_id);
        $this->assertSame(0, $fresh->user->tokens()->count());
        $this->assertSame(
            StudentEnrollment::STATUS_GRADUATED,
            StudentEnrollment::query()->where('student_id', $fresh->id)->value('status')
        );
        $this->assertNull(
            StudentEnrollment::query()->where('student_id', $fresh->id)->where('status', 'active')->value('id')
        );

        $this->postJson('/api/efsc/promotions/rollback')->assertOk();

        $restored = $this->student->fresh();
        $this->assertTrue($restored->is_active);
        $this->assertSame(0, $restored->user->tokens()->count());
        $enrollment = StudentEnrollment::query()->where('student_id', $restored->id)->first();
        $this->assertSame(StudentEnrollment::STATUS_ACTIVE, $enrollment->status);
        $this->assertNull($enrollment->ended_at);
        $this->assertNull($enrollment->closed_batch_uuid);
    }

    public function test_transfer_moves_section_within_the_year(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/efsc/students/'.$this->student->id.'/transfer', [
            'section_id' => $this->sectionB->id,
            'study_group_id' => $this->groupB->id,
            'note' => 'Mid-year move',
        ])->assertOk()
            ->assertJsonPath('summary.transfer', 1)
            ->assertJsonPath('changes.0.to_academic_year_id', $this->year->id);

        $fresh = $this->student->fresh();
        $this->assertSame($this->sectionB->id, $fresh->section_id);
        $this->assertSame($this->groupB->id, $fresh->study_group_id);

        $rows = StudentEnrollment::query()->where('student_id', $fresh->id)->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(StudentEnrollment::STATUS_TRANSFERRED, $rows[0]->status);
        $this->assertSame($this->year->id, $rows[0]->academic_year_id);
        $this->assertNotNull($rows[0]->ended_at);
        $this->assertSame(StudentEnrollment::STATUS_ACTIVE, $rows[1]->status);
        $this->assertSame($this->sectionB->id, $rows[1]->section_id);
        $this->assertSame($this->groupB->id, $rows[1]->study_group_id);
        $this->assertSame($this->year->id, $rows[1]->academic_year_id);
    }

    public function test_promotion_rollback_restores_only_the_last_batch(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/efsc/students/'.$this->student->id.'/transfer', [
            'section_id' => $this->sectionB->id,
            'study_group_id' => $this->groupB->id,
        ])->assertOk();

        $other = $this->makeStudent('ADM-PROM-2', $this->sectionA, $this->groupA, $this->year);

        $this->postJson('/api/efsc/promotions', [
            'to_academic_year_id' => $this->nextYear->id,
            'items' => [[
                'student_id' => $other->id,
                'action' => 'promote',
                'section_id' => $this->sectionB->id,
                'study_group_id' => $this->groupB->id,
            ]],
        ])->assertOk()->assertJsonPath('summary.promote', 1);

        $this->assertSame($this->sectionB->id, $other->fresh()->section_id);

        $this->postJson('/api/efsc/promotions/rollback')->assertOk()
            ->assertJsonPath('removed', 1)
            ->assertJsonPath('reopened', 1);

        $otherFresh = $other->fresh();
        $this->assertSame($this->sectionA->id, $otherFresh->section_id);
        $this->assertSame($this->groupA->id, $otherFresh->study_group_id);
        $this->assertDatabaseMissing('student_enrollments', [
            'student_id' => $other->id,
            'academic_year_id' => $this->nextYear->id,
        ]);
        $this->assertSame(
            StudentEnrollment::STATUS_ACTIVE,
            StudentEnrollment::query()->where('student_id', $other->id)->value('status')
        );

        $this->assertSame($this->sectionB->id, $this->student->fresh()->section_id);
        $this->assertSame(
            StudentEnrollment::STATUS_TRANSFERRED,
            StudentEnrollment::query()->where('student_id', $this->student->id)->orderBy('id')->value('status')
        );

        $this->postJson('/api/efsc/promotions/rollback')->assertOk();
        $this->assertSame($this->sectionA->id, $this->student->fresh()->section_id);
        $this->assertSame($this->groupA->id, $this->student->fresh()->study_group_id);
        $this->assertSame(
            1,
            StudentEnrollment::query()->where('student_id', $this->student->id)->count()
        );
        $this->assertSame(
            StudentEnrollment::STATUS_ACTIVE,
            StudentEnrollment::query()->where('student_id', $this->student->id)->value('status')
        );
    }

    public function test_enrollment_drift_reports_mirror_mismatch(): void
    {
        Sanctum::actingAs($this->admin);

        $orphan = Student::query()->create([
            'first_name' => 'No',
            'last_name' => 'History',
            'admission_no' => 'ADM-ORPHAN',
            'section_id' => $this->sectionB->id,
            'study_group_id' => $this->groupA->id,
            'is_active' => true,
        ]);

        $this->getJson('/api/efsc/promotions/drift')->assertOk()->assertJsonPath('count', 0);

        $this->student->update(['section_id' => $this->sectionB->id]);

        $drift = $this->getJson('/api/efsc/promotions/drift')->assertOk()->assertJsonPath('count', 1);
        $drift->assertJsonPath('rows.0.student_id', $this->student->id);
        $drift->assertJsonPath('rows.0.student_section_id', $this->sectionB->id);
        $drift->assertJsonPath('rows.0.enrollment_section_id', $this->sectionA->id);
        $this->assertNotContains($orphan->id, collect($drift->json('rows'))->pluck('student_id')->all());

        $this->student->update([
            'section_id' => $this->sectionA->id,
            'study_group_id' => $this->groupB->id,
        ]);

        $this->getJson('/api/efsc/promotions/drift')->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('rows.0.student_study_group_id', $this->groupB->id)
            ->assertJsonPath('rows.0.enrollment_study_group_id', $this->groupA->id);

        $this->student->update(['study_group_id' => $this->groupA->id]);

        $this->getJson('/api/efsc/promotions/drift')->assertOk()->assertJsonPath('count', 0);
    }

    public function test_promotion_requires_manage_student_roster(): void
    {
        $other = User::factory()->create();
        Sanctum::actingAs($other);

        $payload = [
            'to_academic_year_id' => $this->nextYear->id,
            'items' => [[
                'student_id' => $this->student->id,
                'action' => 'promote',
                'section_id' => $this->sectionB->id,
                'study_group_id' => $this->groupB->id,
            ]],
        ];

        $this->postJson('/api/efsc/promotions/preview', $payload)->assertForbidden();
        $this->postJson('/api/efsc/promotions', $payload)->assertForbidden();
        $this->postJson('/api/efsc/promotions/rollback')->assertForbidden();
        $this->postJson('/api/efsc/students/'.$this->student->id.'/transfer', [
            'section_id' => $this->sectionB->id,
            'study_group_id' => $this->groupB->id,
        ])->assertForbidden();
        $this->getJson('/api/efsc/promotions/drift')->assertForbidden();

        $this->assertSame($this->sectionA->id, $this->student->fresh()->section_id);
        $this->assertSame(1, StudentEnrollment::query()->count());
    }

    private function makeStudent(string $admission, Section $section, StudyGroup $group, AcademicYear $year): Student
    {
        $linked = User::factory()->create();
        $linked->syncRoles(['student']);

        $student = Student::query()->create([
            'first_name' => 'Ali',
            'last_name' => 'Khan',
            'admission_no' => $admission,
            'section_id' => $section->id,
            'study_group_id' => $group->id,
            'user_id' => $linked->id,
            'is_active' => true,
        ]);

        StudentEnrollment::query()->create([
            'student_id' => $student->id,
            'academic_year_id' => $year->id,
            'section_id' => $section->id,
            'study_group_id' => $group->id,
            'status' => StudentEnrollment::STATUS_ACTIVE,
            'started_at' => now(),
        ]);

        return $student;
    }
}
