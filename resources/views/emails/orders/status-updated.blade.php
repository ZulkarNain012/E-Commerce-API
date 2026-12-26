<x-mail::message>
# Order Status Updated

Hello {{ $order->user->name }} ({{ $order->user->email }}),

The status of your order has been updated.

**Order Summary**

- Order ID: #{{ $order->id }}
- Order Date: {{ $order->created_at?->toDateTimeString() }}
- Previous Status: {{ ucfirst($previousStatus) }}
- New Status: {{ ucfirst($newStatus) }}
- Total Amount: {{ $order->total_amount }}

@if($order->items->isNotEmpty())
**Items**

@foreach($order->items as $item)
- {{ $item->product?->name ?? 'Product #' . $item->product_id }} — Qty: {{ $item->quantity }} × {{ $item->unit_price }} = {{ $item->subtotal }}
@endforeach
@endif

Thank you for shopping with us!

Regards,

{{ config('app.name') }}
</x-mail::message>
