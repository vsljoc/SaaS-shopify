{{--
    Platform console → Website: the platform's own sales and landing pages (App\Services\OwnSite), and the one place
    where their drafts go live. Needs $site (Tenant or null), $pages (editor page summaries + address),
    $designWaits (the design has a draft), $publishedAt and $home (its home page is the one visitors see).
--}}
@extends('layouts.admin', ['console' => true, 'nav' => 'website'])
@section('title', 'Website')

@php
    $waiting = array_values(array_filter($pages, static fn (array $p): bool => $p['status'] !== 'live'));
    $label = ['draft' => ['warn', 'Draft, never live'], 'changed' => ['warn', 'Live, with a newer draft'], 'live' => ['ok', 'Live']];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Website</h1>
            <p>Sales, offer and landing pages of {{ config('platform.name') }} itself, made in the page builder. You or a connected AI app save drafts. Nothing is shown to visitors until you put it live here or in the editor.</p>
        </div>
        @if ($site?->status === 'active')
            <div class="form-actions" style="margin:0"><a class="btn btn--secondary" href="{{ route('sites.editor', ['tenantId' => $site->id]) }}">Open in editor</a></div>
        @endif
    </div>

    @if ($errors->any())<div class="alert alert--bad" role="alert" style="margin-bottom:24px">{{ $errors->first() }}</div>@endif

    @if ($site === null || $site->status === 'provisioning_failed')
        <div class="panel">
            <h2>{{ $site ? 'Setting it up did not work' : 'Not set up yet' }}</h2>
            <p>It starts from a business template with a home page. Visitors keep seeing the built-in home page, and see nothing of this website, until you publish it.</p>
            <form method="POST" action="{{ route('platform.website.store') }}">@csrf
                <div class="form-actions"><button class="btn" type="submit">{{ $site ? 'Try again' : 'Set up the website' }}</button></div>
            </form>
        </div>
    @elseif ($site->status !== 'active')
        <div class="alert alert--warn" role="status"><x-icon name="info" /><span>The website is being set up. This takes about a minute; open this page again then.</span></div>
    @else
        <div class="settings">
            <section class="settings__row" aria-labelledby="web-drafts">
                <div class="settings__label">
                    <h2 id="web-drafts">Waiting for you</h2>
                    <p>Look at each preview first. “Put live” publishes every draft below and the design in one go.</p>
                </div>
                <div class="settings__panel">
                    @if ($waiting === [] && ! $designWaits)
                        <p class="hint">Nothing is waiting. {{ $publishedAt ? 'Everything visitors see is up to date.' : 'Nothing has been published yet.' }}</p>
                    @else
                        <ul class="list-rows">
                            @foreach ($waiting as $p)
                                <li><strong>{{ $p['title'] }}</strong> <span class="badge badge--warn">{{ $label[$p['status']][1] ?? $p['status'] }}</span> <a class="link" href="{{ $p['preview_url'] }}" target="_blank" rel="noopener">Preview</a></li>
                            @endforeach
                            @if ($designWaits)<li><strong>Design</strong>: header, footer, menus, colours or search text <span class="badge badge--warn">Newer draft</span> <a class="link" href="{{ route('sites.preview', ['tenantId' => $site->id]) }}" target="_blank" rel="noopener">Preview</a></li>@endif
                        </ul>
                        <form method="POST" action="{{ route('platform.website.publish') }}" data-confirm="Visitors see all of this at once." data-confirm-title="Put these drafts live?">@csrf
                            <div class="form-actions"><button class="btn btn--action" type="submit">Put live</button></div>
                        </form>
                    @endif
                </div>
            </section>

            <section class="settings__row" aria-labelledby="web-pages">
                <div class="settings__label">
                    <h2 id="web-pages">Pages</h2>
                    <p>Each page answers at its own address on {{ request()->getHost() }}. Search engines find them in <a class="link" href="{{ url('/sitemap.xml') }}" target="_blank" rel="noopener">sitemap.xml</a>.</p>
                </div>
                <div class="settings__panel">
                    <ul class="list-rows">
                        @foreach ($pages as $p)
                            <li>
                                <strong>{{ $p['title'] }}</strong>
                                <span @class(['badge', 'badge--'.($label[$p['status']][0] ?? 'warn')])>{{ $label[$p['status']][1] ?? $p['status'] }}</span>
                                @if ($p['kind'] === 'home')
                                    <span class="hint">Home page: {{ $home ? 'shown to visitors' : 'not shown, the built-in one is' }}</span>
                                @elseif ($p['status'] !== 'draft')
                                    <a class="link" href="{{ $p['address'] }}" target="_blank" rel="noopener">{{ $p['address'] }}</a>
                                @else
                                    <span class="hint">{{ $p['address'] }} once it is live</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>

            <section class="settings__row" aria-labelledby="web-home">
                <div class="settings__label">
                    <h2 id="web-home">Home page</h2>
                    <p>{{ $home ? 'Visitors get the home page of this website.' : 'Visitors get the built-in home page.' }} If the other one ever fails to open, the built-in one is shown.</p>
                </div>
                <div class="settings__panel">
                    <form method="POST" action="{{ route('platform.website.home') }}">@csrf @method('PUT')
                        <input type="hidden" name="on" value="{{ $home ? 0 : 1 }}">
                        <div class="form-actions" style="margin:0"><button class="btn btn--secondary" type="submit">{{ $home ? 'Use the built-in home page' : 'Use this website’s home page' }}</button></div>
                    </form>
                </div>
            </section>

            <section class="settings__row" aria-labelledby="web-ai">
                <div class="settings__label">
                    <h2 id="web-ai">Let an AI app design</h2>
                </div>
                <div class="settings__panel">
                    <p>On <a class="link" href="{{ \Illuminate\Support\Facades\Route::has('mcp.index') ? route('mcp.index') : '#' }}">Connect AI</a>, tick “{{ \App\Services\Mcp\McpKeys::SCOPES[\App\Services\Mcp\McpKeys::PLATFORM][0] }}” for your key or app. It can then write these pages and gallery templates, with titles and descriptions for search engines, but only as drafts: it cannot put anything live here.</p>
                </div>
            </section>
        </div>
    @endif
@endsection
