<?php

namespace Tests\Feature;

use App\Models\DeviceToken;
use App\Models\User;
use App\Support\LoginIdentifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserDisabledAtTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('superadmin', 'web');
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('teacher', 'web');
        Role::findOrCreate('parent', 'web');
    }

    private function actor(string $role = 'superadmin'): User
    {
        $user = User::factory()->create();
        $user->syncRoles([$role]);

        return $user;
    }

    public function test_disable_revokes_tokens_and_blocks_login(): void
    {
        $admin = $this->actor();
        $admin2 = $this->actor('admin');
        $target = User::factory()->create(['password' => 'Teacher.123']);
        $target->syncRoles(['teacher']);
        $token = $target->createToken('t')->plainTextToken;
        DeviceToken::query()->create([
            'user_id' => $target->id,
            'token' => 'fcm-token-1',
            'platform' => 'android',
        ]);

        Sanctum::actingAs($admin);
        $this->postJson('/api/users/'.$target->id.'/disable')->assertOk()
            ->assertJsonPath('disabled_at', fn ($v) => $v !== null);

        $this->assertSame(0, $target->fresh()->tokens()->count());
        $this->assertNotNull(DeviceToken::query()->where('user_id', $target->id)->value('revoked_at'));

        // Clear Sanctum actingAs so the next request uses the bearer token only.
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/login', [
            'email' => $target->email,
            'password' => 'Teacher.123',
        ])->assertUnauthorized();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/user')
            ->assertUnauthorized();
        unset($admin2);
    }

    public function test_cannot_self_disable(): void
    {
        $admin = $this->actor();
        $this->actor('admin');
        Sanctum::actingAs($admin);

        $this->postJson('/api/users/'.$admin->id.'/disable')
            ->assertStatus(422);
    }

    public function test_cannot_disable_last_remaining_admin_or_self(): void
    {
        $adminA = $this->actor('admin');
        $adminB = $this->actor('admin');
        Sanctum::actingAs($adminA);

        $this->postJson('/api/users/'.$adminB->id.'/disable')->assertOk();

        // Only adminA remains active among admin/superadmin; self-disable blocked.
        $this->postJson('/api/users/'.$adminA->id.'/disable')->assertStatus(422);
    }

    public function test_enable_clears_disabled_at(): void
    {
        $admin = $this->actor();
        $this->actor('admin');
        $target = User::factory()->create(['disabled_at' => now()]);
        $target->syncRoles(['teacher']);
        Sanctum::actingAs($admin);

        $this->postJson('/api/users/'.$target->id.'/enable')
            ->assertOk()
            ->assertJsonPath('disabled_at', null);
    }

    public function test_disabled_parent_reimport_still_succeeds(): void
    {
        $domain = LoginIdentifier::domain();
        $cnic = '3520212345671';
        $email = LoginIdentifier::emailFromLocalPart($cnic);
        $parent = User::factory()->create([
            'email' => $email,
            'disabled_at' => now(),
        ]);
        $parent->syncRoles(['parent']);

        // Mimic provisioning firstOrCreate — must find disabled row, not collide
        $found = User::query()->firstOrCreate(
            ['email' => $email],
            ['name' => 'Parent', 'password' => $cnic]
        );

        $this->assertSame($parent->id, $found->id);
        $this->assertNotNull($found->disabled_at);
    }
}
