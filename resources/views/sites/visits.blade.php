{{-- Who came to a site. Sums only: App\Services\SiteTraffic stores nothing about a single visitor. --}}
@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'visits'])
@section('title', 'Visitors · '.$site->store_name)
@use('Illuminate\Support\Str')
@php
    $views = array_sum(array_column($days, 'views'));
    $visitors = array_sum(array_column($days, 'visitors'));
    $change = static fn (int $now, int $was): string => $was === 0 ? 'Nothing before that' : ($now === $was ? 'Same as before' : ($now > $was ? '+' : '−').number_format(abs($now - $was) / $was * 100).'% against before');
    $top = \App\Support\ChartScale::top(max(1, ...array_column($days, 'visitors')), 1);
    $step = [7 => 1, 30 => 7, 90 => 21][$period];
@endphp
@section('content')
<div class="page-head"><div><h1>Visitors</h1><p>People who opened your site. We set no cookie for this and keep nothing about a single person.</p></div></div>
<nav class="tabs" aria-label="Period">@foreach ([7, 30, 90] as $n)<a href="{{ route('sites.visits', [$site->id, 'days' => $n]) }}" @if ($period === $n) aria-current="page" @endif>{{ $n }} days</a>@endforeach</nav>
@if ($views === 0)
<div class="empty"><h2>Nobody in the last {{ $period }} days</h2><p>Visits show here within a minute. Your own count too, unless your browser asks not to be tracked.</p></div>
@else
<section class="cal-stats" aria-label="Totals of the last {{ $period }} days">
<div class="sheet cal-stat"><span>Visitors</span><strong>{{ number_format($visitors) }}</strong><small>{{ $change($visitors, (int) $before->visitors) }}</small></div>
<div class="sheet cal-stat"><span>Pages opened</span><strong>{{ number_format($views) }}</strong><small>{{ $change($views, (int) $before->views) }}</small></div>
<div class="sheet cal-stat"><span>Pages for each visitor</span><strong>{{ number_format($views / max(1, $visitors), 1) }}</strong></div></section>
<section class="sheet cal-sheet" aria-labelledby="v-days"><h2 id="v-days">Visitors by day</h2>
<figure class="inv-chart"><div class="inv-chart__plot">@foreach (array_unique([$top, intdiv($top, 2), 0]) as $line)<span class="inv-chart__line" style="bottom:{{ $line / $top * 100 }}%"><i>{{ number_format($line) }}</i></span>@endforeach
<ul class="inv-chart__cols" aria-hidden="true">@foreach ($days as $i => $d)<li tabindex="-1" @class(['is-late' => $i >= count($days) / 2])>@if ($d['visitors'] > 0)<span class="inv-chart__col" style="height:{{ round($d['visitors'] / $top * 100, 2) }}%"></span>@endif<span class="inv-chart__tip"><strong>{{ $d['day']->format('j M Y') }}</strong>{{ number_format($d['visitors']) }} {{ Str::plural('visitor', $d['visitors']) }}<br>{{ number_format($d['views']) }} {{ Str::plural('page', $d['views']) }}</span>@if ($i % $step === 0)<span class="inv-chart__when">{{ $d['day']->format('j M') }}</span>@endif</li>@endforeach</ul></div></figure>
<details class="inv-more"><summary>Show these numbers as a table</summary><table class="table inv-small"><caption class="sr-only">Visitors by day</caption><thead><tr><th scope="col">Day</th><th scope="col" class="r">Visitors</th><th scope="col" class="r">Pages</th></tr></thead><tbody>@foreach (array_reverse($days) as $d)<tr><td>{{ $d['day']->format('j M Y') }}</td><td class="r">{{ number_format($d['visitors']) }}</td><td class="r">{{ number_format($d['views']) }}</td></tr>@endforeach</tbody></table></details></section>
@foreach ([['Most opened pages', $pages, 'views', 'Page'], ['Where they came from', $sources, 'visitors', 'From'], ['What they used', $devices, 'visitors', 'Device']] as $n => [$title, $rows, $by, $word])
@if ($rows !== [])
@php($most = max(1, ...array_map(static fn ($r) => (int) $r->{$by}, $rows)))
<section class="sheet cal-sheet" aria-labelledby="v-{{ $n }}"><h2 id="v-{{ $n }}">{{ $title }}</h2><table class="table" data-short="Find in this list"><thead><tr><th scope="col">{{ $word }}</th><th scope="col" class="r">{{ $by === 'views' ? 'Opened' : 'Visitors' }}</th></tr></thead><tbody>@foreach ($rows as $r)<tr><td>{{ $r->name !== '' ? $r->name : 'Typed the address, or not known' }}<span class="inv-bar" aria-hidden="true"><i style="width:{{ round($r->{$by} / $most * 100, 1) }}%"></i></span></td><td class="r">{{ number_format((int) $r->{$by}) }}</td></tr>@endforeach</tbody></table></section>
@endif @endforeach
@endif
@endsection
