@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', 'Booking insights')
@section('content')
<div class="page-head"><div><h1>Calendar &amp; bookings</h1><p>{{ $manage ? 'How your booking pages are doing.' : 'How your own meetings are doing.' }} Bookings count by the day they were made.</p></div></div>
@include('calendar.partials.nav', ['tab' => 'insights'])

@php($t = $report['totals'])
<form method="GET" class="cal-filters" aria-label="Choose what to show">
    <input type="hidden" name="workspace" value="{{ $workspace->id }}">
    <div class="field"><label class="label" for="in-period">Period</label>
        <select class="select" id="in-period" name="period" data-autosubmit>@foreach (\App\Services\Calendar\Insights::PERIODS as $k => $label)<option value="{{ $k }}" @selected($period === (string) $k)>{{ $label }}</option>@endforeach</select></div>
    <div class="field"><label class="label" for="in-group">Group by</label>
        <select class="select" id="in-group" name="group" data-autosubmit>@foreach ($groups as $k => $label)<option value="{{ $k }}" @selected($group === $k)>{{ $label }}</option>@endforeach</select></div>
    <noscript><button class="btn btn--secondary">Show</button></noscript>
</form>

<section class="cal-stats" aria-label="Totals">
    <div class="sheet cal-stat"><span>Booked</span><strong>{{ number_format($t['booked']) }}</strong></div>
    <div class="sheet cal-stat"><span>Upcoming or waiting</span><strong>{{ number_format($t['upcoming']) }}</strong></div>
    @if ($t['unmarked'])<div class="sheet cal-stat"><span>Over, not marked</span><strong>{{ number_format($t['unmarked']) }}</strong><small>Say how they went in Past</small></div>@endif
    <div class="sheet cal-stat"><span>Took place</span><strong>{{ number_format($t['completed']) }}</strong></div>
    <div class="sheet cal-stat"><span>Cancelled</span><strong>{{ number_format($t['cancelled']) }}</strong></div>
    <div class="sheet cal-stat"><span>No-shows</span><strong>{{ number_format($t['no_show']) }}</strong>@if ($t['no_show_rate'] !== null)<small>{{ $t['no_show_rate'] }}% of finished meetings</small>@endif</div>
    @foreach ($t['revenue'] as $m)
    <div class="sheet cal-stat"><span>Paid · {{ $m['currency'] }}</span><strong>{{ \App\Services\Calendar\Payments\Money::format($m['net'], $m['currency']) }}</strong><small>{{ $m['payments'] }} {{ \Illuminate\Support\Str::plural('payment', $m['payments']) }}@if ($m['refunded']) · {{ \App\Services\Calendar\Payments\Money::format($m['refunded'], $m['currency']) }} refunded @endif</small></div>
    @endforeach
    @if ($report['views_shown'])
    <div class="sheet cal-stat"><span>Page visitors</span><strong>{{ number_format($t['views']) }}</strong>@if ($t['rate'] !== null)<small>{{ $t['rate'] }}% booked</small>@endif</div>
    @endif
</section>

<section class="sheet cal-sheet">
    <h2>By {{ strtolower($groups[$group]) }}</h2>
    @if (! $report['rows'])
        <p class="hint">No bookings or visits in this period yet.</p>
    @else
    <div class="ai-table-wrap"><table class="ai-table cal-num">
        <thead><tr><th scope="col">{{ $groups[$group] }}</th><th scope="col">Booked</th><th scope="col">Upcoming</th>@if ($t['unmarked'])<th scope="col">Not marked</th>@endif<th scope="col">Took place</th><th scope="col">Cancelled</th><th scope="col">No-show</th>@if ($report['row_views'])<th scope="col">Visitors</th><th scope="col">Booking rate</th>@endif</tr></thead>
        <tbody>
        @foreach ($report['rows'] as $row)
            <tr><th scope="row">{{ $row['label'] }}</th><td>{{ $row['booked'] }}</td><td>{{ $row['upcoming'] }}</td>@if ($t['unmarked'])<td>{{ $row['unmarked'] }}</td>@endif<td>{{ $row['completed'] }}</td><td>{{ $row['cancelled'] }}</td><td>{{ $row['no_show'] }}</td>
            @if ($report['row_views'])<td>{{ $row['views'] ?? '—' }}</td><td>{{ $row['rate'] !== null ? $row['rate'].'%' : '—' }}</td>@endif</tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
    @if ($report['views_shown'])
        <p class="hint">A visitor counts once a day per page, without cookies. Known bots are not counted. Bookings made through the API or a direct meeting link have no page visit.</p>
    @elseif (! $manage)
        <p class="hint">Only meetings you host are counted here.</p>
    @endif
</section>
@endsection
