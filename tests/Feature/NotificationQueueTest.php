<?php

namespace Tests\Feature;

use App\Events\OrderPlaced;
use App\Events\OrderStatusUpdated;
use App\Listeners\SendOrderConfirmationEmail;
use App\Listeners\SendOrderStatusUpdatedEmail;
use App\Mail\OrderConfirmationMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationQueueTest extends TestCase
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
            'name' => 'Electronics',
            'slug' => 'electronics-' . uniqid(),
            'is_active' => true,
        ]);

        return Product::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Wireless Keyboard',
            'slug' => 'wireless-keyboard-' . uniqid(),
            'price' => 45.00,
            'quantity' => 10,
            'is_active' => true,
        ], $overrides));
    }

    private function addToCart(User $user, Product $product, int $quantity): void
    {
        $cart = Cart::firstOrCreate(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
        ]);
    }

    public function test_order_confirmation_email_is_queued_after_successful_checkout(): void
    {
        Queue::fake();

        $customer = $this->createUser('customer');
        $product = $this->createProduct(['price' => 25.00, 'quantity' => 5]);
        $this->addToCart($customer, $product, 2);

        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/orders')->assertStatus(201);

        Queue::assertPushed(
            CallQueuedListener::class,
            fn (CallQueuedListener $job) => $job->class === SendOrderConfirmationEmail::class
        );
    }

    public function test_failed_checkout_does_not_dispatch_email(): void
    {
        Event::fake([OrderPlaced::class]);

        $customer = $this->createUser('customer');
        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/orders')->assertStatus(422);

        Event::assertNotDispatched(OrderPlaced::class);
    }

    public function test_successful_status_update_queues_notification(): void
    {
        Queue::fake();

        $admin = $this->createUser('admin');
        $customer = $this->createUser('customer');
        $order = Order::create([
            'user_id' => $customer->id,
            'total_amount' => 50.00,
            'status' => Order::STATUS_PENDING,
            'payment_status' => 'pending',
        ]);

        Sanctum::actingAs($admin);

        $this->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'confirmed'])
            ->assertStatus(200);

        Queue::assertPushed(
            CallQueuedListener::class,
            fn (CallQueuedListener $job) => $job->class === SendOrderStatusUpdatedEmail::class
        );
    }

    public function test_invalid_status_transition_does_not_queue_notification(): void
    {
        Event::fake([OrderStatusUpdated::class]);

        $admin = $this->createUser('admin');
        $customer = $this->createUser('customer');
        $order = Order::create([
            'user_id' => $customer->id,
            'total_amount' => 50.00,
            'status' => Order::STATUS_PENDING,
            'payment_status' => 'pending',
        ]);

        Sanctum::actingAs($admin);

        $this->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'delivered'])
            ->assertStatus(422);

        Event::assertNotDispatched(OrderStatusUpdated::class);
    }

    public function test_successful_cancellation_queues_notification(): void
    {
        Queue::fake();

        $customer = $this->createUser('customer');
        $order = Order::create([
            'user_id' => $customer->id,
            'total_amount' => 50.00,
            'status' => Order::STATUS_PENDING,
            'payment_status' => 'pending',
        ]);

        Sanctum::actingAs($customer);

        $this->postJson("/api/v1/orders/{$order->id}/cancel")->assertStatus(200);

        Queue::assertPushed(
            CallQueuedListener::class,
            fn (CallQueuedListener $job) => $job->class === SendOrderStatusUpdatedEmail::class
        );
    }

    public function test_emails_contain_correct_order_information(): void
    {
        Mail::fake();

        $customer = $this->createUser('customer');
        $product = $this->createProduct(['name' => 'Mechanical Mouse', 'price' => 35.00, 'quantity' => 5]);
        $this->addToCart($customer, $product, 2);

        Sanctum::actingAs($customer);
        $orderId = $this->postJson('/api/v1/orders')->assertStatus(201)->json('data.id');

        $order = Order::with(['user', 'items.product'])->findOrFail($orderId);

        Mail::assertSent(OrderConfirmationMail::class, function (OrderConfirmationMail $mail) use ($customer) {
            return $mail->hasTo($customer->email);
        });

        $confirmationHtml = (new OrderConfirmationMail($order))->render();
        $this->assertStringContainsString("#{$order->id}", $confirmationHtml);
        $this->assertStringContainsString('Mechanical Mouse', $confirmationHtml);
        $this->assertStringContainsString('35.00', $confirmationHtml);
        $this->assertStringContainsString('70.00', $confirmationHtml);

        $statusHtml = (new OrderStatusUpdatedMail($order, 'pending', 'confirmed'))->render();
        $this->assertStringContainsString("#{$order->id}", $statusHtml);
        $this->assertStringContainsString('Pending', $statusHtml);
        $this->assertStringContainsString('Confirmed', $statusHtml);
        $this->assertStringContainsString($customer->name, $statusHtml);
        $this->assertStringContainsString($customer->email, $statusHtml);
        $this->assertStringContainsString('Mechanical Mouse', $statusHtml);
    }

    public function test_database_queue_failed_job_and_retry_configuration_exist(): void
    {
        $this->assertSame('database', config('queue.connections.database.driver'));
        $this->assertSame('database-uuids', config('queue.failed.driver'));
        $this->assertTrue(Schema::hasTable('jobs'));
        $this->assertTrue(Schema::hasTable('failed_jobs'));

        $confirmationListener = new SendOrderConfirmationEmail();
        $statusListener = new SendOrderStatusUpdatedEmail();

        $this->assertInstanceOf(ShouldQueueAfterCommit::class, $confirmationListener);
        $this->assertInstanceOf(ShouldQueueAfterCommit::class, $statusListener);
        $this->assertSame(3, $confirmationListener->tries);
        $this->assertSame([10, 30, 60], $confirmationListener->backoff);
        $this->assertSame(90, $confirmationListener->timeout);
        $this->assertSame(3, $statusListener->tries);
        $this->assertSame([10, 30, 60], $statusListener->backoff);
        $this->assertSame(90, $statusListener->timeout);
    }

    public function test_jobs_are_queued_in_database_not_executed_synchronously(): void
    {
        config(['queue.default' => 'database']);

        $customer = $this->createUser('customer');
        $product = $this->createProduct(['price' => 20.00, 'quantity' => 5]);
        $this->addToCart($customer, $product, 1);

        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/orders')->assertStatus(201);

        $this->assertDatabaseCount('jobs', 1);
    }
}
