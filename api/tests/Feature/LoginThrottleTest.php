<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class LoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_is_throttled_after_repeated_failures(): void
    {
        RateLimiter::clear('login');
        User::factory()->create([
            'email' => 'throttle@efsc-ya.com',
            'password' => 'Correct.Pass1',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', [
                'email' => 'throttle@efsc-ya.com',
                'password' => 'wrong-password',
            ]);
        }

        $this->postJson('/api/login', [
            'email' => 'throttle@efsc-ya.com',
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }
}
