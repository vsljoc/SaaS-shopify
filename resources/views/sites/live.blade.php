{{-- Where a site is found and when its changes go out. --}}
@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'live'])
@section('title', 'Address and publishing')
@section('content')
<div class="page-head"><div><h1>Address and publishing</h1><p>{{ $site->store_name }} is at <a class="link" href="{{ $site->publicUrl('/') }}" target="_blank" rel="noopener">{{ $site->main_domain ?: $site->platform_host }}</a>.</p></div></div>
@if ($errors->any())<div class="alert alert--bad" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif
<x-pages :of="['address' => 'Your own address', 'later' => 'Publish later', 'moved' => 'Moved pages']" />
<div class="settings">
<section data-page="address" class="settings__row" aria-labelledby="l-own"><div class="settings__label"><h2 id="l-own">Your own address</h2><p>Such as www.your-shop.com. You buy it at a domain seller, and connect it once.</p></div><div class="settings__panel">
@tool('domains')<p>Connect your domain under <a class="link" href="{{ route('domains.index') }}">Domains</a>, with every step shown. After that you can use it here and for your booking pages without proving it again.</p>@endtool
@foreach ($domains as $d)
@php($main = $site->main_domain === $d->domain)
<div class="dom"><div class="cal-head"><h3>{{ $d->domain }}</h3><span class="badge {{ $d->secure_at ? 'badge--ok' : 'badge--warn' }}">{{ $main ? 'Main address' : ($d->secure_at ? 'Works' : ($d->problem ? 'Needs a look' : ($d->points_at ? 'Certificate is being made' : ($d->verified_at ? 'Does not lead here yet' : 'Not proved yet')))) }}</span></div>
@if (! $d->secure_at && $d->problem)<p class="hint">{{ \App\Services\SiteDomains::PROBLEMS[$d->problem] ?? '' }}</p>@endif
@unless ($d->secure_at)<p class="hint">Where you bought it, open the DNS settings and add:</p>
<div class="table-wrap"><table class="table table--stack"><thead><tr><th scope="col">Type</th><th scope="col">Name</th><th scope="col">Value</th></tr></thead><tbody>
@unless ($d->verified_at)<tr><td data-label="Type">TXT</td><td data-label="Name"><code>{{ \App\Services\SiteDomains::proof($d->domain) }}</code></td><td data-label="Value"><code>{{ $d->token }}</code></td></tr>@endunless
@unless ($d->points_at) @forelse ($servers as $ip)<tr><td data-label="Type">{{ str_contains($ip, ':') ? 'AAAA' : 'A' }}</td><td data-label="Name"><code>{{ $d->domain }}</code></td><td data-label="Value"><code>{{ $ip }}</code></td></tr>@empty<tr><td data-label="Type">CNAME</td><td data-label="Name"><code>{{ $d->domain }}</code></td><td data-label="Value"><code>{{ $site->platform_host }}</code></td></tr>@endforelse @endunless
</tbody></table></div>@endunless
<div class="form-actions">
<form method="POST" action="{{ route('sites.live.domains.check', [$site->id, $d->id]) }}">@csrf<button class="btn btn--secondary btn--sm">Check now</button></form>
@if ($d->secure_at && ! $main)<form method="POST" action="{{ route('sites.live.domains.main', $site->id) }}">@csrf @method('PUT')<input type="hidden" name="domain_id" value="{{ $d->id }}"><button class="btn btn--sm">Use as main address</button></form>@endif
@if ($main)<form method="POST" action="{{ route('sites.live.domains.main', $site->id) }}">@csrf @method('PUT')<button class="btn btn--secondary btn--sm">Go back to {{ $site->platform_host }}</button></form>@endif
<form method="POST" action="{{ route('sites.live.domains.destroy', [$site->id, $d->id]) }}" data-confirm="Your site stops answering at {{ $d->domain }}. It stays at {{ $site->platform_host }}." data-confirm-danger data-confirm-title="Remove this address?" data-confirm-ok-label="Remove">@csrf @method('DELETE')<button class="btn btn--ghost btn--sm">Remove</button></form></div></div>
@endforeach
<form method="POST" action="{{ route('sites.live.domains.store', $site->id) }}">@csrf<div class="field"><label class="label" for="domain">Address to add</label><input class="input" id="domain" name="domain" maxlength="260" required placeholder="www.your-shop.com" value="{{ old('domain') }}" autocapitalize="none" spellcheck="false"><p class="hint">Want it with and without www? Add both, and make one the main address.</p></div><div class="form-actions"><button class="btn btn--secondary">Add address</button></div></form></div></section>

<section data-page="later" class="settings__row" aria-labelledby="l-later"><div class="settings__label"><h2 id="l-later">Publish later</h2><p>Everything you saved in the editor by then goes out at once: pages, menus and colours.</p></div><div class="settings__panel">
@if ($site->publish_at)<p><strong>Planned for {{ $site->publish_at->clone()->local()->format('j M Y, H:i') }}.</strong></p><form method="POST" action="{{ route('sites.live.unplan', $site->id) }}">@csrf @method('DELETE')<button class="btn btn--secondary btn--sm">Don’t publish by itself</button></form>@endif
<form method="POST" action="{{ route('sites.live.plan', $site->id) }}">@csrf<div class="field"><label class="label" for="publish_at">{{ $site->publish_at ? 'Another time' : 'Day and time' }}</label><input class="input input--short" id="publish_at" name="publish_at" type="datetime-local" required value="{{ old('publish_at') }}"><p class="hint">Time zone: {{ \App\Support\Clock::of($site) }}.</p></div><div class="form-actions"><button class="btn btn--secondary">Plan it</button></div></form></div></section>

<section data-page="moved" class="settings__row" aria-labelledby="l-moved"><div class="settings__label"><h2 id="l-moved">Moved pages</h2><p>Lead visitors from an old address to a new one. When you change the address of a page, this is done for you.</p></div><div class="settings__panel">
@if ($redirects->isNotEmpty())<ul class="cal-list">@foreach ($redirects as $r)<li class="cal-row"><div class="cal-row__what"><strong>{{ $r->from_path }}</strong><span class="hint">to {{ $r->to_url }}, used {{ number_format($r->used) }} {{ $r->used === 1 ? 'time' : 'times' }}</span></div><form method="POST" action="{{ route('sites.live.redirects.destroy', [$site->id, $r->id]) }}">@csrf @method('DELETE')<button class="btn btn--ghost btn--sm">Remove<span class="sr-only"> {{ $r->from_path }}</span></button></form></li>@endforeach</ul>{{ $redirects->links() }}@endif
<form method="POST" action="{{ route('sites.live.redirects.store', $site->id) }}">@csrf<div class="field"><label class="label" for="from">Old address</label><input class="input" id="from" name="from" maxlength="300" required placeholder="/old-page" value="{{ old('from') }}"><p class="hint">Works only where your site has no page any more.</p></div><div class="field"><label class="label" for="to">Leads to</label><input class="input" id="to" name="to" maxlength="500" required placeholder="/new-page" value="{{ old('to') }}"></div><div class="form-actions"><button class="btn btn--secondary">Add</button></div></form></div></section>
</div>
@endsection
