<x-mail::message>
# Your cart is still here

Hello {{ $md($customerName) }},

You left this in your cart at {{ $md($storeName) }}:

@foreach ($items as $item)
- {{ $item['quantity'] }} × {{ $md($item['name']) }}, {{ $item['total'] }}
@endforeach

@if ($coupon)
Type the code **{{ $coupon }}** at checkout for a discount.
@endif

<x-mail::button :url="$cartUrl">
Open your cart
</x-mail::button>

Prices and stock can change until you order. We remind you only once.

You get this because you said yes to emails from {{ $md($storeName) }}. [Change that in your settings]({{ $settingsUrl }}).
</x-mail::message>
