<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductTest extends TestCase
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

    private function createProduct(Category $category): Product
    {
        return Product::create([
            'category_id' => $category->id,
            'name' => 'Sample Product',
            'slug' => 'sample-product-' . uniqid(),
            'description' => 'Sample product description',
            'price' => 99.99,
            'quantity' => 10,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_list_products(): void
    {
        Sanctum::actingAs($this->createUser('admin'));

        $response = $this->getJson('/api/v1/products');

        $response->assertStatus(200);
    }

    public function test_admin_can_create_product(): void
    {
        $admin = $this->createUser('admin');
        $category = $this->createCategory();

        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/v1/products', [
            'category_id' => $category->id,
            'name' => 'Wireless Mouse',
            'slug' => 'wireless-mouse',
            'description' => 'Ergonomic wireless mouse',
            'price' => 49.99,
            'quantity' => 25,
            'is_active' => true,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('products', [
            'category_id' => $category->id,
            'name' => 'Wireless Mouse',
            'slug' => 'wireless-mouse',
        ]);
    }

    public function test_admin_can_update_product(): void
    {
        $admin = $this->createUser('admin');
        $category = $this->createCategory();
        $product = $this->createProduct($category);

        Sanctum::actingAs($admin);

        $response = $this->putJson("/api/v1/products/{$product->id}", [
            'name' => 'Updated Product Name',
            'price' => 149.99,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Updated Product Name',
            'price' => 149.99,
        ]);
    }

    public function test_admin_can_delete_product(): void
    {
        $admin = $this->createUser('admin');
        $category = $this->createCategory();
        $product = $this->createProduct($category);

        Sanctum::actingAs($admin);

        $response = $this->deleteJson("/api/v1/products/{$product->id}");

        $response->assertStatus(204);

        $this->assertDatabaseMissing('products', [
            'id' => $product->id,
        ]);
    }

    public function test_customer_cannot_create_product(): void
    {
        $customer = $this->createUser('customer');
        $category = $this->createCategory();

        Sanctum::actingAs($customer);

        $response = $this->postJson('/api/v1/products', [
            'category_id' => $category->id,
            'name' => 'Blocked Product',
            'slug' => 'blocked-product',
            'price' => 29.99,
            'quantity' => 5,
        ]);

        $response->assertStatus(403);
    }

    public function test_customer_cannot_update_product(): void
    {
        $customer = $this->createUser('customer');
        $category = $this->createCategory();
        $product = $this->createProduct($category);

        Sanctum::actingAs($customer);

        $response = $this->putJson("/api/v1/products/{$product->id}", [
            'name' => 'Unauthorized Update',
        ]);

        $response->assertStatus(403);
    }

    public function test_customer_cannot_delete_product(): void
    {
        $customer = $this->createUser('customer');
        $category = $this->createCategory();
        $product = $this->createProduct($category);

        Sanctum::actingAs($customer);

        $response = $this->deleteJson("/api/v1/products/{$product->id}");

        $response->assertStatus(403);
    }

    private function fakePng(string $name = 'product.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')
        );
    }

    public function test_product_validation_errors(): void
    {
        $admin = $this->createUser('admin');

        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/v1/products', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'category_id',
                'name',
                'slug',
                'price',
                'quantity',
            ]);
    }

    public function test_admin_can_create_product_with_valid_image(): void
    {
        Storage::fake('public');

        $admin = $this->createUser('admin');
        $category = $this->createCategory();

        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/v1/products', [
            'category_id' => $category->id,
            'name' => 'Camera',
            'slug' => 'camera',
            'price' => 499.99,
            'quantity' => 5,
            'image' => $this->fakePng('camera.png'),
        ]);

        $response->assertStatus(201);

        $product = Product::where('slug', 'camera')->firstOrFail();

        $this->assertNotNull($product->image_url);
        Storage::disk('public')->assertExists($product->image_url);
    }

    public function test_admin_can_replace_product_image_and_old_image_is_deleted(): void
    {
        Storage::fake('public');

        $admin = $this->createUser('admin');
        $category = $this->createCategory();

        $oldPath = $this->fakePng('old.png')->store('products', 'public');
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Camera',
            'slug' => 'camera-replace',
            'price' => 499.99,
            'quantity' => 5,
            'is_active' => true,
            'image_url' => $oldPath,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->putJson("/api/v1/products/{$product->id}", [
            'image' => $this->fakePng('new.png'),
        ]);

        $response->assertStatus(200);

        $product->refresh();

        $this->assertNotEquals($oldPath, $product->image_url);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($product->image_url);
    }

    public function test_admin_deleting_product_with_image_deletes_image_from_storage(): void
    {
        Storage::fake('public');

        $admin = $this->createUser('admin');
        $category = $this->createCategory();

        $imagePath = $this->fakePng('delete.png')->store('products', 'public');
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Camera',
            'slug' => 'camera-delete',
            'price' => 499.99,
            'quantity' => 5,
            'is_active' => true,
            'image_url' => $imagePath,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->deleteJson("/api/v1/products/{$product->id}");

        $response->assertStatus(204);
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        Storage::disk('public')->assertMissing($imagePath);
    }

    public function test_product_creation_invalidates_product_listing_cache(): void
    {
        $admin = $this->createUser('admin');
        $category = $this->createCategory();

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/products')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $this->postJson('/api/v1/products', [
            'category_id' => $category->id,
            'name' => 'Cached Product',
            'slug' => 'cached-product',
            'price' => 19.99,
            'quantity' => 3,
        ])->assertStatus(201);

        $this->getJson('/api/v1/products')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'cached-product');
    }

    public function test_product_update_invalidates_product_listing_cache(): void
    {
        $admin = $this->createUser('admin');
        $category = $this->createCategory();
        $product = $this->createProduct($category);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/products')
            ->assertStatus(200)
            ->assertJsonPath('data.0.name', 'Sample Product');

        $this->putJson("/api/v1/products/{$product->id}", [
            'name' => 'Freshly Cached Name',
        ])->assertStatus(200);

        $this->getJson('/api/v1/products')
            ->assertStatus(200)
            ->assertJsonPath('data.0.name', 'Freshly Cached Name');
    }

    public function test_product_deletion_invalidates_product_listing_cache(): void
    {
        $admin = $this->createUser('admin');
        $category = $this->createCategory();
        $product = $this->createProduct($category);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/products')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->deleteJson("/api/v1/products/{$product->id}")
            ->assertStatus(204);

        $this->getJson('/api/v1/products')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    public function test_admin_can_search_filter_sort_and_paginate_products(): void
    {
        $admin = $this->createUser('admin');
        $electronics = $this->createCategory();
        $books = Category::create([
            'name' => 'Books',
            'slug' => 'books-' . uniqid(),
            'is_active' => true,
        ]);

        Product::create([
            'category_id' => $electronics->id,
            'name' => 'Alpha Phone',
            'slug' => 'alpha-phone',
            'price' => 300.00,
            'quantity' => 5,
            'is_active' => true,
        ]);
        Product::create([
            'category_id' => $electronics->id,
            'name' => 'Beta Phone',
            'slug' => 'beta-phone',
            'price' => 150.00,
            'quantity' => 5,
            'is_active' => true,
        ]);
        Product::create([
            'category_id' => $books->id,
            'name' => 'Gamma Book',
            'slug' => 'gamma-book',
            'price' => 25.00,
            'quantity' => 5,
            'is_active' => true,
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/products?search=Phone&category_id=' . $electronics->id . '&min_price=100&max_price=350&sort=price&per_page=1')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'beta-phone')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 1);
    }
}
