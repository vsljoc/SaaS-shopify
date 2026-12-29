@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', 'Payments')
@section('content')
<div class="page-head"><div><h1>Calendar &amp; bookings</h1><p>Take payment when people book. Money goes straight to your own Stripe or Razorpay account.</p></div></div>
@include('calendar.partials.nav', ['tab' => 'payments'])

@if (! $enabled)
    <div class="alert" role="note">Paid bookings are not part of this workspace's plan. Ask the platform administrator to enable "Paid bookings".</div>
@endif

@if ($failed->isNotEmpty())
<section class="sheet cal-sheet">
    <h2>Refunds that need you</h2>
    <ul class="cal-list">
    @foreach ($failed as $p)
        <li class="cal-row"><div class="cal-row__what"><strong>{{ $p->amount() }}</strong> for {{ $p->booking?->title }}<span class="hint">{{ $p->refund_error }}</span></div>
            <form method="POST" action="{{ route('calendar.payments.retry-refund', ['payment' => $p->id, 'workspace' => $workspace->id]) }}">@csrf<button class="btn btn--secondary">Try the refund again</button></form></li>
    @endforeach
    </ul>
</section>
@endif

<section class="sheet cal-sheet">
    <div class="cal-head">
        <h2>Payment account</h2>
        @if ($account)<span @class(['badge', 'badge--ok' => $account->active])>{{ $account->active ? 'Taking payments' : 'Off' }}</span>@endif
    </div>
    @if ($account)
        <p><strong>{{ $account->account_label }}</strong>@if (! $account->live) · <span class="badge badge--warn">Test mode</span> no real money is taken @endif</p>
        <p class="hint">@if ($account->last_event_at) Last message from {{ \App\Services\Calendar\Payments\PaidBookings::PROVIDERS[$account->provider] }} {{ \Illuminate\Support\Carbon::parse($account->last_event_at)->diffForHumans() }}. @else No message from {{ \App\Services\Calendar\Payments\PaidBookings::PROVIDERS[$account->provider] }} yet. Check the webhook below if a test payment stays unconfirmed. @endif</p>
        <div class="cal-hook__actions">
            <form method="POST" action="{{ route('calendar.payments.toggle', ['workspace' => $workspace->id]) }}">@csrf @method('PATCH')<input type="hidden" name="active" value="{{ $account->active ? 0 : 1 }}"><button class="btn btn--secondary" @disabled(! $account->active && ! $enabled)>{{ $account->active ? 'Switch payments off' : 'Switch payments on' }}</button></form>
            <form method="POST" action="{{ route('calendar.payments.remove', ['workspace' => $workspace->id]) }}" data-confirm="Remove this payment account and delete its keys?">@csrf @method('DELETE')<button class="btn btn--ghost">Remove account</button></form>
        </div>
    @endif

    <h3 class="cal-sub">1. Add this webhook in your provider's dashboard</h3>
    <div class="cal-feed-link"><input class="input" id="pay-hook" value="{{ $webhookUrl }}" readonly aria-label="Webhook address" onclick="this.select()"><button type="button" class="btn btn--secondary" data-copy="#pay-hook">Copy address</button></div>
    <ul class="hint cal-steps">
        <li><strong>Stripe:</strong> Developers → Webhooks → Add endpoint. Events: @foreach ($providers['stripe']['events'] as $e)<code>{{ $e }}</code>@if (! $loop->last), @endif @endforeach. Copy its signing secret.</li>
        <li><strong>Razorpay:</strong> Account &amp; Settings → Webhooks → Add new webhook. Choose a secret. Event: @foreach ($providers['razorpay']['events'] as $e)<code>{{ $e }}</code>@endforeach.</li>
    </ul>
    <p class="hint">Bookings are confirmed only when your provider tells us the payment arrived. Coming back from the payment page does not confirm a booking.</p>

    @if ($enabled)
    <h3 class="cal-sub">2. {{ $account ? 'Replace the keys' : 'Connect your account' }}</h3>
    <form method="POST" action="{{ route('calendar.payments.connect', ['workspace' => $workspace->id]) }}" class="cal-form" autocomplete="off" data-pay-form>@csrf
        <fieldset class="cal-fieldset"><legend class="label">Provider</legend>
            @foreach ($providers as $key => $p)
                <label class="check"><input type="radio" name="provider" value="{{ $key }}" data-pay-provider @checked(old('provider', $account->provider ?? 'razorpay') === $key)> {{ $p['label'] }}</label>
            @endforeach
        </fieldset>
        @foreach ($providers as $key => $p)
            <div data-pay-fields="{{ $key }}">
            @foreach ($p['fields'] as $name => $label)
                @continue($name === 'webhook_secret')
                <div class="field"><label class="label" for="pay-{{ $key }}-{{ $name }}">{{ $label }}</label><input class="input" id="pay-{{ $key }}-{{ $name }}" name="{{ $name }}" type="password" maxlength="255" autocomplete="new-password" spellcheck="false"></div>
            @endforeach
            </div>
        @endforeach
        <div class="field"><label class="label" for="pay-webhook-secret">Webhook secret</label><input class="input" id="pay-webhook-secret" name="webhook_secret" type="password" required maxlength="255" autocomplete="new-password" spellcheck="false">
            <p class="hint">We check your keys with the provider before saving. Keys are stored encrypted and never shown again.</p></div>
        <div class="form-actions"><button class="btn">{{ $account ? 'Save new keys' : 'Connect account' }}</button></div>
    </form>
    @endif
</section>

<section class="sheet cal-sheet">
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
