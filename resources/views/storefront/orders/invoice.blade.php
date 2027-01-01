{{-- The invoice of an order, made for printing (App\Services\InvoiceService). Needs $order, $seller, $extra, $extraTax, $taxes, $title and $back. --}}
@use('App\Support\Money')
@use('App\Support\Gst')
@php($gst = $order->tax_minor > 0)
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $title }} {{ $order->invoice_number }}</title>
<style>
body { margin: 0; background: #fff; color: #1c1c1a; font: 15px/1.5 system-ui, sans-serif; }
main { max-width: 820px; margin: 0 auto; padding: 32px 20px; overflow-wrap: anywhere; }
h1 { margin: 0 0 24px; font-size: 26px; line-height: 1.2; }
h2 { margin: 0 0 4px; font-size: 15px; }
p { margin: 0 0 4px; white-space: pre-line; }
.two { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 24px; margin-bottom: 28px; }
.scroll { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; }
th, td { padding: 8px 10px 8px 0; border-bottom: 1px solid #ddd; text-align: left; vertical-align: top; }
.r { text-align: right; white-space: nowrap; }
tfoot td { border: 0; padding: 4px 10px 4px 0; }
tfoot tr:last-child td { font-weight: 700; font-size: 17px; }
.bar { display: flex; gap: 12px; align-items: center; margin-bottom: 28px; }
button, .bar a { min-height: 44px; padding: 0 16px; border: 1px solid #1c1c1a; border-radius: 8px; background: #fff; color: inherit; font: inherit; display: inline-flex; align-items: center; text-decoration: none; cursor: pointer; }
@media print { .bar { display: none; } main { padding: 0; } }
</style>
</head>
<body><main>
<div class="bar"><button type="button" onclick="window.print()">Print or save as PDF</button><a href="{{ $back }}">Back to the order</a></div>
<h1>{{ $title }}</h1>
<div class="two">
    <div><h2>{{ $seller['legal_name'] ?? '' }}</h2><p>{{ $seller['address'] ?? '' }}</p><p>{{ $seller['email'] ?? '' }}</p><p>{{ $seller['phone'] ?? '' }}</p>@if (filled($seller['gstin'] ?? null))<p>GSTIN {{ $seller['gstin'] }}</p>@endif</div>
    <div><p><strong>Number</strong> {{ $order->invoice_number }}</p><p><strong>Date</strong> {{ $order->invoiced_at->local()->format('j F Y') }}</p><p><strong>Order</strong> {{ $order->order_number }}</p></div>
    <div><h2>Delivered to</h2><p>{{ $order->shipping_name }}</p><p>{{ $order->shipping_address }}</p><p>{{ $order->shipping_city }}, {{ $order->shipping_state }} {{ $order->shipping_postal_code }}</p>@if ($gst)<p>Place of supply: {{ $order->shipping_state }}</p>@endif</div>
</div>
<div class="scroll"><table>
    <thead><tr><th scope="col">Item</th>@if ($gst)<th scope="col">HSN</th>@endif<th scope="col" class="r">Quantity</th><th scope="col" class="r">Price</th>@if ($gst)<th scope="col" class="r">Before tax</th><th scope="col" class="r">GST</th>@endif<th scope="col" class="r">Amount</th></tr></thead>
    <tbody>
    @foreach ($order->items as $i)
        @php($paid = $i->line_total_minor - $i->discount_minor)
        <tr><td>{{ $i->product_name }}{{ $i->variant_title ? ' ('.$i->variant_title.')' : '' }}</td>@if ($gst)<td>{{ $i->hsn_code }}</td>@endif<td class="r">{{ $i->quantity }}</td><td class="r">{{ Money::format($i->unit_price_minor) }}</td>@if ($gst)<td class="r">{{ Money::format($paid - $i->tax_minor) }}</td><td class="r">{{ Money::format($i->tax_minor) }} ({{ Gst::percent((int) $i->tax_rate) }})</td>@endif<td class="r">{{ Money::format($paid) }}</td></tr>
    @endforeach
    @if ($extra > 0)
        <tr><td>Delivery{{ $order->cod_fee_minor > 0 ? ' and cash handling' : '' }}</td>@if ($gst)<td></td>@endif<td class="r">1</td><td class="r">{{ Money::format($extra) }}</td>@if ($gst)<td class="r">{{ Money::format($extra - $extraTax) }}</td><td class="r">{{ Money::format($extraTax) }}</td>@endif<td class="r">{{ Money::format($extra) }}</td></tr>
    @endif
    </tbody>
    <tfoot>
    @php($span = $gst ? 6 : 3)
    @if ($order->discount_minor > 0)<tr><td colspan="{{ $span }}" class="r">Discount {{ $order->coupon_code }}, already taken off above</td><td class="r">{{ Money::format($order->discount_minor) }}</td></tr>@endif
    @foreach ($taxes as $name => $amount)<tr><td colspan="{{ $span }}" class="r">{{ $name }} included</td><td class="r">{{ Money::format($amount) }}</td></tr>@endforeach
    <tr><td colspan="{{ $span }}" class="r">Total</td><td class="r">{{ Money::format($order->total_minor) }}</td></tr>
    </tfoot>
</table></div>
</main></body>
</html>
