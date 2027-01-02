{{-- Carts shoppers left without ordering, and the one email about it. --}}
@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'carts'])
@section('title', 'Left carts · '.$site->store_name)
@section('content')
<div class="page-head"><div><h1>Left carts</h1><p>Shoppers who put something in their cart and did not order for an hour or more.</p></div></div>
@if ($errors->any())<div class="alert alert--bad" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif
<x-pages :of="['carts' => 'Left carts', 'reminders' => 'Reminders']" />
<div data-page="carts" class="left-carts">
@if ($carts->isEmpty())
<div class="empty"><h2>No left carts</h2><p>{{ $guests ? 'Shoppers without an account left '.$guests.' '.\Illuminate\Support\Str::plural('cart', $guests).'. We don’t know who they are.' : 'A cart somebody with an account leaves shows here.' }}</p></div>
@else
<div class="table-wrap"><table class="table table--stack"><thead><tr><th scope="col">Shopper</th><th scope="col">In the cart</th><th scope="col">Worth</th><th scope="col">Left</th><th scope="col">Reminder</th></tr></thead>
<tbody>@foreach ($carts as $cart)
<tr><td data-label="Shopper">@if ($cart->customer)<x-open href="{{ route('sites.customers.show', [$site->id, $cart->customer_id]) }}">{{ $cart->customer->name }}</x-open><span class="sub">{{ $cart->customer->email }}</span>@endif</td>
<td data-label="In the cart">{{ $cart->items->map(fn ($i) => $i->quantity.' × '.($i->product?->name ?? 'a deleted product'))->take(3)->implode(', ') }}@if ($cart->items->count() > 3), and {{ $cart->items->count() - 3 }} more @endif</td>
<td data-label="Worth">{{ \App\Support\Money::format($cart->worth_minor) }}</td><td data-label="Left">{{ \Illuminate\Support\Carbon::parse($cart->touched)->diffForHumans() }}</td>
<td data-label="Reminder">@if ($cart->reminded_at)Sent {{ \Illuminate\Support\Carbon::parse($cart->reminded_at)->local()->format('j M') }}@elseif ($cart->customer?->marketing_opt_in)<form method="POST" action="{{ route('sites.carts.remind', [$site->id, $cart->id]) }}" data-confirm="{{ $cart->customer->name }} gets one email with what is in the cart." data-confirm-title="Send a reminder?" data-confirm-ok-label="Send">@csrf<button class="btn btn--secondary btn--sm">Remind</button></form>@else<span class="hint">Wants no emails</span>@endif</td></tr>
@endforeach</tbody></table></div>
{{ $carts->links() }}
@if ($guests)<p class="hint">Shoppers without an account left {{ $guests }} more.</p>@endif
@endif
</div>
<section data-page="reminders" class="sheet cal-sheet" aria-labelledby="remind-title">
<div class="cal-head"><h2 id="remind-title">Remind by itself</h2><span class="badge {{ $settings['on'] ? 'badge--ok' : '' }}">{{ $settings['on'] ? 'On' : 'Off' }}</span></div>
<p class="hint">One email for each cart, only to shoppers who said yes to emails from your store.</p>
<form method="POST" action="{{ route('sites.carts.reminders', $site->id) }}">@csrf @method('PUT')
<label class="check"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1" @checked(old('on', $settings['on']))><span>Send reminders</span></label>
<div class="field"><label class="label" for="hours">After how many hours</label><input class="input input--short" id="hours" name="hours" type="number" min="1" max="72" required value="{{ old('hours', $settings['hours']) }}"></div>
<div class="field"><label class="label" for="coupon">Discount code to offer, if any</label><input class="input input--short" id="coupon" name="coupon" maxlength="40" value="{{ old('coupon', $settings['coupon']) }}"></div>
<div class="form-actions"><button class="btn">Save</button></div></form></section>
@endsection
