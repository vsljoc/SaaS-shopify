{{-- Home: what needs this person in any tool (App\Services\Attention), a few numbers, and the way into each site. --}}
@extends('layouts.admin', ['nav' => 'home'])

@section('title', 'Home')

@php
    use App\Platform\Screens;

    $tools = app(\App\Services\ToolSwitches::class);
    $names = $sites->pluck('store_name', 'id');
    $first = explode(' ', trim((string) auth()->user()->name))[0];
    $show = 6;
    $kind = fn ($s) => $s->site_type === 'ecommerce' ? 'Online store' : 'Website';
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $needs === [] ? 'Nothing needs you now' : count($needs).' '.\Illuminate\Support\Str::plural('thing', count($needs)).' '.(count($needs) === 1 ? 'needs' : 'need').' you' }}</h1>
            <p>{{ $needs === [] ? 'All your tools are in order, '.$first.'.' : 'From all your tools, the most urgent first.' }}</p>
        </div>
        @if ($sites->isNotEmpty())<a class="btn btn--secondary" href="{{ route('start') }}">Make something new</a>@endif
    </div>

    <div class="stack">
        @include('common.partials.push', ['ask' => true])
        @if ($needs !== [])
            <section class="panel" aria-label="What needs you">
                <ul role="list" class="todo" data-more="{{ $show }}">
                    @foreach ($needs as $a)
                        <li class="is-{{ $a['level'] }}">
                            <x-icon name="alert" />
                            <span class="todo__text"><b>{{ $a['text'] }}</b><small>{{ Screens::label($a['screen']) }}@if ($a['detail']) · {{ $a['detail'] }}@endif</small></span>
                            <a class="btn btn--secondary btn--sm" href="{{ route($a['route'], $a['params']) }}">{{ $a['fix'] }}<span class="sr-only">: {{ $a['text'] }}</span></a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @php
            $figures = array_filter([
                $tools->on('orders') && $sites->contains('site_type', 'ecommerce') ? ['Orders to send', $toSend, null] : null,
                $tools->on('calendar') ? ['Bookings today', $today, route('calendar.bookings.index')] : null,
                $tools->on('inbox') ? ['Chats waiting', $chats, route('ai.inbox.index', ['filter' => 'waiting'])] : null,
                $spendable !== null ? ['In your wallet', \App\Support\Money::format($spendable), route('wallet.index')] : null,
            ]);
        @endphp
        @if ($sites->isEmpty())
            <section class="stack" aria-labelledby="home-make">
                <div class="make-head"><h2 id="home-make">What do you want to make?</h2><a class="btn btn--ghost btn--sm" href="{{ route('start') }}">Ready-made setups</a></div>
                @include('start.choices')
            </section>
        @endif
        @if ($figures !== [] && ($sites->isNotEmpty() || $today || $chats))
            <dl class="figs">
                @foreach ($figures as [$label, $value, $url])
                    <div><dt>{{ $label }}</dt><dd class="num">@if ($url)<a href="{{ $url }}">{{ $value }}</a>@else{{ $value }}@endif</dd></div>
                @endforeach
            </dl>
        @endif

        <section class="panel" aria-labelledby="home-sites">
            <div class="panel__head"><h2 id="home-sites">Your sites</h2>@if ($sites->isNotEmpty())<a class="btn btn--ghost btn--sm" href="{{ route('sites.index') }}">All sites</a>@endif</div>
            @if ($sites->isEmpty())
                <div class="empty">
                    @cannot('provision-tenant')
                        <h3>No site of your own</h3>
                        <p>A site you are invited to appears here.</p>
                    @else
                        <h3>No site yet</h3>
                        <p>You do not need one for a chatbot or a booking page. When you want one, it can show both.</p>
                    @endcannot
                </div>
            @else
                <ul role="list" class="todo todo--sites">
                    @foreach ($sites->take(12) as $site)
                        @php($f = $facts[$site->id] ?? null)
                        <li>
                            <span class="todo__text"><b>{{ $site->store_name }}</b><small>{{ $kind($site) }} · {{ $site->platform_host }}</small></span>
                            @if ($site->status === 'provisioning_failed') <span class="badge badge--bad">Setup failed</span>
                            @elseif (in_array($site->status, ['suspended', 'closed'], true)) <span class="badge badge--warn">{{ $site->status === 'closed' ? 'Deleted' : 'Offline' }}</span>
                            @elseif ($site->status !== 'active') <span class="badge badge--info">Setting up</span>
                            @elseif ($f) <span class="badge {{ $f['published'] ? 'badge--ok' : 'badge--warn' }}">{{ $f['published'] ? 'Live' : 'Not published' }}</span>
                            @endif
                            <a class="btn btn--secondary btn--sm" href="{{ $tools->siteHome($site) }}">Open<span class="sr-only"> {{ $site->store_name }}</span></a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($notes !== [])
            <section class="panel" aria-labelledby="home-notes">
                <div class="panel__head"><h2 id="home-notes">Good to know</h2></div>
                <ul role="list" class="todo">
                    @foreach ($notes as $a)
                        <li class="is-info"><x-icon name="info" /><span class="todo__text"><b>{{ $a['text'] }}</b><small>{{ Screens::label($a['screen']) }}</small></span><a class="btn btn--secondary btn--sm" href="{{ route($a['route'], $a['params']) }}">{{ $a['fix'] }}<span class="sr-only">: {{ $a['text'] }}</span></a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
@endsection
