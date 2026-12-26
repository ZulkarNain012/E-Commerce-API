<?php

namespace App\Listeners;

use App\Events\OrderPlaced;
use App\Mail\OrderConfirmationMail;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendOrderConfirmationEmail implements ShouldQueueAfterCommit
{
    public int $tries = 3;

    public array $backoff = [10, 30, 60];

    public int $timeout = 90;

    public function handle(OrderPlaced $event): void
    {
        $order = $event->order;

        $order->loadMissing(['user', 'items.product']);

        Mail::to($order->user->email)
            ->send(new OrderConfirmationMail($order));
    }

    public function failed(OrderPlaced $event, \Throwable $exception): void
    {
        Log::error('Failed to send order confirmation email.', [
            'order_id' => $event->order->id,
            'error' => $exception->getMessage(),
        ]);
    }
}
