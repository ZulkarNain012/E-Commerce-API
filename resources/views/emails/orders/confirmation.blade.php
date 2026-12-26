
<x-mail::message>
# Order Confirmed!

Hello {{ $order->user->name }},

Your order has been successfully placed.

**Order Details**

- Order ID: #{{ $order->id }}
- Order Date: {{ $order->created_at?->toDateTimeString() }}
- Total Amount: {{ $order->total_amount }}
- Status: {{ ucfirst($order->status) }}

@if($order->items->isNotEmpty())
**Ordered Items**

@foreach($order->items as $item)
- {{ $item->product?->name ?? 'Product #' . $item->product_id }} — Qty: {{ $item->quantity }} × {{ $item->unit_price }} = {{ $item->subtotal }}
@endforeach
@endif

Thank you for shopping with us!

Regards,

{{ config('app.name') }}
</x-mail::message>
