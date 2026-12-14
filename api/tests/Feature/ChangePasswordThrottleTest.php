<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class ChangePasswordThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_change_password_is_throttled(): void
    {
        RateLimiter::clear('change-password');
        User::factory()->create([
            'email' => 'cp@efsc-ya.com',
            'password' => 'Old.Pass123',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/change-password', [
                'email' => 'cp@efsc-ya.com',
                'current_password' => 'wrong',
                'password' => 'New.Pass123!',
                'password_confirmation' => 'New.Pass123!',
            ]);
        }

        $this->postJson('/api/change-password', [
            'email' => 'cp@efsc-ya.com',
            'current_password' => 'wrong',
            'password' => 'New.Pass123!',
            'password_confirmation' => 'New.Pass123!',
        ])->assertStatus(429);
    }
}
