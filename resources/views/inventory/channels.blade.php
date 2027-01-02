@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', 'Stores & marketplaces')
@section('content')
<div class="page-head"><div><h1>Inventory</h1><p>Everything that sells from your stock. A sale in one place lowers the number in all of them.</p></div>@if ($direct || $byFile)<a class="btn" href="#connect">Add a marketplace</a>@endif</div>
@include('inventory.partials.nav', ['tab' => 'channels'])

@if ($channels->isNotEmpty())
<section class="sheet cal-sheet">
    <h2>Connected</h2>
    <ul class="cal-list" data-short="Find a store or marketplace">
    @foreach ($channels as $channel)
        @php($on = $sync->allowed($channel->kind, auth()->user()))
        @php([$colour, $words] = $on && $sync->runs($channel) ? $channel->state() : ['', 'Not available right now'])
        <li class="cal-row">
            <div class="cal-row__what">
                @if ($on)<x-open class="cal-row__title" href="{{ route('inventory.channels.show', $channel->id) }}">{{ $channel->name }}</x-open>@else<strong>{{ $channel->name }}</strong>@endif
                <span class="hint">{{ $channel->kindLabel() }} · {{ number_format($channel->linked_count) }} of {{ number_format($channel->listings_count) }} {{ \Illuminate\Support\Str::plural('listing', $channel->listings_count) }} linked @if ($channel->error_count) · <span class="inv-minus">{{ number_format($channel->error_count) }} with a problem</span>@endif</span>
                @if ($on && $channel->last_error)<span class="error">{{ $channel->last_error }}</span>@endif
            </div>
            <span class="hint">@if ($channel->synced_at && ! $channel->isByFile())Checked {{ $channel->synced_at->diffForHumans() }}@endif</span>
            <span @class(['badge', 'badge--'.$colour => $colour])>{{ $words }}</span>
        </li>
    @endforeach
    </ul>
</section>
@endif

<section class="sheet cal-sheet">
    <h2>{{ $channels->isEmpty() ? 'Start with your own store' : 'Add another of your stores' }}</h2>
    @if ($stores->isEmpty())
        <p class="hint">{{ $channels->contains(fn ($c) => $c->isSite()) ? 'All your online stores are connected.' : 'You have no live online store here yet. You can still connect marketplaces below.' }}</p>
    @else
    <ul class="cal-list">
        @foreach ($stores as $store)
            <li class="cal-row"><div class="cal-row__what"><strong>{{ $store->store_name }}</strong><span class="hint">{{ $store->platform_host }}</span></div>
                <form method="POST" action="{{ route('inventory.channels.store.connect', ['workspace' => $workspace->id]) }}">@csrf<input type="hidden" name="site" value="{{ $store->id }}"><button class="btn btn--secondary">Connect<span class="sr-only"> {{ $store->store_name }}</span></button></form></li>
        @endforeach
    </ul>
    @endif
</section>

@if ($direct || $byFile)
<section class="sheet cal-sheet" id="connect">
    <h2>Add a marketplace</h2>
    <x-needs :items="$room" />
    @foreach ([['Connected directly', 'Stock is sent and orders are read by themselves, every few minutes.', $direct], ['By file', 'There is no open connection to these yet. You download a stock file from here, and upload their order file.', $byFile]] as [$title, $about, $list])
        @continue(! $list)
        <h3 class="inv-sub">{{ $title }}</h3>
        <p class="hint" style="margin:-6px 0 12px">{{ $about }}</p>
        <ul class="inv-markets">
            @foreach ($list as $kind => $market)
                <li><strong>{{ $market['label'] }}</strong>@if (isset($market['about']) && $list === $direct)<span class="hint">{{ $market['about'] }}</span>@endif @if (! $sync->allowed($kind))<span class="hint">Only you see it: it is off for your customers.</span>@endif<a class="btn btn--secondary btn--sm" href="{{ route('inventory.channels.create', ['kind' => $kind, 'workspace' => $workspace->id]) }}" data-job-link data-job-size="small">Connect<span class="sr-only"> {{ $market['label'] }}</span></a></li>
            @endforeach
        </ul>
    @endforeach
</section>
@endif
@endsection
