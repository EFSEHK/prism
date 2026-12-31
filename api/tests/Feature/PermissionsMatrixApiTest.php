<?php

namespace Tests\Feature;

use App\Models\ModuleSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PermissionsMatrixApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'superadmin',
            'admin',
            'teacher',
            'parent',
            'student',
            'developer',
        ] as $role) {
            Role::findOrCreate($role, 'web');
        }

        foreach ([
            'view_dashboard',
            'mark_attendance',
            'view_attendance_reports',
            'post_homework',
            'view_own_homework',
        ] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        Role::findByName('superadmin', 'web')->givePermissionTo(Permission::all());
    }

    public function test_superadmin_can_load_matrix(): void
    {
        $user = User::factory()->create();
        $user->syncRoles(['superadmin']);
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/efsc/permissions-matrix');
        $response->assertOk();
        $response->assertJsonStructure(['roles', 'features', 'access']);
        $this->assertNotEmpty($response->json('roles'));
        $this->assertArrayHasKey('attendance', $response->json('access'));
        $this->assertSame('write', $response->json('access.attendance.superadmin'));
    }

    public function test_teacher_cannot_load_matrix(): void
    {
        $user = User::factory()->create();
        $user->syncRoles(['teacher']);
        Sanctum::actingAs($user);

        $this->getJson('/api/efsc/permissions-matrix')->assertForbidden();
    }

    public function test_none_hides_feature_and_read_cannot_write(): void
    {
        $admin = User::factory()->create();
        $admin->syncRoles(['superadmin']);
        Sanctum::actingAs($admin);

        $matrix = $this->getJson('/api/efsc/permissions-matrix')->json('access');
        $matrix['attendance']['teacher'] = 'none';
        $matrix['homework']['teacher'] = 'read';

        $this->putJson('/api/efsc/permissions-matrix', ['access' => $matrix])
            ->assertOk()
            ->assertJsonPath('access.attendance.teacher', 'none')
            ->assertJsonPath('access.homework.teacher', 'read');

        $teacher = User::factory()->create();
        $teacher->syncRoles(['teacher']);
        Sanctum::actingAs($teacher);

        $modules = collect($this->getJson('/api/efsc/modules?platform=web')->json('data'));
        $this->assertNull($modules->firstWhere('id', 'attendance'));
        $homework = $modules->firstWhere('id', 'homework');
        $this->assertNotNull($homework);
        $this->assertSame('read', $homework['access']);

        $this->getJson('/api/efsc/homework')->assertOk();
        $this->postJson('/api/efsc/homework', [
            'study_group_id' => 1,
            'title' => 'Nope',
        ])->assertForbidden();
    }

    public function test_superadmin_can_reload_view_as_roles_while_viewing_as_teacher(): void
    {
        $user = User::factory()->create();
        $user->syncRoles(['superadmin']);
        Sanctum::actingAs($user);

        $this->withHeader('X-View-As-Role', 'teacher')
            ->getJson('/api/view-as/roles')
            ->assertOk()
            ->assertJsonFragment(['name' => 'teacher']);
    }

    public function test_write_allows_teacher_to_mark_after_grant(): void
    {
        ModuleSetting::query()->create([
            'module_id' => 'attendance',
            'status' => 'live',
            'visible_roles' => ['teacher'],
            'role_access' => [
                'superadmin' => 'write',
                'teacher' => 'write',
            ],
        ]);

        $teacher = User::factory()->create();
        $teacher->syncRoles(['teacher']);
        Sanctum::actingAs($teacher);

        $modules = collect($this->getJson('/api/efsc/modules?platform=web')->json('data'));
        $attendance = $modules->firstWhere('id', 'attendance');
        $this->assertSame('write', $attendance['access']);
        $this->assertTrue($teacher->fresh()->can('mark_attendance'));
    }
}
