{{-- A label printed here, for couriers that send none. 4 × 6 inches. --}}
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Label {{ $parcel->reference }}</title>
<style>
@page { size: 4in 6in; margin: 0; }
* { box-sizing: border-box; } body { margin: 0; font: 11pt/1.35 Arial, sans-serif; color: #000; background: #eee; }
.label { width: 4in; min-height: 5.9in; margin: 0 auto; padding: .15in; background: #fff; display: flex; flex-direction: column; gap: .09in; }
.label > * { border-bottom: 1px solid #000; padding-bottom: .08in; } .label > :last-child { border: 0; }
.top { display: flex; justify-content: space-between; align-items: center; } .top b { font-size: 15pt; } .cod { border: 2px solid #000; padding: 2px 8px; font-weight: bold; }
.code svg { width: 100%; height: .8in; display: block; } .code p, p { margin: 0; } .code p { text-align: center; font-size: 13pt; letter-spacing: 1px; }
.to { font-size: 12pt; } .pin { font-size: 20pt; font-weight: bold; } .small { font-size: 8.5pt; } .bar { text-align: center; padding: 12px; }
@media print { body { background: none; } .bar { display: none; } }
</style></head><body>
<p class="bar">Print this page (Ctrl + P) on 4 × 6 inch labels, or on paper, and stick it on the parcel.</p>
<main class="label">
<div class="top"><b>{{ $parcel->carrier ?: $parcel->account->label() }}</b><span class="cod">{{ $parcel->cod_minor > 0 ? 'COD: collect '.\App\Support\Money::format($parcel->cod_minor) : 'PREPAID' }}</span></div>
<div class="code">{!! \App\Support\Barcode::svg((string) $parcel->awb) !!}<p>{{ $parcel->awb }}</p></div>
<div class="to"><p class="small">Deliver to</p><p><b>{{ $order->shipping_name }}</b></p><p>{{ $order->shipping_address }}</p><p>{{ $order->shipping_city }}, {{ $order->shipping_state }}</p><p class="pin">{{ $parcel->pincode }}</p><p>Phone: {{ $order->shipping_phone }}</p></div>
<div class="small"><p>Order {{ $parcel->reference }} of {{ $order->created_at->local()->format('j M Y') }}, value {{ \App\Support\Money::format($parcel->value_minor) }}</p>
@foreach ($order->items->take(6) as $i)<p>{{ $i->quantity }} × {{ \Illuminate\Support\Str::limit($i->product_name, 60) }}</p>@endforeach @if ($order->items->count() > 6)<p>and {{ $order->items->count() - 6 }} more</p>@endif<p>{{ number_format($parcel->grams) }} g, {{ $parcel->length_cm }} × {{ $parcel->width_cm }} × {{ $parcel->height_cm }} cm</p></div>
<div class="small"><p>If not delivered, return to</p><p><b>{{ $site->store_name }}</b>, {{ $from['name'] ?? '' }}</p><p>{{ $from['address'] ?? '' }}, {{ $from['city'] ?? '' }}, {{ $from['state'] ?? '' }} {{ $from['pincode'] ?? '' }}</p><p>Phone: {{ $from['phone'] ?? '' }}@if ($gstin), GSTIN {{ $gstin }}@endif</p></div>
</main></body></html>
