<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RateLimitingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('login');
        RateLimiter::clear('register');
    }

    private function createUser(string $role = 'customer'): User
    {
        return User::forceCreate([
            'name' => ucfirst($role) . ' User',
            'email' => $role . '-' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'role' => $role,
        ]);
    }

    public function test_login_rate_limiting_returns_standard_429(): void
    {
        $user = $this->createUser();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ])->assertStatus(401);
        }

        $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])
            ->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Too many requests')
            ->assertJsonPath('data', null)
            ->assertJsonPath('errors', null);
    }

    public function test_register_rate_limiting_returns_standard_429(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/register', [])->assertStatus(422);
        }

        $this->postJson('/api/v1/register', [])
            ->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Too many requests')
            ->assertJsonPath('data', null)
            ->assertJsonPath('errors', null);
    }

    public function test_checkout_rate_limiting_returns_standard_429(): void
    {
        $customer = $this->createUser();
        Sanctum::actingAs($customer);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/orders')->assertStatus(422);
        }

        $this->postJson('/api/v1/orders')
            ->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Too many requests')
            ->assertJsonPath('data', null)
            ->assertJsonPath('errors', null);
    }

    public function test_cart_write_rate_limiting_returns_standard_429(): void
    {
        $customer = $this->createUser();
        Sanctum::actingAs($customer);

        for ($i = 0; $i < 60; $i++) {
            $this->postJson('/api/v1/cart/items', [])->assertStatus(422);
        }

        $this->postJson('/api/v1/cart/items', [])
            ->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Too many requests')
            ->assertJsonPath('data', null)
            ->assertJsonPath('errors', null);
    }

    public function test_product_browsing_remains_accessible_without_restrictive_rate_limit(): void
    {
        $customer = $this->createUser();
        $category = Category::create([
            'name' => 'Books',
            'slug' => 'books',
            'is_active' => true,
        ]);
        Product::create([
            'category_id' => $category->id,
            'name' => 'Laravel Guide',
            'slug' => 'laravel-guide',
            'price' => 29.99,
            'quantity' => 10,
            'is_active' => true,
        ]);

        Sanctum::actingAs($customer);

        for ($i = 0; $i < 15; $i++) {
            $this->getJson('/api/v1/products')->assertStatus(200);
        }
    }
}
