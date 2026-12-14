<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuditIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_log_is_limited_to_superadmin_and_admin(): void
    {
        foreach (['teacher', 'admin', 'superadmin'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        $teacher = User::factory()->create();
        $teacher->syncRoles(['teacher']);
        Sanctum::actingAs($teacher);
        $this->getJson('/api/efsc/audit-log')->assertForbidden();

        $admin = User::factory()->create();
        $admin->syncRoles(['admin']);
        activity('School')
            ->causedBy($admin)
            ->log('admin event');

        $other = User::factory()->create();
        activity('Other')
            ->causedBy($other)
            ->log('other event');

        Sanctum::actingAs($admin);

        $this->getJson('/api/efsc/audit-log?log_name=School')
            ->assertOk()
            ->assertJsonPath('data.0.log_name', 'School')
            ->assertJsonMissing(['log_name' => 'Other']);

        $this->getJson('/api/efsc/audit-log?causer='.$admin->id)
            ->assertOk()
            ->assertJsonFragment(['causer_id' => $admin->id]);

        $this->getJson('/api/efsc/audit-log?causer='.$other->id)
            ->assertOk()
            ->assertJsonMissing(['log_name' => 'School']);

        $this->getJson('/api/efsc/audit-log?date='.now()->toDateString())
            ->assertOk()
            ->assertJsonFragment(['description' => 'admin event']);
    }

    public function test_activity_log_clean_is_scheduled_daily(): void
    {
        $commands = collect(app(Schedule::class)->events())
            ->map(fn ($event) => (string) ($event->command ?? ''))
            ->implode("\n");

        $this->assertStringContainsString('activitylog:clean', $commands);
    }
}
