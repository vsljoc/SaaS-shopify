{{-- A domain is connected once, then opens any site, store or booking page. --}}
@extends('layouts.admin', ['nav' => 'domains'])
@section('title', 'Domains')
@section('content')
@php($of = request()->filled('workspace') ? ['workspace' => $workspace->id] : [])
<div class="page-head"><div><h1>Domains</h1><p>Connect your domain once. Then use it for any site, store or booking page.</p></div>@if ($domains->isNotEmpty())<a class="btn btn--secondary" href="#connect">Connect another domain</a>@endif</div>
<x-account-switch :accounts="$workspaces" :current="$workspace" />
@if ($errors->any())<div class="alert alert--bad" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif

@foreach ($domains as $d)
@php($works = $d->addresses->whereNotNull('secure_at')->count())
@php($ready = $d->verified_at && $d->addresses->isNotEmpty() && $works === $d->addresses->count())
<section class="sheet cal-sheet dns" id="domain-{{ $d->id }}" aria-labelledby="d-{{ $d->id }}">
    <div class="cal-head"><h2 id="d-{{ $d->id }}">{{ $d->domain }}</h2><span class="badge {{ $d->verified_at ? 'badge--ok' : 'badge--warn' }}">{{ $d->verified_at ? 'Yours' : 'Waiting for the records' }}</span></div>
    {{-- No <li>: resources/js/tool.js rings new list rows after a save, and only the new address should be. --}}
    <div class="dns__steps" role="list">
        <div class="dns__step" role="listitem"><h3>{{ $ready ? 'DNS records' : 'Add these records where you bought '.$d->domain }}</h3>
            <details @if (! $ready) open @endif>
            <summary class="link">{{ $ready ? 'Show the records again' : 'What to enter' }}</summary>
            <p>Sign in there and open the DNS settings of {{ $d->domain }}. Add one record for each line.</p>
            <div class="table-wrap"><table class="table table--stack"><thead><tr><th scope="col">Type</th><th scope="col">Name or host</th><th scope="col">Value or points to</th><th scope="col">What for</th></tr></thead><tbody>
            @foreach ($d->records as $i => $record)
                <tr><td data-label="Type"><b>{{ $record['type'] }}</b></td><td data-label="Name"><code>{{ $record['name'] }}</code></td>
                    <td data-label="Value"><span class="dns__copy"><input class="input" id="v-{{ $d->id }}-{{ $i }}" value="{{ $record['value'] }}" readonly aria-label="Value of the {{ $record['type'] }} record {{ $record['name'] }}" onclick="this.select()"><button type="button" class="btn btn--secondary btn--sm" data-copy="#v-{{ $d->id }}-{{ $i }}">Copy</button></span></td>
                    <td data-label="What for">{{ $record['why'] }}@if ($record['done']) <span class="badge badge--ok">Found</span>@endif</td></tr>
            @endforeach
            </tbody></table></div>
            @if (count($d->records) === 1)<div class="alert alert--warn" role="note">The address of our server is not set up yet, so the A record is missing here. Please write to us.</div>@endif
            <ul class="dns__tips">
                <li>Leave the other records as they are, above all MX: they bring your email.</li>
                <li>Is there already an A, AAAA or CNAME record for a name you want to use, often www or @? Change that one. An old record wins over *.</li>
                <li>If a field does not take @, leave it empty or type {{ $d->domain }}.</li>
            </ul>
            <details class="dns__where"><summary class="link">Where are the DNS settings?</summary>
                <p>The words can differ a little. If your domain uses the nameservers of another company, the records belong there.</p>
                <dl>
                    <div><dt>GoDaddy</dt><dd>My Products, then DNS next to the domain, then Add New Record.</dd></div>
                    <div><dt>Hostinger</dt><dd>Domains, choose the domain, then DNS / Nameservers.</dd></div>
                    <div><dt>Namecheap</dt><dd>Domain List, Manage, then Advanced DNS.</dd></div>
                    <div><dt>BigRock</dt><dd>Your domain, then DNS Management, then Manage DNS.</dd></div>
                    <div><dt>Cloudflare</dt><dd>Choose the domain, then DNS, then Records. Set the A records to “DNS only”, the grey cloud.</dd></div>
                </dl></details>
            </details></div>
        <div class="dns__step" role="listitem"><h3>Check</h3>
            <p>{{ $d->verified_at ? 'We found the proof, so '.$d->domain.' is yours. You never have to prove it again.' : 'New records often show within an hour, sometimes only after a day. We keep looking and tell you.' }}</p>
            <form method="POST" action="{{ route('domains.check', [$d->id] + $of) }}">@csrf<button class="btn {{ $d->verified_at ? 'btn--secondary' : '' }} btn--sm">Check now</button></form></div>
        <div class="dns__step" role="listitem"><h3>Choose what it opens</h3>
            @if ($d->addresses->isNotEmpty())
            <div class="table-wrap"><table class="table table--stack"><thead><tr><th scope="col">Address</th><th scope="col">Opens</th><th scope="col">State</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead><tbody>
            @foreach ($d->addresses as $a)
                @php($main = $a->domain === ($a->tenant_id ? $a->site_main : $a->page_main))
                @php($closed = $a->tenant_id ? $a->status !== 'active' : ! $a->is_active)
                <tr><td data-label="Address">@if ($a->secure_at)<a class="link" href="https://{{ $a->domain }}" target="_blank" rel="noopener">{{ $a->domain }}</a>@else<b>{{ $a->domain }}</b>@endif</td>
                    <td data-label="Opens">{{ $a->store_name ?? $a->title }}<small class="dns__kind">{{ $a->tenant_id ? 'Site' : 'Booking page' }}{{ $closed ? ', switched off' : '' }}{{ $main ? ', main address' : '' }}</small></td>
                    <td data-label="State"><span class="badge {{ $a->secure_at ? 'badge--ok' : 'badge--warn' }}">{{ $a->secure_at ? 'Works' : ($a->problem ? 'Needs a look' : ($a->points_at ? 'Certificate is being made' : ($a->verified_at ? 'Does not lead here yet' : 'Waits for the records'))) }}</span>@if (! $a->secure_at && $a->problem)<small class="dns__kind">{{ \App\Services\SiteDomains::PROBLEMS[$a->problem] ?? '' }}</small>@endif</td>
                    <td><div class="dns__do">@if ($a->secure_at && ! $main)<form method="POST" action="{{ route('domains.addresses.main', [$a->id] + $of) }}">@csrf @method('PUT')<button class="btn btn--secondary btn--sm">Use as main address</button></form>@endif
                        <form method="POST" action="{{ route('domains.addresses.destroy', [$a->id] + $of) }}" data-confirm-title="Remove this address?" data-confirm="{{ $a->domain }} stops opening {{ $a->store_name ?? $a->title }}, which stays at its first address." data-confirm-danger data-confirm-ok-label="Remove">@csrf @method('DELETE')<button class="btn btn--ghost btn--sm">Remove<span class="sr-only"> {{ $a->domain }}</span></button></form></div></td></tr>
            @endforeach
            </tbody></table></div>
            @endif
            @if ($sites->isEmpty() && $pages->isEmpty())
                <p>You have no site and no booking page yet. <a class="link" href="{{ route('start') }}">Make one</a>, then come back.</p>
            @else
            @php($mine = old('_domain') === (string) $d->id)
            <form method="POST" action="{{ route('domains.addresses.store', [$d->id] + $of) }}" class="dns__open">@csrf<input type="hidden" name="_domain" value="{{ $d->id }}">
                <div class="field"><label class="label" for="address-{{ $d->id }}">Address</label><div class="dns__address"><input class="input" id="address-{{ $d->id }}" name="address" maxlength="200" placeholder="www" value="{{ $mine ? old('address') : '' }}" autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="address-h-{{ $d->id }}"><span>.{{ $d->domain }}</span></div><p class="hint" id="address-h-{{ $d->id }}">Such as www, shop or book. Leave it empty for {{ $d->domain }} itself.</p></div>
                <div class="field"><label class="label" for="opens-{{ $d->id }}">Opens</label><select class="select" id="opens-{{ $d->id }}" name="opens" required><option value="">Choose</option>
                    @if ($sites->isNotEmpty())<optgroup label="Sites and stores">@foreach ($sites as $s)<option value="site:{{ $s->id }}" @selected($mine && old('opens') === 'site:'.$s->id)>{{ $s->store_name }}</option>@endforeach</optgroup>@endif
                    @if ($pages->isNotEmpty())<optgroup label="Booking pages">@foreach ($pages as $p)<option value="page:{{ $p->id }}" @selected($mine && old('opens') === 'page:'.$p->id)>{{ $p->title }}</option>@endforeach</optgroup>@endif</select></div>
                <button class="btn">Add address</button>
            </form>
            @endif</div>
    </div>
    <form method="POST" action="{{ route('domains.destroy', [$d->id] + $of) }}" class="cal-delete" data-confirm-title="Remove {{ $d->domain }}?" data-confirm="{{ $d->addresses->isEmpty() ? 'You can connect it again later, with a new proof.' : 'All its addresses stop working. Your sites and booking pages stay at their first addresses.' }}" data-confirm-danger data-confirm-ok-label="Remove domain">@csrf @method('DELETE')<button class="btn btn--ghost btn--sm">Remove {{ $d->domain }}</button></form>
</section>
@endforeach

<section class="sheet cal-sheet" id="connect" aria-labelledby="d-new">
    <h2 id="d-new">{{ $domains->isEmpty() ? 'Connect your domain' : 'Connect another domain' }}</h2>
    @if ($domains->isEmpty())
    <ol class="dns__how">
        <li>Type the domain you bought.</li>
        <li>Copy a few records to the place where you bought it. You do this once.</li>
        <li>Choose what it opens: www for your site, shop for your store, book for your booking page.</li>
    </ol>
    @endif
    <x-needs :items="$missing" />
    @if ($missing === [])
    <form method="POST" action="{{ route('domains.store', $of) }}">@csrf
        <div class="field"><label class="label" for="domain">Your domain</label><input class="input" id="domain" name="domain" maxlength="260" required placeholder="your-business.com" value="{{ old('domain') }}" autocapitalize="none" autocomplete="off" spellcheck="false"><p class="hint">Without www or shop in front. You add those later. No domain yet? Buy one at any domain seller, then come back.</p></div>
        <div class="form-actions"><button class="btn">Connect domain</button></div>
    </form>
    @endif
</section>

@if ($single->isNotEmpty())
<section class="sheet cal-sheet" aria-labelledby="d-single"><h2 id="d-single">Addresses added to one site</h2>
    <p class="hint">These keep working. Connect their domain above to use it for other pages too.</p>
    <ul class="dns__tips">@foreach ($single as $s)<li>{{ $s->domain }} opens <a class="link" href="{{ route('sites.live', $s->site) }}">{{ $s->store_name }}</a>{{ $s->secure_at ? '' : ' (not working yet)' }}</li>@endforeach</ul></section>
@endif
@endsection
