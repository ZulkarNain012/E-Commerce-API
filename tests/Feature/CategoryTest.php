<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $role): User
    {
        return User::forceCreate([
            'name' => ucfirst($role) . ' User',
            'email' => $role . '-' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'role' => $role,
        ]);
    }

    private function createCategory(): Category
    {
        return Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics-' . uniqid(),
            'description' => 'Electronic devices',
            'is_active' => true,
        ]);
    }

    public function test_public_can_list_categories(): void
    {
        $this->createCategory();

        $response = $this->getJson('/api/v1/categories');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    public function test_public_can_view_category(): void
    {
        $category = $this->createCategory();

        $response = $this->getJson("/api/v1/categories/{$category->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $category->id);
    }

    public function test_guest_cannot_create_category(): void
    {
        $response = $this->postJson('/api/v1/categories', [
            'name' => 'Books',
            'slug' => 'books',
        ]);

        $response->assertStatus(401);
    }

    public function test_customer_cannot_create_category(): void
    {
        Sanctum::actingAs($this->createUser('customer'));

        $response = $this->postJson('/api/v1/categories', [
            'name' => 'Books',
            'slug' => 'books',
        ]);

        $response->assertStatus(403);
    }

    public function test_admin_can_create_category(): void
    {
        Sanctum::actingAs($this->createUser('admin'));

        $response = $this->postJson('/api/v1/categories', [
            'name' => 'Books',
            'slug' => 'books',
            'description' => 'All kinds of books',
            'is_active' => true,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.slug', 'books');

        $this->assertDatabaseHas('categories', [
            'name' => 'Books',
            'slug' => 'books',
        ]);
    }

    public function test_customer_cannot_update_category(): void
    {
        Sanctum::actingAs($this->createUser('customer'));
        $category = $this->createCategory();

        $response = $this->putJson("/api/v1/categories/{$category->id}", [
            'name' => 'Updated Category',
        ]);

        $response->assertStatus(403);
    }

    public function test_admin_can_update_category(): void
    {
        Sanctum::actingAs($this->createUser('admin'));
        $category = $this->createCategory();

        $response = $this->putJson("/api/v1/categories/{$category->id}", [
            'name' => 'Updated Category',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', 'Updated Category');

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Updated Category',
        ]);
    }

    public function test_customer_cannot_delete_category(): void
    {
        Sanctum::actingAs($this->createUser('customer'));
        $category = $this->createCategory();

        $response = $this->deleteJson("/api/v1/categories/{$category->id}");

        $response->assertStatus(403);
    }

    public function test_admin_can_delete_category(): void
    {
        Sanctum::actingAs($this->createUser('admin'));
        $category = $this->createCategory();

        $response = $this->deleteJson("/api/v1/categories/{$category->id}");

        $response->assertStatus(204);

        $this->assertDatabaseMissing('categories', [
            'id' => $category->id,
        ]);
    }
}
