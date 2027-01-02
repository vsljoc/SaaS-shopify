{{-- Store → Coupons (StoreCouponController). Needs $tenant and $coupons (with uses). --}}
@extends('layouts.admin', ['shellSite' => $tenant, 'nav' => 'coupons'])
@section('title', 'Coupons')
@use('App\Support\Money')
@section('content')
<div class="page-head"><div><h1>Coupons</h1><p>Codes your shoppers enter at the checkout.</p></div><a class="btn" href="#new-coupon">Add a code</a></div>
@if ($coupons->isEmpty())
    <div class="empty"><h2>No codes yet</h2><p>Give new customers a discount, or free delivery for a weekend. The checkout asks for a code only while you have one that is on.</p><a class="btn" href="#new-coupon">Add your first code</a></div>
@else
<table class="table table--stack" data-short="Find a code"><caption class="sr-only">Your codes</caption>
    <thead><tr><th scope="col">Code</th><th scope="col">Gives</th><th scope="col">Valid</th><th scope="col" class="r">Used</th><th scope="col">State</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
    <tbody>@foreach ($coupons as $c)
        <tr><td><a class="row-link" href="#coupon-{{ $c->id }}">{{ $c->code }}</a></td>
            <td data-label="Gives">{{ $c->gives() }}@if ($c->min_order_minor > 0)<span class="sub">from {{ Money::format($c->min_order_minor) }}</span>@endif</td>
            <td data-label="Valid">{{ $c->starts_on ? 'from '.\Illuminate\Support\Carbon::parse($c->starts_on)->format('j M Y') : '' }} {{ $c->ends_on ? 'until '.\Illuminate\Support\Carbon::parse($c->ends_on)->format('j M Y') : ($c->starts_on ? '' : 'Always') }}</td>
            <td class="r" data-label="Used">{{ $c->uses }}{{ $c->max_uses ? ' of '.$c->max_uses : '' }}</td>
            <td data-label="State"><span class="badge {{ $c->active ? 'badge--ok' : '' }}">{{ $c->active ? 'On' : 'Off' }}</span></td>
            <td class="r"><form method="POST" action="{{ route('admin.coupons.update', [$tenant->id, $c->id]) }}">@csrf @method('PUT')<input type="hidden" name="switch" value="{{ $c->active ? 0 : 1 }}"><button class="btn btn--secondary btn--sm">Switch {{ $c->active ? 'off' : 'on' }}<span class="sr-only"> {{ $c->code }}</span></button></form></td></tr>
    @endforeach</tbody></table>
@foreach ($coupons as $c)
<section class="sheet cal-sheet" id="coupon-{{ $c->id }}" data-job="{{ $c->code }}" data-job-note="Used by {{ $c->uses }} {{ $c->uses === 1 ? 'order' : 'orders' }}" data-job-edit @if ($errors->any() && old('_coupon') === (string) $c->id) data-job-open @endif>
    <h2 data-job-hide>{{ $c->code }}</h2>
    <form method="POST" action="{{ route('admin.coupons.update', [$tenant->id, $c->id]) }}" novalidate>@csrf @method('PUT')
        @include('admin.partials.coupon-form', ['c' => $c, 'mine' => old('_coupon') === (string) $c->id])<div class="form-actions"><button class="btn">Save the code</button></div></form>
    <form method="POST" action="{{ route('admin.coupons.destroy', [$tenant->id, $c->id]) }}" class="cal-delete" data-confirm-title="Delete {{ $c->code }}?" data-confirm="Shoppers can’t use it any more. Orders that used it keep their discount. This cannot be undone." data-confirm-danger data-confirm-ok="Delete the code">@csrf @method('DELETE')<button class="btn btn--danger">Delete the code</button></form>
</section>
@endforeach
@endif
<section class="sheet cal-sheet" id="new-coupon" data-job="Add a code" data-job-note="A discount or free delivery" data-then="Shoppers can enter it at once|You can switch it off at any time" @if ($errors->any() && old('_coupon') === 'new') data-job-open @endif>
    <h2 data-job-hide>Add a code</h2>
    <form method="POST" action="{{ route('admin.coupons.store', $tenant->id) }}" novalidate>@csrf
        @include('admin.partials.coupon-form', ['c' => new \App\Models\Tenant\Coupon, 'mine' => old('_coupon') === 'new'])<div class="form-actions"><button class="btn">Add the code</button></div></form>
</section>
@endsection
@push('scripts')
    @vite('resources/js/admin-ops.js')
@endpush
