<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\OrderPlaced;
use App\Events\OrderStatusUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\OrderIndexRequest;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Requests\UpdateOrderStatusRequest;
use App\Http\Resources\OrderResource;
use App\Http\Traits\ApiResponse;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Services\OrderCancellationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    use ApiResponse;

    // Get accessible orders
    public function index(OrderIndexRequest $request)
    {
        $this->authorize('viewAny', Order::class);

        $user = $request->user();

        $perPage = $request->validated()['per_page'] ?? 10;

        $query = Order::with('items.product');

        // Customers can see only their own orders
        if ($user->role !== 'admin') {
            $query->where('user_id', $user->id);
        }

        $orders = $query->latest()->paginate($perPage);

        return $this->paginatedResponse(
            OrderResource::collection($orders),
            'Orders fetched successfully'
        );
    }

    public function store(StoreOrderRequest $request)
    {
        $user = $request->user();

        $order = DB::transaction(function () use ($user) {
            $cart = Cart::where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $cart) {
                throw ValidationException::withMessages([
                    'cart' => ['Your cart is empty.'],
                ]);
            }

            $cartItems = CartItem::where('cart_id', $cart->id)
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get();

            if ($cartItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'cart' => ['Your cart is empty.'],
                ]);
            }

            $productIds = $cartItems->pluck('product_id')
                ->unique()
                ->sort()
                ->values();

            $products = Product::whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $totalCents = 0;
            $orderItemsData = [];

            foreach ($cartItems as $cartItem) {
                $product = $products->get($cartItem->product_id);

                if (! $product) {
                    throw ValidationException::withMessages([
                        'cart' => ['One or more products in your cart no longer exist.'],
                    ]);
                }

                if (! $product->is_active) {
                    throw ValidationException::withMessages([
                        'cart' => ["Product '{$product->name}' is no longer available."],
                    ]);
                }

                if ($cartItem->quantity < 1) {
                    throw ValidationException::withMessages([
                        'cart' => ["Invalid quantity for '{$product->name}'."],
                    ]);
                }

                if ($product->quantity < $cartItem->quantity) {
                    throw ValidationException::withMessages([
                        'cart' => ["Insufficient stock for '{$product->name}'."],
                    ]);
                }

                $unitPriceCents = (int) round(((float) $product->price) * 100);
                $subtotalCents = $unitPriceCents * $cartItem->quantity;
                $totalCents += $subtotalCents;

                $orderItemsData[] = [
                    'product' => $product,
                    'quantity' => $cartItem->quantity,
                    'unit_price' => number_format($unitPriceCents / 100, 2, '.', ''),
                    'subtotal' => number_format($subtotalCents / 100, 2, '.', ''),
                ];
            }

            $order = Order::create([
                'user_id' => $user->id,
                'total_amount' => number_format($totalCents / 100, 2, '.', ''),
                'status' => 'pending',
                'payment_status' => 'pending',
            ]);

            foreach ($orderItemsData as $itemData) {
                $order->items()->create([
                    'product_id' => $itemData['product']->id,
                    'quantity' => $itemData['quantity'],
                    'unit_price' => $itemData['unit_price'],
                    'subtotal' => $itemData['subtotal'],
                ]);

                $itemData['product']->decrement('quantity', $itemData['quantity']);
            }

            $cart->items()->delete();

            return $order;
        });

        OrderPlaced::dispatch($order);

        $order->load('items.product');

        return $this->successResponse(
            new OrderResource($order),
            'Order created successfully',
            201
        );
    }

    // Get a particular order
    public function show(Order $order)
    {
        $this->authorize('view', $order);

        $order->load('items.product');

        return $this->successResponse(
            new OrderResource($order),
            'Order fetched successfully'
        );
    }

    public function updateStatus(
        UpdateOrderStatusRequest $request,
        Order $order,
        OrderCancellationService $cancellationService
    ) {
        $this->authorize('updateStatus', $order);

        $newStatus = $request->validated()['status'];

        if ($newStatus === Order::STATUS_CANCELLED) {
            $updatedOrder = $cancellationService->cancel($order);
        } else {
            [$updatedOrder, $previousStatus] = DB::transaction(function () use ($order, $newStatus) {
                $lockedOrder = Order::where('id', $order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $lockedOrder->canTransitionTo($newStatus)) {
                    throw ValidationException::withMessages([
                        'status' => ["Cannot transition order from '{$lockedOrder->status}' to '{$newStatus}'."],
                    ]);
                }

                $previousStatus = $lockedOrder->status;

                $lockedOrder->update(['status' => $newStatus]);

                return [$lockedOrder, $previousStatus];
            });

            OrderStatusUpdated::dispatch($updatedOrder, $previousStatus, $newStatus);
        }

        $updatedOrder->load('items.product');

        return $this->successResponse(
            new OrderResource($updatedOrder),
            'Order status updated successfully'
        );
    }

    public function cancel(Order $order, OrderCancellationService $cancellationService)
    {
        $this->authorize('cancel', $order);

        $cancelledOrder = $cancellationService->cancel($order, Order::STATUS_PENDING);

        $cancelledOrder->load('items.product');

        return $this->successResponse(
            new OrderResource($cancelledOrder),
            'Order cancelled successfully'
        );
    }
}
