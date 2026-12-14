<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegisterDisabledTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_returns_404_when_public_register_disabled(): void
    {
        config(['auth.public_register' => false]);

        $response = $this->postJson('/api/register', [
            'name' => 'New User',
            'email' => 'newuser@example.com',
            'password' => 'Password1!',
        ]);

        $response->assertNotFound();
        $this->assertDatabaseMissing('users', ['email' => 'newuser@example.com']);
    }

    public function test_register_works_when_public_register_enabled(): void
    {
        config(['auth.public_register' => true]);

        $response = $this->postJson('/api/register', [
            'name' => 'New User',
            'email' => 'newuser@example.com',
            'password' => 'Password1!',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['access_token', 'token_type', 'user']);
        $this->assertDatabaseHas('users', ['email' => 'newuser@example.com']);
    }

    public function test_login_still_works_when_register_disabled(): void
    {
        config(['auth.public_register' => false]);

        User::factory()->create([
            'email' => 'login@efsc-ya.com',
            'password' => 'S.Admin.123',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'login@efsc-ya.com',
            'password' => 'S.Admin.123',
        ]);

        $response->assertOk()->assertJsonStructure(['access_token']);
    }
}
