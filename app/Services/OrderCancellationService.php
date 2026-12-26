<?php

namespace App\Services;

use App\Events\OrderStatusUpdated;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderCancellationService
{
    public function cancel(Order $order, ?string $requiredCurrentStatus = null): Order
    {
        [$cancelledOrder, $previousStatus] = DB::transaction(function () use ($order, $requiredCurrentStatus) {
            $lockedOrder = Order::where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($requiredCurrentStatus !== null && $lockedOrder->status !== $requiredCurrentStatus) {
                throw ValidationException::withMessages([
                    'status' => ["Only {$requiredCurrentStatus} orders can be cancelled."],
                ]);
            }

            if (! $lockedOrder->canTransitionTo(Order::STATUS_CANCELLED)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot transition order from '{$lockedOrder->status}' to '" . Order::STATUS_CANCELLED . "'."],
                ]);
            }

            $previousStatus = $lockedOrder->status;

            $this->restoreStockForOrder($lockedOrder);

            $lockedOrder->update(['status' => Order::STATUS_CANCELLED]);

            return [$lockedOrder, $previousStatus];
        });

        OrderStatusUpdated::dispatch($cancelledOrder, $previousStatus, Order::STATUS_CANCELLED);

        return $cancelledOrder;
    }

    public function restoreStockForOrder(Order $lockedOrder): void
    {
        $items = $lockedOrder->items()
            ->orderBy('product_id')
            ->get();

        if ($items->isEmpty()) {
            return;
        }

        $productIds = $items->pluck('product_id')
            ->unique()
            ->sort()
            ->values();

        $products = Product::whereIn('id', $productIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($items as $item) {
            $product = $products->get($item->product_id);

            if ($product) {
                $product->increment('quantity', $item->quantity);
            }
        }
    }
}
