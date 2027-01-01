{{-- Hand a site over to somebody else, or delete it. Only its owner comes here. --}}
@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'ownership'])
@section('title', 'Hand over or delete')
@section('content')
<div class="page-head"><div><h1>Hand over or delete</h1><p>{{ $site->store_name }} at {{ $site->platform_host }}.</p></div></div>
@if ($errors->any())<div class="alert alert--bad" role="alert"><x-icon name="alert" /><span><strong>Not done.</strong> {{ implode(' ', $errors->all()) }}</span></div>@endif
<div class="settings">
    <section class="settings__row" aria-labelledby="give-title">
        <div class="settings__label"><h2 id="give-title">Give it to somebody else</h2><p>The site goes over with everything in it: design, products, orders, customers, its plan until the period ends, and the calendars and assistants of its workspace.</p></div>
        <div class="stack stack--tight">
        @if ($offer)
            <div class="settings__panel"><p>Offered to <strong>{{ $offer->email }}</strong>. The link works until {{ \Illuminate\Support\Carbon::parse($offer->expires_at)->local()->format('j M Y, H:i') }}.</p>
                <form method="POST" action="{{ route('sites.ownership.withdraw', $site->id) }}">@csrf @method('DELETE')<button class="btn btn--secondary">Withdraw the offer</button></form></div>
        @else
            <form class="settings__panel" method="POST" action="{{ route('sites.ownership.offer', $site->id) }}">@csrf
                <p class="hint">Before you go on, take out your own payment keys and email password if the new owner should not use them.</p>
                <div class="field"><label class="label" for="email">Email of the new owner</label><input class="input" id="email" name="email" type="email" maxlength="255" required value="{{ old('email') }}"></div>
                <label class="check"><input type="checkbox" name="stays" value="1" @checked(old('stays', true))><span>I stay on the team as an admin</span></label>
                <div class="field"><label class="label" for="give-password">Your password</label><input class="input" id="give-password" name="password" type="password" autocomplete="current-password" required></div>
                <div class="form-actions form-actions--end"><button class="btn">Offer the site</button></div>
            </form>
        @endif
        </div>
    </section>
    <section class="settings__row" aria-labelledby="delete-title">
        <div class="settings__label"><h2 id="delete-title">Delete the site</h2><p>It goes offline at once. For {{ \App\Services\SiteLifecycle::KEEP_DAYS }} days you can bring it back. After that everything in it is gone for good: pages, pictures, products, orders and customers.</p></div>
        <form class="settings__panel" method="POST" action="{{ route('sites.ownership.destroy', $site->id) }}" data-confirm="{{ $site->store_name }} goes offline now. You can bring it back within {{ \App\Services\SiteLifecycle::KEEP_DAYS }} days." data-confirm-title="Delete this site?" data-confirm-ok-label="Delete" data-confirm-danger>@csrf @method('DELETE')
            <p class="hint">Save the orders and invoices you need for your books first. Its plan stops renewing.</p>
            <div class="field"><label class="label" for="name">Type {{ $site->store_name }} to confirm</label><input class="input" id="name" name="name" maxlength="255" autocomplete="off" required></div>
            <div class="field"><label class="label" for="delete-password">Your password</label><input class="input" id="delete-password" name="password" type="password" autocomplete="current-password" required></div>
            <div class="form-actions form-actions--end"><button class="btn btn--danger">Delete the site</button></div>
        </form>
    </section>
</div>
@endsection
