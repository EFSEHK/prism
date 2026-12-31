<?php

namespace Tests\Feature;

use App\Models\FeeDeposit;
use App\Models\FeeVoucher;
use App\Models\Section;
use App\Models\StaffAssignment;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FeeDepositIndexTest extends TestCase
{
    use RefreshDatabase;

    private Student $child;

    private Student $other;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['parent', 'teacher', 'accountant', 'admin'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        foreach (['manage_fee_vouchers', 'view_fee_accounting'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $group = StudyGroup::query()->create(['name' => 'Group A']);
        $this->child = Student::query()->create([
            'first_name' => 'Ali',
            'last_name' => 'Khan',
            'admission_no' => 'A-1',
            'study_group_id' => $group->id,
            'is_active' => false,
        ]);
        $this->other = Student::query()->create([
            'first_name' => 'Sara',
            'last_name' => 'Ali',
            'admission_no' => 'B-2',
            'study_group_id' => $group->id,
        ]);

        $this->depositFor($this->child, 'partial', '400.00', '150.00', '150.00');
        $this->depositFor($this->other, 'unpaid', '200.00', '0.00', '50.00');
    }

    public function test_parent_sees_only_their_children_including_inactive(): void
    {
        $parent = $this->userWithRole('parent');
        $parent->children()->attach($this->child->id);
        Sanctum::actingAs($parent);

        $response = $this->getJson('/api/efsc/fee-deposits');

        $response->assertOk();
        $studentIds = collect($response->json('data'))->pluck('student_id')->all();
        $this->assertSame([$this->child->id], $studentIds);
        $response->assertJsonPath('data.0.fee_voucher.payment_status', 'partial');
        $response->assertJsonPath('data.0.fee_voucher.total_due', '400.00');
        $response->assertJsonPath('data.0.fee_voucher.total_paid', '150.00');
        $response->assertJsonPath('data.0.amount', '150.00');
    }

    public function test_staff_without_fee_permission_is_forbidden(): void
    {
        Sanctum::actingAs($this->userWithRole('teacher'));

        $this->getJson('/api/efsc/fee-deposits')->assertForbidden();
    }

    public function test_accountant_lists_deposits_with_voucher_amounts(): void
    {
        $accountant = $this->userWithRole('accountant');
        $accountant->givePermissionTo(['manage_fee_vouchers', 'view_fee_accounting']);
        Sanctum::actingAs($accountant);

        $response = $this->getJson('/api/efsc/fee-deposits?payment_status=unpaid');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $response->assertJsonPath('data.0.student_id', $this->other->id);
        $response->assertJsonPath('data.0.fee_voucher.payment_status', 'unpaid');
    }

    public function test_enforced_scope_hides_deposits_outside_assignment(): void
    {
        config(['efsc.staff_scope_enforce' => true]);

        $section = Section::query()->create([
            'school_class_id' => $this->schoolClassId(),
            'name' => 'A',
        ]);
        $this->child->update(['section_id' => $section->id, 'is_active' => true]);

        \App\Models\ModuleSetting::query()->create([
            'module_id' => 'fees',
            'status' => 'live',
            'visible_roles' => ['superadmin', 'teacher'],
            'role_access' => [
                'superadmin' => 'write',
                'teacher' => 'read',
            ],
        ]);
        $teacher = $this->userWithRole('teacher');
        $teacher->givePermissionTo('view_fee_accounting');
        Sanctum::actingAs($teacher);

        $this->getJson('/api/efsc/fee-deposits')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        StaffAssignment::query()->create([
            'user_id' => $teacher->id,
            'role_in_class' => 'teacher',
            'section_id' => $section->id,
        ]);

        $ids = collect($this->getJson('/api/efsc/fee-deposits')->json('data'))->pluck('student_id');
        $this->assertTrue($ids->contains($this->child->id));
        $this->assertFalse($ids->contains($this->other->id));
    }

    public function test_active_only_filter_hides_inactive_students_for_staff(): void
    {
        $admin = $this->userWithRole('admin');
        $admin->givePermissionTo('view_fee_accounting');
        Sanctum::actingAs($admin);

        $without = collect($this->getJson('/api/efsc/fee-deposits')->json('data'))->pluck('student_id');
        $this->assertTrue($without->contains($this->child->id));

        $onlyActive = collect($this->getJson('/api/efsc/fee-deposits?active_only=1')->json('data'))->pluck('student_id');
        $this->assertFalse($onlyActive->contains($this->child->id));
        $this->assertTrue($onlyActive->contains($this->other->id));
    }

    private function depositFor(Student $student, string $status, string $due, string $paid, string $amount): void
    {
        $voucher = FeeVoucher::query()->create([
            'student_id' => $student->id,
            'title' => 'Term fee',
            'payment_status' => $status,
            'total_due' => $due,
            'total_paid' => $paid,
            'submission_status' => 'pending',
        ]);

        FeeDeposit::query()->create([
            'fee_voucher_id' => $voucher->id,
            'student_id' => $student->id,
            'external_voucher' => 1000 + $student->id,
            'amount' => $amount,
            'fee_date' => '2026-03-01',
        ]);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->syncRoles([$role]);

        return $user;
    }

    private function schoolClassId(): int
    {
        $yearId = \App\Models\AcademicYear::query()->create([
            'name' => '2025-26',
            'starts_on' => '2025-08-01',
            'ends_on' => '2026-06-30',
            'is_current' => true,
        ])->id;
        $areaId = \App\Models\Area::query()->create([
            'academic_year_id' => $yearId,
            'name' => 'Junior',
        ])->id;

        return \App\Models\SchoolClass::query()->create([
            'area_id' => $areaId,
            'name' => 'Grade 1',
        ])->id;
    }
}
