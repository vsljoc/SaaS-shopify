{{-- Platform console → Parcels: the numbers. --}}
@extends('layouts.admin', ['console' => true, 'nav' => 'platform-parcels'])
@section('title', 'Parcels')
@use('App\Support\Money')
@section('content')
<div class="page-head"><div><h1>Parcels</h1><p>What your customers send, and what you earn from it.</p></div></div>
@include('platform.parcels.nav', ['tab' => 'overview'])
<form method="GET" class="inv-filters" data-filters><div class="field field--short"><label class="label" for="days">Period</label><select class="select" id="days" name="days">@foreach (\App\Http\Controllers\PlatformParcelsController::DAYS as $n => $label)<option value="{{ $n }}" @selected($days === $n)>Last {{ $label }}</option>@endforeach</select></div><noscript><button class="btn btn--secondary">Show</button></noscript></form>
@php($share = fn (int $n): string => $numbers['all'] > 0 ? round($n / $numbers['all'] * 100).'% of all' : 'None yet')
<section class="cal-stats" aria-label="Totals">
<div class="sheet cal-stat"><span>Earned</span><strong>{{ Money::format($kept) }}</strong><small>fees, and BharatShip prices less their cost</small></div>
<div class="sheet cal-stat"><span>Parcels</span><strong>{{ number_format($numbers['all']) }}</strong><small>from {{ $stores }} {{ $stores === 1 ? 'store' : 'stores' }}</small></div>
<div class="sheet cal-stat"><span>Delivered</span><strong>{{ number_format($numbers['delivered']) }}</strong><small>{{ $share($numbers['delivered']) }}</small></div>
<div class="sheet cal-stat"><span>Came back</span><strong>{{ number_format($numbers['back']) }}</strong><small>{{ $share($numbers['back']) }}</small></div>
</section>
@if ($numbers['checking'] > 0)<div class="alert alert--warn" style="margin-bottom:20px" role="note"><x-icon name="alert" /><span>{{ $numbers['checking'] }} {{ $numbers['checking'] === 1 ? 'booking has' : 'bookings have' }} no clear answer from the courier. <a class="link" href="{{ route('platform.parcels.all', ['show' => 'attention']) }}">See them</a></span></div>@endif
@php($own = app(\App\Services\Shipping\OwnCourier::class))@if ($own->login() && ! $own->ready())<div class="alert alert--bad" style="margin-bottom:20px" role="note"><x-icon name="alert" /><span>{{ $own->trouble() }} <a class="link" href="{{ route('platform.parcels.bharatship') }}">Enter them again</a></span></div>@endif
@if ($broken > 0)<div class="alert alert--warn" style="margin-bottom:20px" role="note"><x-icon name="alert" /><span>{{ $broken }} of {{ $accounts }} courier accounts stopped: the courier refuses the keys. Only their owners can enter new ones, and they are told.</span></div>@endif
@if ($numbers['all'] > 0)
@php($top = \App\Support\ChartScale::top(max(array_column($perDay, 'n')), 1))
@php($step = [7 => 1, 30 => 7, 90 => 14][$days])
<section class="sheet cal-sheet"><h2>Parcels by day</h2><figure class="inv-chart"><div class="inv-chart__plot">@foreach (array_unique([$top, intdiv($top, 2), 0]) as $line)<span class="inv-chart__line" style="bottom:{{ $line / $top * 100 }}%"><i>{{ number_format($line) }}</i></span>@endforeach
<ul class="inv-chart__cols" aria-hidden="true">@foreach (array_values($perDay) as $i => $d)<li>@if ($d['n'] > 0)<span class="inv-chart__col" style="height:{{ round($d['n'] / $top * 100, 2) }}%"></span>@endif<span class="inv-chart__tip"><strong>{{ $d['label'] }}</strong>{{ number_format($d['n']) }}</span>@if ($i % $step === 0)<span class="inv-chart__when">{{ $d['label'] }}</span>@endif</li>@endforeach</ul></div><figcaption class="sr-only">{{ number_format($numbers['all']) }} parcels in {{ $days }} days, at most {{ number_format(max(array_column($perDay, 'n'))) }} on one day.</figcaption></figure></section>
<section class="sheet cal-sheet"><h2>By courier</h2><div class="table-wrap"><table class="table table--stack" data-short="Find a courier"><thead><tr><th scope="col">Courier</th><th scope="col" class="r">Parcels</th><th scope="col" class="r">Delivered</th><th scope="col" class="r">Came back</th><th scope="col" class="r">Not booked</th><th scope="col" class="r">Earned</th></tr></thead><tbody>
@foreach ($couriers as $c)<tr><td data-label="Courier"><x-open class="nowrap" href="{{ route('platform.parcels.all', ['courier' => $c->courier]) }}">{{ \App\Platform\CourierCatalog::find($c->courier)['label'] ?? $c->courier }}</x-open></td><td data-label="Parcels" class="r">{{ number_format($c->n) }}</td><td data-label="Delivered" class="r">{{ number_format($c->delivered) }}</td><td data-label="Came back" class="r">{{ number_format($c->back) }}</td><td data-label="Not booked" class="r">{{ number_format($c->failed) }}</td><td data-label="Earned" class="r">{{ Money::format((int) $c->fees) }}</td></tr>@endforeach
</tbody></table></div></section>
@else<div class="empty"><h2>No parcels in this time</h2><p>{{ $accounts }} courier {{ $accounts === 1 ? 'account is' : 'accounts are' }} connected.</p></div>@endif
@endsection
