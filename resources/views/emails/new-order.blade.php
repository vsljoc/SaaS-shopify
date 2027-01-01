{{-- Markdown email. Every value a shopper or owner typed goes through $md() (Markdown signs escaped) and {{ }}. --}}
<x-mail::message>
# {{ $cancelled ? 'A cancelled order was paid' : 'You have a new order' }}

@if ($cancelled)
Order {{ $md($number) }} at {{ $md($storeName) }} was cancelled before this payment arrived. Do not send it. Refund the payment from your payment account.
@else
Order {{ $md($number) }} at {{ $md($storeName) }}. {{ $payment }}.
@endif

<x-mail::table>
| Product | Pieces | Total |
|:--|--:|--:|
@foreach ($items as $item)| {{ $md($item['name']) }} | {{ $item['quantity'] }} | {{ $item['total'] }} |
@endforeach
@foreach ($money as $label => $amount)| {{ $label }} | | {{ $amount }} |
@endforeach
</x-mail::table>

**Send it to**

@foreach ($shipTo as $line){{ $md($line) }}<br>
@endforeach

@if ($notes !== '')
<x-mail::panel>
{!! nl2br(e($md($notes)), false) !!}
</x-mail::panel>
@endif

@if ($orderUrl)
<x-mail::button :url="$orderUrl">
Open the order
</x-mail::button>
@endif
@if ($buyerEmail !== '')
Reply to this email to write to {{ $buyer !== '' ? $md($buyer) : 'the shopper' }}.
@endif
</x-mail::message>
