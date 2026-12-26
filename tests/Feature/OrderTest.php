<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $role = 'customer'): User
    {
        return User::forceCreate([
            'name' => ucfirst($role) . ' User',
            'email' => $role . '-' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'role' => $role,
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
            'name' => 'Sample Product',
            'slug' => 'sample-product-' . uniqid(),
            'price' => 25.50,
            'quantity' => 10,
            'is_active' => true,
        ], $overrides));
    }

    private function addToCart(User $user, Product $product, int $quantity): Cart
    {
        $cart = Cart::firstOrCreate(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
        ]);

        return $cart;
    }

    public function test_guest_cannot_checkout(): void
    {
        $this->postJson('/api/v1/orders')->assertStatus(401);
    }

    public function test_customer_can_checkout_multiple_products_and_stock_is_deducted_and_cart_cleared(): void
    {
        $customer = $this->createUser('customer');
        $otherUser = $this->createUser('customer');

        $productA = $this->createProduct(['name' => 'Mouse', 'price' => 19.99, 'quantity' => 10]);
        $productB = $this->createProduct(['name' => 'Keyboard', 'price' => 45.50, 'quantity' => 5]);

        $cart = $this->addToCart($customer, $productA, 2);
        $this->addToCart($customer, $productB, 1);

        Sanctum::actingAs($customer);

        $response = $this->postJson('/api/v1/orders', [
            'user_id' => $otherUser->id,
            'total_amount' => 0.01,
            'unit_price' => 0.01,
            'subtotal' => 0.01,
            'status' => 'delivered',
            'payment_status' => 'paid',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user_id', $customer->id)
            ->assertJsonPath('data.total_amount', '85.48')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.payment_status', 'pending')
            ->assertJsonCount(2, 'data.items');

        $orderId = $response->json('data.id');

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'user_id' => $customer->id,
            'total_amount' => 85.48,
            'status' => 'pending',
            'payment_status' => 'pending',
        ]);

        $this->assertDatabaseHas('order_items', [
            'order_id' => $orderId,
            'product_id' => $productA->id,
            'quantity' => 2,
            'unit_price' => 19.99,
            'subtotal' => 39.98,
        ]);

        $this->assertDatabaseHas('order_items', [
            'order_id' => $orderId,
            'product_id' => $productB->id,
            'quantity' => 1,
            'unit_price' => 45.50,
            'subtotal' => 45.50,
        ]);

        $this->assertSame(8, $productA->fresh()->quantity);
        $this->assertSame(4, $productB->fresh()->quantity);
        $this->assertSame(0, $cart->items()->count());
    }

    public function test_empty_cart_is_rejected(): void
    {
        $customer = $this->createUser('customer');
        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/orders')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cart']);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_inactive_product_is_rejected_and_transaction_rolls_back(): void
    {
        $customer = $this->createUser('customer');
        $activeProduct = $this->createProduct(['price' => 20.00, 'quantity' => 10, 'is_active' => true]);
        $inactiveProduct = $this->createProduct(['price' => 30.00, 'quantity' => 5, 'is_active' => false]);

        $cart = $this->addToCart($customer, $activeProduct, 2);
        $this->addToCart($customer, $inactiveProduct, 1);

        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/orders')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cart']);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertSame(10, $activeProduct->fresh()->quantity);
        $this->assertSame(2, $cart->items()->count());
    }

    public function test_insufficient_stock_rolls_back_entire_transaction_and_keeps_cart_intact(): void
    {
        $customer = $this->createUser('customer');
        $productA = $this->createProduct(['price' => 10.00, 'quantity' => 10]);
        $productB = $this->createProduct(['price' => 20.00, 'quantity' => 1]);

        $cart = $this->addToCart($customer, $productA, 3);
        $this->addToCart($customer, $productB, 2);

        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/orders')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cart']);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertSame(10, $productA->fresh()->quantity);
        $this->assertSame(1, $productB->fresh()->quantity);
        $this->assertSame(2, $cart->items()->count());
    }

    public function test_repeated_checkout_requests_cannot_create_duplicate_orders(): void
    {
        $customer = $this->createUser('customer');
        $product = $this->createProduct(['price' => 30.00, 'quantity' => 5]);
        $this->addToCart($customer, $product, 2);

        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/orders')->assertStatus(201);
        $this->postJson('/api/v1/orders')->assertStatus(422)->assertJsonValidationErrors(['cart']);

        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(3, $product->fresh()->quantity);
    }

    public function test_customer_can_view_only_own_orders_and_admin_can_view_all(): void
    {
        $customerA = $this->createUser('customer');
        $customerB = $this->createUser('customer');
        $admin = $this->createUser('admin');

        $orderA = Order::create([
            'user_id' => $customerA->id,
            'total_amount' => 50.00,
            'status' => 'pending',
            'payment_status' => 'pending',
        ]);

        $orderB = Order::create([
            'user_id' => $customerB->id,
            'total_amount' => 75.00,
            'status' => 'pending',
            'payment_status' => 'pending',
        ]);

        Sanctum::actingAs($customerA);

        $this->getJson('/api/v1/orders')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $orderA->id);

        $this->getJson("/api/v1/orders/{$orderA->id}")->assertStatus(200);
        $this->getJson("/api/v1/orders/{$orderB->id}")->assertStatus(403);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/orders')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');

        $this->getJson("/api/v1/orders/{$orderA->id}")->assertStatus(200);
        $this->getJson("/api/v1/orders/{$orderB->id}")->assertStatus(200);
    }

    public function test_admin_can_progress_order_through_valid_statuses(): void
    {
        $admin = $this->createUser('admin');
        $customer = $this->createUser('customer');
        $order = Order::create([
            'user_id' => $customer->id,
            'total_amount' => 100.00,
            'status' => Order::STATUS_PENDING,
            'payment_status' => 'pending',
        ]);

        Sanctum::actingAs($admin);

        $this->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'confirmed'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'confirmed');

        $this->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'processing'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'processing');

        $this->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'shipped'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'shipped');

        $this->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'delivered'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'delivered');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'delivered']);
    }

    public function test_admin_cannot_skip_transitions_or_update_terminal_orders(): void
    {
        $admin = $this->createUser('admin');
        $customer = $this->createUser('customer');

        $pendingOrder = Order::create([
            'user_id' => $customer->id,
            'total_amount' => 50.00,
            'status' => Order::STATUS_PENDING,
            'payment_status' => 'pending',
        ]);
        $deliveredOrder = Order::create([
            'user_id' => $customer->id,
            'total_amount' => 50.00,
            'status' => Order::STATUS_DELIVERED,
            'payment_status' => 'pending',
        ]);
        $cancelledOrder = Order::create([
            'user_id' => $customer->id,
            'total_amount' => 50.00,
            'status' => Order::STATUS_CANCELLED,
            'payment_status' => 'pending',
        ]);

        Sanctum::actingAs($admin);

        $this->patchJson("/api/v1/orders/{$pendingOrder->id}/status", ['status' => 'shipped'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        $this->patchJson("/api/v1/orders/{$deliveredOrder->id}/status", ['status' => 'cancelled'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        $this->patchJson("/api/v1/orders/{$cancelledOrder->id}/status", ['status' => 'confirmed'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }

    public function test_non_admin_and_guest_cannot_update_order_status(): void
    {
        $customer = $this->createUser('customer');
        $order = Order::create([
            'user_id' => $customer->id,
            'total_amount' => 50.00,
            'status' => Order::STATUS_PENDING,
            'payment_status' => 'pending',
        ]);

        $this->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'confirmed'])
            ->assertStatus(401);

        Sanctum::actingAs($customer);

        $this->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'confirmed'])
            ->assertStatus(403);
    }

    public function test_customer_can_cancel_own_pending_order_and_stock_is_restored_once(): void
    {
        $customer = $this->createUser('customer');
        $productA = $this->createProduct(['price' => 20.00, 'quantity' => 10]);
        $productB = $this->createProduct(['price' => 15.00, 'quantity' => 5]);

        $this->addToCart($customer, $productA, 3);
        $this->addToCart($customer, $productB, 2);

        Sanctum::actingAs($customer);

        $checkout = $this->postJson('/api/v1/orders')->assertStatus(201);
        $orderId = $checkout->json('data.id');

        $this->assertSame(7, $productA->fresh()->quantity);
        $this->assertSame(3, $productB->fresh()->quantity);

        $this->postJson("/api/v1/orders/{$orderId}/cancel")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(10, $productA->fresh()->quantity);
        $this->assertSame(5, $productB->fresh()->quantity);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $orderId,
            'product_id' => $productA->id,
            'quantity' => 3,
            'unit_price' => 20.00,
            'subtotal' => 60.00,
        ]);

        // Second cancel attempt must fail and not double-restore stock
        $this->postJson("/api/v1/orders/{$orderId}/cancel")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        $this->assertSame(10, $productA->fresh()->quantity);
        $this->assertSame(5, $productB->fresh()->quantity);
    }

    public function test_admin_cancelling_confirmed_order_restores_stock(): void
    {
        $admin = $this->createUser('admin');
        $customer = $this->createUser('customer');
        $product = $this->createProduct(['price' => 30.00, 'quantity' => 6]);

        $this->addToCart($customer, $product, 2);

        Sanctum::actingAs($customer);
        $orderId = $this->postJson('/api/v1/orders')->assertStatus(201)->json('data.id');

        $this->assertSame(4, $product->fresh()->quantity);

        Sanctum::actingAs($admin);

        $this->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'confirmed'])
            ->assertStatus(200);

        $this->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'cancelled'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(6, $product->fresh()->quantity);
    }

    public function test_customer_cancellation_authorization_and_status_restrictions(): void
    {
        $owner = $this->createUser('customer');
        $otherCustomer = $this->createUser('customer');

        $pendingOrder = Order::create([
            'user_id' => $owner->id,
            'total_amount' => 50.00,
            'status' => Order::STATUS_PENDING,
            'payment_status' => 'pending',
        ]);

        $this->postJson("/api/v1/orders/{$pendingOrder->id}/cancel")->assertStatus(401);

        Sanctum::actingAs($otherCustomer);
        $this->postJson("/api/v1/orders/{$pendingOrder->id}/cancel")->assertStatus(403);

        Sanctum::actingAs($owner);

        foreach ([Order::STATUS_CONFIRMED, Order::STATUS_SHIPPED, Order::STATUS_DELIVERED, Order::STATUS_CANCELLED] as $status) {
            $order = Order::create([
                'user_id' => $owner->id,
                'total_amount' => 50.00,
                'status' => $status,
                'payment_status' => 'pending',
            ]);

            $this->postJson("/api/v1/orders/{$order->id}/cancel")
                ->assertStatus(422)
                ->assertJsonValidationErrors(['status']);
        }
    }

    public function test_cancellation_and_stock_restoration_roll_back_together_on_failure(): void
    {
        $customer = $this->createUser('customer');
        $product = $this->createProduct(['price' => 25.00, 'quantity' => 5]);
        $this->addToCart($customer, $product, 2);

        Sanctum::actingAs($customer);
        $orderId = $this->postJson('/api/v1/orders')->assertStatus(201)->json('data.id');
        $this->assertSame(3, $product->fresh()->quantity);

        Order::updating(function () {
            throw new \RuntimeException('Simulated failure during order status update');
        });

        $this->postJson("/api/v1/orders/{$orderId}/cancel")->assertStatus(500);

        Order::flushEventListeners();

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => Order::STATUS_PENDING,
        ]);
        $this->assertSame(3, $product->fresh()->quantity);
    }

    public function test_cancel_unpaid_orders_command_cancels_expired_orders_restores_stock_and_queues_notification(): void
    {
        Queue::fake();

        $customer = $this->createUser('customer');
        $product = $this->createProduct(['price' => 40.00, 'quantity' => 10]);

        $this->addToCart($customer, $product, 2);
        Sanctum::actingAs($customer);
        $expiredOrderId = $this->postJson('/api/v1/orders')->assertStatus(201)->json('data.id');

        $this->addToCart($customer, $product, 1);
        $recentOrderId = $this->postJson('/api/v1/orders')->assertStatus(201)->json('data.id');

        $this->addToCart($customer, $product, 1);
        $paidOrderId = $this->postJson('/api/v1/orders')->assertStatus(201)->json('data.id');

        Order::where('id', $expiredOrderId)->update(['created_at' => now()->subHours(25)]);
        Order::where('id', $paidOrderId)->update([
            'created_at' => now()->subHours(25),
            'payment_status' => 'paid',
        ]);

        $this->assertSame(6, $product->fresh()->quantity);

        $this->artisan('orders:cancel-unpaid')->assertExitCode(0);

        $this->assertDatabaseHas('orders', ['id' => $expiredOrderId, 'status' => Order::STATUS_CANCELLED]);
        $this->assertDatabaseHas('orders', ['id' => $recentOrderId, 'status' => Order::STATUS_PENDING]);
        $this->assertDatabaseHas('orders', ['id' => $paidOrderId, 'status' => Order::STATUS_PENDING]);
        $this->assertSame(8, $product->fresh()->quantity);

        Queue::assertPushed(
            \Illuminate\Events\CallQueuedListener::class,
            fn ($job) => $job->class === \App\Listeners\SendOrderStatusUpdatedEmail::class
        );
    }
}
