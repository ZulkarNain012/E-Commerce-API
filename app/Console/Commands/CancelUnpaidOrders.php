<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\OrderCancellationService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class CancelUnpaidOrders extends Command
{
    protected $signature = 'orders:cancel-unpaid';

    protected $description = 'Cancel unpaid orders older than 24 hours';

    public function handle(OrderCancellationService $cancellationService): int
    {
        $orders = Order::where('status', Order::STATUS_PENDING)
            ->where('payment_status', 'pending')
            ->where('created_at', '<=', now()->subHours(24))
            ->get();

        $cancelledCount = 0;

        foreach ($orders as $order) {
            try {
                $cancellationService->cancel($order, Order::STATUS_PENDING);
                $cancelledCount++;
            } catch (ValidationException) {
                // Order status changed concurrently
            }
        }

        $this->info(
            "{$cancelledCount} unpaid orders cancelled successfully."
        );

        return self::SUCCESS;
    }
}
