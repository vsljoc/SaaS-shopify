<p>Hello {{ $name }},</p>
<p>A customer of your Shopify store {{ $shop }} asked which data is kept about them. Shopify passes such a request on to you and to every app you use. In your Shopify admin you see who it is @if ($request !== '' && $request !== '0')(request {{ $request }})@endif. You answer the customer; below is what {{ config('app.name') }} has.</p>
<p><strong>About the person: nothing.</strong> We never read or keep names, addresses, phone numbers or email addresses of your customers.</p>
@if ($orders === [])
<p><strong>About their orders: nothing</strong> that Shopify named in this request.</p>
@else
<p><strong>About their orders</strong> we keep this, to count your stock:</p>
<table cellpadding="6" cellspacing="0" style="border-collapse:collapse">
@foreach ($orders as $order)
<tr>
<td style="border-bottom:1px solid #dddddd"><strong>{{ $order['number'] }}</strong><br><small>{{ $order['at'] }}</small></td>
<td style="border-bottom:1px solid #dddddd">@foreach ($order['lines'] as $line){{ $line }}@unless ($loop->last)<br>@endunless @endforeach</td>
</tr>
@endforeach
</table>
@endif
<p><small>If the customer wants their data deleted, ask for it in your Shopify admin. Shopify tells us, and we remove the order numbers by ourselves.</small></p>
