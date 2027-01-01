@extends('layouts.admin', ['nav' => 'sites'])

@section('title', 'Your sites')

@php
    $user = auth()->user();
    $openOrders = collect($overview)->filter()->sum(fn ($o) => $o['open_orders'] ?? 0);
    $templates = app(\App\Site\TemplateRegistry::class);
    $tools = app(\App\Services\ToolSwitches::class); // What the platform owner switched off is left out.
    $kindLabel = fn ($s) => $s->site_type === 'ecommerce' ? 'Online store' : (\App\Services\HotelBookingService::isHotelSite($s) ? 'Hotel website' : 'Business website');
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Your sites</h1>
            <p>
                @if ($sites->isEmpty())
                    Nothing here yet. Start with a store or a website.
                @else
                    {{ $sites->count() }} {{ \Illuminate\Support\Str::plural('site', $sites->count()) }} you can manage.
                    @if ($openOrders > 0 && $tools->on('orders')) {{ $openOrders }} {{ \Illuminate\Support\Str::plural('order', $openOrders) }} waiting to be shipped. @endif
                @endif
            </p>
        </div>
        @can('provision-tenant')
            <div class="page-head__actions">
                @tool('new.website') <a class="btn btn--secondary" href="{{ route('makewebsite') }}">New website</a> @endtool
                @tool('new.store') <a class="btn" href="{{ route('makecommerce') }}">New store</a> @endtool
            </div>
        @endcan
    </div>

    <div class="grid-rail">
        <div class="site-list">
            @forelse ($sites as $site)
                @php
                    $o = $overview[$site->id] ?? null;
                    $tpl = $o && $o['template'] ? $templates->get($o['template'], $site->site_type) : null;
                    $isStore = $site->site_type === 'ecommerce';
                @endphp
                <article class="site-row">
                    <div class="site-row__shot" aria-hidden="true">
                        @if ($tpl)
                            <img src="{{ asset($tpl['thumbnail']) }}" alt="" width="400" height="250" loading="lazy">
                        @else
                            <div style="display:grid;place-items:center;height:100%;font:700 40px/1 var(--font-display);color:var(--navy-2)">{{ mb_strtoupper(mb_substr($site->store_name, 0, 1)) }}</div>
                        @endif
                    </div>
                    <div style="min-width:0">
                        <h2>{{ $site->store_name }}</h2>
                        <div class="meta">
                            @switch($site->status)
                                @case('active')
                                    @if ($o && $o['published'])
                                        <span class="badge badge--ok">Live</span>
                                    @else
                                        <span class="badge badge--warn">Not published</span>
                                    @endif
                                    @break
                                @case('provisioning')
                                    <span class="badge badge--info">Setting up</span>
                                    @break
                                @case('provisioning_failed')
                                    <span class="badge badge--bad">Setup failed</span>
                                    @break
                                @case('suspended')
                                    <span class="badge badge--bad">Offline</span>
                                    @break
                                @case('closed')
                                    <span class="badge badge--warn">Deleted</span>
                                    @break
                                @default
                                    <span class="badge">Unavailable</span>
                            @endswitch
                            <span>{{ $kindLabel($site) }}@if ($tpl) · {{ $tpl['name'] }}@endif</span>
                            @if ($site->status === 'active' && $o && $o['published'])
                                <a href="{{ $site->publicUrl() }}" target="_blank" rel="noopener">{{ $site->platform_host }}</a>
                            @else
                                <span>{{ $site->platform_host }}</span>
                            @endif
                        </div>
                        @if ($site->status === 'active' && $o)
                            <div class="meta num">
                                @if ($isStore)
                                    <span>{{ $o['products'] }} {{ \Illuminate\Support\Str::plural('product', $o['products']) }}</span>
                                    @tool('orders') <span>{{ $o['open_orders'] }} {{ \Illuminate\Support\Str::plural('order', $o['open_orders']) }} to ship</span> @endtool
                                @else
                                    <span>{{ $o['projects'] }} {{ \Illuminate\Support\Str::plural('project', $o['projects']) }}@if ($o['draft_projects'] > 0), {{ $o['draft_projects'] }} in draft @endif</span>
                                @endif
                                @if ($o['published_at'])<span>Published {{ \Illuminate\Support\Carbon::parse($o['published_at'])->diffForHumans() }}</span>@endif
                            </div>
                        @elseif ($site->status === 'provisioning')
                            <div class="meta"><span>Started {{ $site->created_at?->diffForHumans() }}. Usually ready within a minute.</span></div>
                        @elseif ($site->status === 'suspended')
                            <div class="meta"><span>{{ config('platform.name') }} took it offline: {{ $site->suspended_reason }}</span></div>
                        @elseif ($site->status === 'closed' && $site->closed_at)
                            <div class="meta"><span>Everything in it is gone for good on {{ $site->closed_at->copy()->addDays(\App\Services\SiteLifecycle::KEEP_DAYS)->local()->format('j F Y') }}.</span></div>
                        @elseif ($site->status === 'provisioning_failed')
                            <div class="meta"><span>We could not finish setting up this site.</span></div>
                        @endif
                    </div>
                    <div class="site-row__actions">
                        @if ($site->status === 'active')
                            @if ($o && ! $o['published'] && $tools->on('design'))
                                <a class="btn btn--sm" href="{{ route('sites.design', $site->id) }}">Finish design</a>
                            @elseif ($isStore && $tools->on('orders'))
                                <a class="btn btn--sm" href="{{ route('admin.orders.index', $site->id) }}">Orders</a>
                            @endif
                            @if ($isStore)
                                @tool('products') <a class="btn btn--secondary btn--sm" href="{{ route('sites.products', $site->id) }}">Products</a> @endtool
                            @elseif (\App\Services\HotelBookingService::isHotelSite($site))
                                @tool('hotels') <a class="btn btn--secondary btn--sm" href="{{ route('sites.hotels.index', $site->id) }}">Hotels &amp; bookings</a> @endtool
                            @else
                                @tool('projects') <a class="btn btn--secondary btn--sm" href="{{ route('sites.projects', $site->id) }}">Projects</a> @endtool
                            @endif
                            @if ($o && $o['published'] && $tools->on('design'))
                                <a class="btn btn--secondary btn--sm" href="{{ route('sites.design', $site->id) }}">Design</a>
                            @elseif ($tools->on('team'))
                                <a class="btn btn--secondary btn--sm" href="{{ route('sites.team', $site->id) }}">Team</a>
                            @endif
                        @elseif ($site->status === 'closed')
                            @if ((int) $site->owner_id === (int) auth()->id())<form method="POST" action="{{ route('sites.ownership.restore', $site->id) }}">@csrf<button class="btn btn--sm">Bring it back</button></form>@endif
                        @elseif ($site->status !== 'suspended')
                            <a class="btn btn--secondary btn--sm" href="{{ route('sites.provisioning', $site->id) }}">{{ $site->status === 'provisioning' ? 'See progress' : 'Details' }}</a>
                        @endif
                    </div>
                </article>
            @empty
                <div class="empty">
                    @cannot('provision-tenant')
                        <h2>No site of your own</h2>
                        <p>A site you are invited to appears here.</p>
                    @else
                        <h2>Your first site starts here</h2>
                        <p>Pick an online store to sell products, or a business website for services and projects. You choose a template next and change everything before you publish.</p>
                        <div class="form-actions" style="margin-top:6px">@tool('new.store') <a class="btn" href="{{ route('makecommerce') }}">Start a store</a> @endtool @tool('new.website') <a class="btn btn--secondary" href="{{ route('makewebsite') }}">Start a website</a> @endtool</div>
                    @endcannot
                </div>
            @endforelse
        </div>

        <aside class="rail stack" aria-label="Start something new and account">
            @if ($sites->isNotEmpty() && $tools->on('new'))
            @can('provision-tenant')
                <div>
                    <h2>Start something new</h2>
                    <div class="panel"><div class="panel__body" style="display:grid;gap:12px">
                        @tool('new.store')
                        <a class="choice" href="{{ route('makecommerce') }}"><span class="choice__title">Online store</span><span class="choice__text">Products, cart, checkout and orders.</span></a>
                        @endtool
                        @tool('new.website')
                        <a class="choice" href="{{ route('makewebsite') }}"><span class="choice__title">Business website</span><span class="choice__text">Services or portfolio, projects and contact.</span></a>
                        @endtool
                    </div></div>
                </div>
            @endcan
            @endif
            <div>
                <h2>Account</h2>
                <div class="panel"><div class="panel__body">
                    <dl class="dl">
                        <dt>Signed in as</dt><dd>{{ $user->email }}</dd>
                        <dt>Email</dt><dd>@if ($user->hasVerifiedEmail())<span class="badge badge--ok">Confirmed</span>@else<span class="badge badge--warn">Not confirmed</span>@endif</dd>
                        <dt>Role</dt><dd>{{ match ($user->role) { 'super_admin' => 'Platform admin', 'customer_owner', 'admin' => 'Site owner', default => 'Team member' } }}</dd>
                    </dl>
                </div></div>
            </div>
        </aside>
    </div>
@endsection
