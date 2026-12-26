<?php

namespace App\Listeners;

use App\Events\OrderStatusUpdated;
use App\Mail\OrderStatusUpdatedMail;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendOrderStatusUpdatedEmail implements ShouldQueueAfterCommit
{
    public int $tries = 3;

    public array $backoff = [10, 30, 60];

    public int $timeout = 90;

    public function handle(OrderStatusUpdated $event): void
    {
        $order = $event->order;

        $order->loadMissing(['user', 'items.product']);

        Mail::to($order->user->email)
            ->send(new OrderStatusUpdatedMail(
                $order,
                $event->previousStatus,
                $event->newStatus
            ));
    }

    public function failed(OrderStatusUpdated $event, \Throwable $exception): void
    {
        Log::error('Failed to send order status updated email.', [
            'order_id' => $event->order->id,
            'previous_status' => $event->previousStatus,
            'new_status' => $event->newStatus,
            'error' => $exception->getMessage(),
        ]);
    }
}
