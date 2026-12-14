<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AuditRedactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuditRedactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_redactor_drops_password_and_token_keys(): void
    {
        $clean = AuditRedactor::redact([
            'email' => 'ada@school.test',
            'password' => 'hunter2',
            'current_password' => 'old-secret',
            'password_confirmation' => 'hunter2',
            'access_token' => 'abc',
            'nested' => [
                'refresh_token' => 'nested-secret',
                'note' => 'keep',
            ],
        ]);

        $this->assertSame([
            'email' => 'ada@school.test',
            'nested' => ['note' => 'keep'],
        ], $clean);
    }

    public function test_request_log_omits_secrets_and_redacts_bindings(): void
    {
        Role::findOrCreate('teacher', 'web');
        $user = User::factory()->create();
        $user->syncRoles(['teacher']);
        Sanctum::actingAs($user);

        $this->postJson('/api/efsc/device-tokens?access_token=query-leak&platform=android', [
            'token' => 'device-secret-token',
            'platform' => 'android',
            'password' => 'hunter2',
            'current_password' => 'old-secret',
            'password_confirmation' => 'hunter2',
            'meta' => ['refresh_token' => 'nested-secret', 'label' => 'phone'],
        ])->assertOk();

        $activity = Activity::query()->where('log_name', 'Frontend Request')->latest('id')->first();
        $this->assertNotNull($activity);

        $json = json_encode($activity->properties);
        $this->assertIsString($json);
        foreach (['hunter2', 'old-secret', 'device-secret-token', 'query-leak', 'nested-secret'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }

        $properties = $activity->properties->toArray();
        $this->assertSame('android', $properties['input']['platform'] ?? null);
        $this->assertSame('phone', $properties['input']['meta']['label'] ?? null);
        $this->assertArrayNotHasKey('password', $properties['input']);
        $this->assertArrayNotHasKey('token', $properties['input']);
        $this->assertStringNotContainsString('access_token', $properties['url']);

        $this->assertNotEmpty($properties['query']);
        foreach ($properties['query'] as $query) {
            $this->assertSame('[redacted]', $query['bindings']);
        }

        $rawBinding = DB::table('activity_log')->where('id', $activity->id)->value('properties');
        $this->assertIsString($rawBinding);
        $this->assertStringNotContainsString('hunter2', $rawBinding);
        $this->assertStringNotContainsString('device-secret-token', $rawBinding);
    }
}
