<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_successfully(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'Test User',
            'email' => 'testuser@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('users', [
            'name' => 'Test User',
            'email' => 'testuser@example.com',
        ]);

        $user = User::where('email', 'testuser@example.com')->firstOrFail();

        $this->assertNotEquals('password123', $user->password);
        $this->assertTrue(Hash::check('password123', $user->password));
    }

    public function test_user_can_login_successfully(): void
    {
        User::forceCreate([
            'name' => 'Test User',
            'email' => 'loginuser@example.com',
            'password' => Hash::make('password123'),
            'role' => 'customer',
        ]);

        $response = $this->postJson('/api/v1/login', [
            'email' => 'loginuser@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer');

        $this->assertNotEmpty($response->json('data.token'));
    }

    public function test_user_can_logout_successfully(): void
    {
        $user = User::forceCreate([
            'name' => 'Logout User',
            'email' => 'logoutuser@example.com',
            'password' => Hash::make('password123'),
            'role' => 'customer',
        ]);

        $token = $user->createToken('auth_token')->plainTextToken;

        $logoutResponse = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/v1/logout');

        $logoutResponse->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => User::class,
        ]);

        $this->app['auth']->forgetGuards();

        $meResponse = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/v1/me');

        $meResponse->assertStatus(401);
    }

    public function test_registration_validation_errors(): void
    {
        $response = $this->postJson('/api/v1/register', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_guest_cannot_access_protected_auth_endpoints(): void
    {
        $this->getJson('/api/v1/me')->assertStatus(401);
        $this->postJson('/api/v1/logout')->assertStatus(401);
        $this->putJson('/api/v1/profile', ['name' => 'New Name'])->assertStatus(401);
        $this->putJson('/api/v1/change-password', [])->assertStatus(401);
    }

    public function test_authenticated_user_can_view_update_profile_and_change_password(): void
    {
        $user = User::forceCreate([
            'name' => 'Original Name',
            'email' => 'profile@example.com',
            'password' => Hash::make('oldpassword123'),
            'role' => 'customer',
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me')
            ->assertStatus(200)
            ->assertJsonPath('data.user.email', 'profile@example.com');

        $this->putJson('/api/v1/profile', ['name' => 'Updated Name'])
            ->assertStatus(200)
            ->assertJsonPath('data.user.name', 'Updated Name');

        $this->putJson('/api/v1/change-password', [
            'current_password' => 'wrong-current',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertStatus(422);

        $this->putJson('/api/v1/change-password', [
            'current_password' => 'oldpassword123',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertStatus(200);

        $this->assertTrue(Hash::check('newpassword123', $user->fresh()->password));
    }
}
