<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CartTest extends TestCase
{
    use RefreshDatabase;

    private function createCustomer(): User
    {
        return User::forceCreate([
            'name' => 'Customer',
            'email' => 'customer-' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'role' => 'customer',
        ]);
    }

    private function createProduct(array $overrides = []): Product
    {
        $category = Category::create([
            'name' => 'Category',
            'slug' => 'category-' . uniqid(),
            'is_active' => true,
        ]);

        return Product::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Test Product',
            'slug' => 'test-product-' . uniqid(),
            'price' => 25.00,
            'quantity' => 10,
            'is_active' => true,
        ], $overrides));
    }

    public function test_guest_cannot_access_cart_endpoints(): void
    {
        $this->getJson('/api/v1/cart')->assertStatus(401);
        $this->postJson('/api/v1/cart/items', ['product_id' => 1, 'quantity' => 1])->assertStatus(401);
        $this->putJson('/api/v1/cart/items/1', ['quantity' => 1])->assertStatus(401);
        $this->deleteJson('/api/v1/cart/items/1')->assertStatus(401);
        $this->deleteJson('/api/v1/cart')->assertStatus(401);
    }

    public function test_authenticated_customer_can_fetch_own_cart_with_product_details_and_totals(): void
    {
        $customer = $this->createCustomer();
        $otherUser = $this->createCustomer();
        $product = $this->createProduct(['price' => 15.50, 'quantity' => 8]);

        $otherCart = Cart::create(['user_id' => $otherUser->id]);
        CartItem::create([
            'cart_id' => $otherCart->id,
            'product_id' => $product->id,
            'quantity' => 3,
        ]);

        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/cart/items', [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertStatus(201);

        $response = $this->getJson('/api/v1/cart');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.product_id', $product->id)
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.items.0.unit_price', '15.50')
            ->assertJsonPath('data.items.0.subtotal', '31.00')
            ->assertJsonPath('data.items.0.product.name', $product->name)
            ->assertJsonPath('data.total', '31.00');
    }

    public function test_adding_same_product_twice_increases_quantity_without_duplicate_row(): void
    {
        $customer = $this->createCustomer();
        $product = $this->createProduct(['price' => 10.00, 'quantity' => 10]);

        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/cart/items', [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertStatus(201);

        $response = $this->postJson('/api/v1/cart/items', [
            'product_id' => $product->id,
            'quantity' => 3,
        ]);

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.quantity', 5)
            ->assertJsonPath('data.total', '50.00');

        $this->assertDatabaseCount('cart_items', 1);
        $this->assertDatabaseHas('cart_items', [
            'product_id' => $product->id,
            'quantity' => 5,
        ]);
        $this->assertSame(10, $product->fresh()->quantity);
    }

    public function test_customer_can_update_and_remove_cart_item_and_clear_cart(): void
    {
        $customer = $this->createCustomer();
        $otherUser = $this->createCustomer();
        $productA = $this->createProduct(['price' => 20.00, 'quantity' => 10]);
        $productB = $this->createProduct(['price' => 5.00, 'quantity' => 10]);

        $otherCart = Cart::create(['user_id' => $otherUser->id]);
        $otherItem = CartItem::create([
            'cart_id' => $otherCart->id,
            'product_id' => $productA->id,
            'quantity' => 1,
        ]);

        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/cart/items', ['product_id' => $productA->id, 'quantity' => 1])->assertStatus(201);
        $this->postJson('/api/v1/cart/items', ['product_id' => $productB->id, 'quantity' => 2])->assertStatus(201);

        $cartItem = CartItem::whereHas('cart', fn ($q) => $q->where('user_id', $customer->id))
            ->where('product_id', $productA->id)
            ->firstOrFail();

        $this->putJson("/api/v1/cart/items/{$cartItem->id}", ['quantity' => 4])
            ->assertStatus(200)
            ->assertJsonPath('data.total', '90.00');

        $this->deleteJson("/api/v1/cart/items/{$cartItem->id}")
            ->assertStatus(204);

        $this->assertDatabaseMissing('cart_items', ['id' => $cartItem->id]);

        $this->deleteJson('/api/v1/cart')
            ->assertStatus(204);

        $this->assertSame(0, $customer->cart->items()->count());
        $this->assertDatabaseHas('cart_items', ['id' => $otherItem->id]);
    }

    public function test_cart_validation_rules_and_client_price_ignored(): void
    {
        $customer = $this->createCustomer();
        $activeProduct = $this->createProduct(['price' => 50.00, 'quantity' => 3, 'is_active' => true]);
        $inactiveProduct = $this->createProduct(['price' => 30.00, 'quantity' => 5, 'is_active' => false]);

        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/cart/items', [
            'product_id' => 999999,
            'quantity' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors(['product_id']);

        $this->postJson('/api/v1/cart/items', [
            'product_id' => $inactiveProduct->id,
            'quantity' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors(['product_id']);

        $this->postJson('/api/v1/cart/items', [
            'product_id' => $activeProduct->id,
            'quantity' => 0,
        ])->assertStatus(422)->assertJsonValidationErrors(['quantity']);

        $this->postJson('/api/v1/cart/items', [
            'product_id' => $activeProduct->id,
            'quantity' => -2,
        ])->assertStatus(422)->assertJsonValidationErrors(['quantity']);

        $this->postJson('/api/v1/cart/items', [
            'product_id' => $activeProduct->id,
            'quantity' => 4,
        ])->assertStatus(422)->assertJsonValidationErrors(['quantity']);

        $response = $this->postJson('/api/v1/cart/items', [
            'product_id' => $activeProduct->id,
            'quantity' => 2,
            'price' => 0.01,
            'total' => 0.02,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.items.0.unit_price', '50.00')
            ->assertJsonPath('data.total', '100.00');

        $cartItemId = $response->json('data.items.0.id');

        $this->putJson("/api/v1/cart/items/{$cartItemId}", [
            'quantity' => 10,
        ])->assertStatus(422)->assertJsonValidationErrors(['quantity']);
    }

    public function test_customer_cannot_update_or_delete_another_users_cart_item(): void
    {
        $owner = $this->createCustomer();
        $intruder = $this->createCustomer();
        $product = $this->createProduct(['quantity' => 10]);

        $cart = Cart::create(['user_id' => $owner->id]);
        $item = CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        Sanctum::actingAs($intruder);

        $this->putJson("/api/v1/cart/items/{$item->id}", ['quantity' => 5])
            ->assertStatus(403);

        $this->deleteJson("/api/v1/cart/items/{$item->id}")
            ->assertStatus(403);

        $this->assertDatabaseHas('cart_items', [
            'id' => $item->id,
            'quantity' => 2,
        ]);
    }
}
