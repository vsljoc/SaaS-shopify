@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', 'Payments')
@section('content')
<div class="page-head"><div><h1>Calendar &amp; bookings</h1><p>Take payment when people book. Money goes straight to your own Stripe or Razorpay account.</p></div></div>
@include('calendar.partials.nav', ['tab' => 'payments'])

@if (! $enabled)
    <div class="alert" role="note">Paid bookings are not part of your plan. Ask the platform administrator to enable "Paid bookings".</div>
@endif

<x-pages :of="['refunds' => 'Refunds that need you', 'account' => 'Payment account', 'recent' => 'Recent payments']" />
@if ($failed->isNotEmpty())
<section data-page="refunds" class="sheet cal-sheet">
    <h2>Refunds that need you</h2>
    <ul class="cal-list">
    @foreach ($failed as $p)
        <li class="cal-row"><div class="cal-row__what"><strong>{{ $p->amount() }}</strong> for {{ $p->booking?->title }}<span class="hint">{{ $p->refund_error }}</span></div>
            <form method="POST" action="{{ route('calendar.payments.retry-refund', ['payment' => $p->id, 'workspace' => $workspace->id]) }}">@csrf<button class="btn btn--secondary">Try the refund again</button></form></li>
    @endforeach
    </ul>
</section>
@endif

<section data-page="account" class="sheet cal-sheet">
    <div class="cal-head">
        <h2>Payment account</h2>
        @if ($account)<span @class(['badge', 'badge--ok' => $account->active])>{{ $account->active ? 'Taking payments' : 'Off' }}</span>@endif
    </div>
    @if ($account)
        <p><strong>{{ $account->account_label }}</strong>@if (! $account->live) · <span class="badge badge--warn">Test mode</span> no real money is taken @endif</p>
        <p class="hint">@if ($account->last_event_at) Last message from {{ \App\Services\Calendar\Payments\PaidBookings::PROVIDERS[$account->provider] }} {{ \Illuminate\Support\Carbon::parse($account->last_event_at)->diffForHumans() }}. @else No message from {{ \App\Services\Calendar\Payments\PaidBookings::PROVIDERS[$account->provider] }} yet. Check the webhook below if a test payment stays unconfirmed. @endif</p>
        <div class="cal-hook__actions">
            <form method="POST" action="{{ route('calendar.payments.toggle', ['workspace' => $workspace->id]) }}" @if ($account->active) data-confirm="Meeting types with a price take no bookings until you switch payments on again. Refunds keep working." data-confirm-title="Switch payments off?" data-confirm-ok-label="Switch off" @endif>@csrf @method('PATCH')<input type="hidden" name="active" value="{{ $account->active ? 0 : 1 }}"><button class="btn btn--secondary" @disabled(! $account->active && ! $enabled)>{{ $account->active ? 'Switch payments off' : 'Switch payments on' }}</button></form>
            @unless ($needed)<form method="POST" action="{{ route('calendar.payments.remove', ['workspace' => $workspace->id]) }}" data-confirm="Its keys are deleted, and meeting types with a price take no bookings until you connect an account again." data-confirm-title="Remove {{ $account->account_label }}?" data-confirm-danger data-confirm-ok-label="Remove account">@csrf @method('DELETE')<button class="btn btn--ghost">Remove account</button></form>@endunless
        </div>
        @if ($needed)<p class="hint">Upcoming paid meetings are refunded through this account if they are cancelled, so it can't be removed yet. You can switch payments off.</p>@endif
    @endif

    @if ($enabled)<div class="cal-hook__actions"><a @class(['btn', 'btn--secondary' => $account]) href="#connect-account">{{ $account ? 'Replace the keys' : 'Connect your account' }}</a></div>@endif

    <h3 class="cal-sub">Webhook for your provider's dashboard</h3>
    <div class="cal-feed-link"><input class="input" id="pay-hook" value="{{ $webhookUrl }}" readonly aria-label="Webhook address" onclick="this.select()"><button type="button" class="btn btn--secondary" data-copy="#pay-hook">Copy address</button></div>
    <ul class="hint cal-steps">
        <li><strong>Stripe:</strong> Developers → Webhooks → Add endpoint. Events: @foreach ($providers['stripe']['events'] as $e)<code>{{ $e }}</code>@if (! $loop->last), @endif @endforeach. Copy its signing secret.</li>
        <li><strong>Razorpay:</strong> Account &amp; Settings → Webhooks → Add new webhook. Choose a secret. Event: @foreach ($providers['razorpay']['events'] as $e)<code>{{ $e }}</code>@endforeach.</li>
    </ul>
    <p class="hint">Bookings are confirmed only when your provider tells us the payment arrived. Coming back from the payment page does not confirm a booking.</p>

    @if ($enabled)
    <div id="connect-account" data-job="{{ $account ? 'Replace the keys' : 'Connect your account' }}" data-job-note="Money goes straight to your own Stripe or Razorpay account" data-then="We check the keys with your provider|Meeting types with a price take payments straight away" @if ($errors->hasAny(['provider', 'key_id', 'key_secret', 'secret_key', 'webhook_secret'])) data-job-open @endif>
    <form method="POST" action="{{ route('calendar.payments.connect', ['workspace' => $workspace->id]) }}" class="cal-form" autocomplete="off" data-pay-form>@csrf
        <div data-step="Provider">
        <fieldset class="cal-fieldset"><legend class="label">Provider</legend>
            @foreach ($providers as $key => $p)
                <label class="check"><input type="radio" name="provider" value="{{ $key }}" data-pay-provider @disabled($open && $account->provider !== $key) @checked(($open ? $account->provider : old('provider', $account->provider ?? 'razorpay')) === $key)> {{ $p['label'] }}</label>
            @endforeach
            @if ($open)<p class="hint">Payments are still open or being refunded on this account. You can change the provider when they have finished.</p>@endif
        </fieldset>
        </div>
        <div data-step="Webhook at your provider">
            <p class="hint">Add this address in your provider's dashboard before you go on. Bookings are confirmed only when your provider tells us the payment arrived.</p>
            <div class="cal-feed-link"><input class="input" id="pay-hook-job" value="{{ $webhookUrl }}" readonly aria-label="Webhook address" onclick="this.select()"><button type="button" class="btn btn--secondary" data-copy="#pay-hook-job">Copy address</button></div>
            @foreach ($providers as $key => $p)<p class="hint" data-pay-fields="{{ $key }}">{{ $key === 'stripe' ? 'Developers → Webhooks → Add endpoint, then copy its signing secret.' : 'Account & Settings → Webhooks → Add new webhook, then choose a secret.' }} {{ \Illuminate\Support\Str::plural('Event', count($p['events'])) }}: {{ implode(', ', $p['events']) }}.</p>@endforeach
            <label class="check"><input type="checkbox" required data-miss="Add it first, or payments are never confirmed" name="webhook_added" value="1" data-say="Added"> <span>I added this webhook</span></label>
        </div>
        <div data-step="Keys">
        @foreach ($providers as $key => $p)
            <div data-pay-fields="{{ $key }}">
            @foreach ($p['fields'] as $name => $label)
                @continue($name === 'webhook_secret')
                <div class="field"><label class="label" for="pay-{{ $key }}-{{ $name }}">{{ $label }}</label><input class="input" id="pay-{{ $key }}-{{ $name }}" name="{{ $name }}" type="password" maxlength="{{ $name === 'key_id' ? 100 : 255 }}" autocomplete="new-password" spellcheck="false" data-miss="Copy it from your provider's dashboard" @if ($name === 'key_secret') minlength="10" @endif @if ($name === 'key_id') pattern="rzp_(test|live)_[A-Za-z0-9]{8,}" data-wrong="A Razorpay key id starts with rzp_live_ or rzp_test_" @elseif ($name === 'secret_key') pattern="(sk|rk)_(test|live)_[A-Za-z0-9]{10,}" data-wrong="A Stripe secret key starts with sk_live_ or sk_test_" @endif></div>
            @endforeach
            </div>
        @endforeach
        <div class="field"><label class="label" for="pay-webhook-secret">Webhook secret</label><input class="input" id="pay-webhook-secret" name="webhook_secret" type="password" required minlength="8" maxlength="255" autocomplete="new-password" spellcheck="false" data-miss="The secret of the webhook you added">
            <p class="hint">We check your keys with the provider before saving. Keys are stored encrypted and never shown again.</p></div>
        </div>
        <div class="form-actions"><button class="btn">{{ $account ? 'Save new keys' : 'Connect account' }}</button></div>
    </form>
    </div>
    @endif
</section>

<section data-page="recent" class="sheet cal-sheet">
    <h2>Recent payments</h2>
    @if ($recent->isEmpty())
        <p class="hint">No payments yet. Set a price on a meeting type to start taking payments.</p>
    @else
    <div class="ai-table-wrap"><table class="ai-table">
        <thead><tr><th scope="col">Paid</th><th scope="col">Meeting</th><th scope="col">Amount</th><th scope="col">Status</th></tr></thead>
        <tbody>
        @foreach ($recent as $p)
            <tr><td>{{ $p->paid_at?->diffForHumans() }}</td>
                <td><a class="link" href="{{ route('calendar.bookings.show', ['booking' => $p->booking_id, 'workspace' => $workspace->id]) }}">{{ $p->booking?->title }}</a></td>
                <td>{{ $p->amount() }}</td><td>{{ \App\Models\Calendar\BookingPayment::LABELS[$p->status] ?? $p->status }}</td></tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</section>
@endsection
