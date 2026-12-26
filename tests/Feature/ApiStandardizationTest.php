<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiStandardizationTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $role = 'customer'): User
    {
        return User::forceCreate([
            'name' => ucfirst($role) . ' User',
            'email' => $role . '-' . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'role' => $role,
        ]);
    }

    public function test_standard_success_response_and_user_resource_hides_sensitive_fields(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'user' => ['id', 'name', 'email', 'email_verified_at', 'created_at'],
                ],
                'errors',
            ])
            ->assertJsonPath('success', true)
            ->assertJsonPath('errors', null)
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token');

        Sanctum::actingAs(User::where('email', 'jane@example.com')->firstOrFail());

        $meResponse = $this->getJson('/api/v1/me');
        $meResponse->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('errors', null)
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token');
    }

    public function test_standard_validation_and_error_response_structures(): void
    {
        $validationResponse = $this->postJson('/api/v1/register', []);
        $validationResponse->assertStatus(422)
            ->assertJsonStructure(['success', 'message', 'data', 'errors' => ['name', 'email', 'password']])
            ->assertJsonPath('success', false)
            ->assertJsonPath('data', null);

        $unauthResponse = $this->getJson('/api/v1/products');
        $unauthResponse->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data', null)
            ->assertJsonPath('errors', null);

        Sanctum::actingAs($this->createUser('customer'));
        $forbiddenResponse = $this->postJson('/api/v1/categories', [
            'name' => 'Blocked',
            'slug' => 'blocked',
        ]);
        $forbiddenResponse->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data', null)
            ->assertJsonPath('errors', null);

        $notFoundResponse = $this->getJson('/api/v1/categories/999999');
        $notFoundResponse->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data', null)
            ->assertJsonPath('errors', null);
    }

    public function test_product_and_order_endpoints_preserve_pagination_metadata_and_resources(): void
    {
        $admin = $this->createUser('admin');
        $category = Category::create([
            'name' => 'Gadgets',
            'slug' => 'gadgets',
            'is_active' => true,
        ]);

        Product::create([
            'category_id' => $category->id,
            'name' => 'Phone',
            'slug' => 'phone',
            'price' => 599.00,
            'quantity' => 5,
            'is_active' => true,
        ]);

        Order::create([
            'user_id' => $admin->id,
            'total_amount' => 599.00,
            'status' => 'pending',
            'payment_status' => 'pending',
        ]);

        Sanctum::actingAs($admin);

        $productsResponse = $this->getJson('/api/v1/products');
        $productsResponse->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    '*' => ['id', 'category_id', 'name', 'slug', 'price', 'quantity', 'is_active', 'image_url', 'category'],
                ],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
                'errors',
            ])
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 1);

        $ordersResponse = $this->getJson('/api/v1/orders');
        $ordersResponse->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    '*' => ['id', 'user_id', 'total_amount', 'status', 'created_at'],
                ],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
                'errors',
            ])
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 1);
    }

    public function test_unsupported_order_update_and_delete_routes_are_disabled(): void
    {
        $admin = $this->createUser('admin');
        $order = Order::create([
            'user_id' => $admin->id,
            'total_amount' => 100.00,
            'status' => 'pending',
            'payment_status' => 'pending',
        ]);

        Sanctum::actingAs($admin);

        $this->putJson("/api/v1/orders/{$order->id}", ['status' => 'cancelled'])
            ->assertStatus(405);

        $this->deleteJson("/api/v1/orders/{$order->id}")
            ->assertStatus(405);
    }

    public function test_scramble_api_documentation_generates_successfully(): void
    {
        $this->get('/docs/api')->assertStatus(200);

        $this->get('/docs/api.json')
            ->assertStatus(200)
            ->assertJsonStructure(['openapi', 'info', 'paths']);
    }
}
