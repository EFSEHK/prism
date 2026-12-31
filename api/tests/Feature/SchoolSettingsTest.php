<?php

namespace Tests\Feature;

use App\Models\NotificationFeature;
use App\Models\User;
use App\Services\Notifications\NotificationPolicyResolver;
use App\Support\NotificationFeatureKeys;
use Database\Seeders\NotificationCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SchoolSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'teacher', 'parent'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        Permission::findOrCreate('manage_academic_structure', 'web');
        $this->seed(NotificationCatalogSeeder::class);
    }

    public function test_get_returns_defaults_when_the_table_is_empty(): void
    {
        Sanctum::actingAs($this->userWithRole('admin'));

        $this->getJson('/api/efsc/school-settings')
            ->assertOk()
            ->assertJsonPath('attendance_threshold_percent', 75)
            ->assertJsonPath('pass_mark', 40)
            ->assertJsonPath('school_name', null)
            ->assertJsonPath('contact', null);

        $this->assertDatabaseCount('school_settings', 0);
    }

    public function test_admin_put_keeps_a_single_row(): void
    {
        Sanctum::actingAs($this->userWithRole('admin'));

        $this->putJson('/api/efsc/school-settings', [
            'school_name' => 'EFSC-YA',
            'address' => 'Main campus',
            'attendance_threshold_percent' => 80,
            'pass_mark' => 45,
            'contact' => 'office@example.com',
        ])->assertOk()->assertJsonPath('school_name', 'EFSC-YA');

        $this->putJson('/api/efsc/school-settings', [
            'school_name' => 'EFSC Updated',
            'contact' => null,
        ])->assertOk()
            ->assertJsonPath('school_name', 'EFSC Updated')
            ->assertJsonPath('attendance_threshold_percent', 80)
            ->assertJsonPath('contact', null);

        $this->assertDatabaseCount('school_settings', 1);
    }

    public function test_academic_permission_can_update_and_teacher_cannot(): void
    {
        $teacher = $this->userWithRole('teacher');
        Sanctum::actingAs($teacher);
        $this->putJson('/api/efsc/school-settings', ['school_name' => 'Nope'])->assertForbidden();

        \App\Models\ModuleSetting::query()->create([
            'module_id' => 'configuration',
            'status' => 'live',
            'visible_roles' => ['superadmin', 'teacher'],
            'role_access' => [
                'superadmin' => 'write',
                'teacher' => 'write',
            ],
        ]);
        Sanctum::actingAs($teacher->fresh());

        $this->putJson('/api/efsc/school-settings', [
            'school_name' => 'From permission',
        ])->assertOk()->assertJsonPath('school_name', 'From permission');
    }

    public function test_disabling_a_feature_stops_feature_by_key(): void
    {
        $resolver = app(NotificationPolicyResolver::class);
        $key = NotificationFeatureKeys::FEE_VOUCHER_AVAILABLE;
        $this->assertNotNull($resolver->featureByKey($key));

        $feature = NotificationFeature::query()->where('feature_key', $key)->firstOrFail();
        Sanctum::actingAs($this->userWithRole('admin'));

        $this->getJson('/api/efsc/notification-features')->assertOk()->assertJsonFragment([
            'feature_key' => $key,
            'is_active' => true,
        ]);

        $this->patchJson('/api/efsc/notification-features/'.$feature->id, [
            'is_active' => false,
        ])->assertOk()->assertJsonPath('is_active', false);

        $this->assertNull($resolver->featureByKey($key));
        $this->assertFalse($feature->fresh()->is_active);
    }

    public function test_parent_cannot_manage_notification_features(): void
    {
        Sanctum::actingAs($this->userWithRole('parent'));

        $this->getJson('/api/efsc/notification-features')->assertForbidden();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->syncRoles([$role]);

        return $user;
    }
}
