@extends('layouts.admin', ['nav' => 'billing'])
@section('title', 'Billing & plan')
@section('content')
@php($money = fn (int $m) => \App\Services\Billing\WalletBilling::money($m))
<div class="page-head"><div><h1>Billing &amp; plan</h1><p>Your plan, what it includes, what you use, and every charge in one place.</p></div>
</div>
@if ($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif

<x-pages :of="['plan' => 'Plan and balance', 'included' => 'What is included', 'add-ons' => 'Add-ons', 'payments' => 'Plan payments'] + ($owner ? ['activity' => 'Wallet activity'] : [])" />
<div data-page="plan" class="bill-top">
<section class="sheet bill-card" aria-labelledby="bill-plan">
    <h2 id="bill-plan">Plan</h2>
    @if ($sub && $plan)
        <p class="bill-big">{{ $plan->name }}</p>
        <p>
            @if ($sub->price_minor !== null){{ $money((int) $sub->price_minor) }} {{ $sub->interval === 'annual' ? 'a year' : 'a month' }} · @endif
            @if ($sub->auto_renew && ! $sub->cancelled_at)
                Renews {{ \Illuminate\Support\Carbon::parse($sub->period_ends_at)->toFormattedDateString() }}{{ $next ? ' for '.$money($next).' from the owner\'s wallet' : '' }}
            @else
                Ends {{ \Illuminate\Support\Carbon::parse($sub->period_ends_at)->toFormattedDateString() }}
            @endif
        </p>
        @if ($sub->renewal_failed_at)<div class="alert alert--bad" role="alert">The renewal could not be paid: the wallet does not have enough money to spend. We try again every hour until the plan ends.</div>@endif
        @if ($owner && $sub->price_minor !== null)
            <form method="POST" action="{{ route('billing.renewal', ['workspace' => $workspace->id]) }}" @if ($sub->auto_renew && ! $sub->cancelled_at) data-confirm="{{ $plan->name }} works until {{ \Illuminate\Support\Carbon::parse($sub->period_ends_at)->toFormattedDateString() }}. After that, everything that needs a plan stops. You can switch renewal on again before then." data-confirm-title="Stop renewing this plan?" data-confirm-danger data-confirm-ok-label="Stop renewing" @endif>@csrf @method('PATCH')
                <input type="hidden" name="auto_renew" value="{{ $sub->auto_renew && ! $sub->cancelled_at ? 0 : 1 }}">
                <button class="btn btn--secondary">{{ $sub->auto_renew && ! $sub->cancelled_at ? 'Stop renewing' : 'Renew from my wallet' }}</button>
            </form>
        @elseif ($sub->status === 'trialing')
            <p class="hint">This is your free trial. It ends by itself and nothing is charged.{{ $owner ? ' Choose the plan to keep it; the paid month then starts at once.' : '' }}</p>
        @elseif ($owner)
            <p class="hint">This plan was set up by the platform. Choose a plan to pay for it yourself.</p>
        @endif
    @else
        <p class="bill-big">No plan</p>
        <p class="hint">You can use what is free, listed below. Features that need a plan are off.{{ $owner ? '' : ' Ask the account owner to choose a plan.' }}</p>
    @endif
    @if ($owner)<a class="btn{{ $sub ? ' btn--secondary' : '' }}" href="{{ route('billing.checkout', ['workspace' => $workspace->id]) }}">{{ $sub ? ($sub->status === 'trialing' ? 'Choose a plan' : 'Change plan or add more') : 'See plans' }}</a>@endif
</section>

@if ($owner)
<section class="sheet bill-card" aria-labelledby="bill-wallet">
    <h2 id="bill-wallet">Wallet</h2>
    <p class="bill-big">{{ $money($spendable) }}</p>
    <p class="hint">Available to spend.@if ((int) $account->security_fee_minor > 0) Balance {{ $money((int) $account->balance_minor) }}, of which {{ $money((int) $account->security_fee_minor) }} is the security hold.@endif</p>
    @tool('wallet.deposit')
    <a class="btn btn--secondary" href="{{ route('wallet.index') }}#add-money">Add money</a>
    @endtool
</section>
@endif

<section class="sheet bill-card" aria-labelledby="bill-ai">
    <h2 id="bill-ai">AI credits</h2>
    <p class="bill-big">{{ $ai['available'] }}</p>
    <p class="hint">Available now{{ $ai['reserved'] !== '0' ? ', '.$ai['reserved'].' held for replies in progress' : '' }}.</p>
    @tool('credits')
    <a class="btn btn--secondary" href="{{ route('ai.usage', ['workspace' => $workspace->id]) }}">See usage</a>
    @endtool
</section>
</div>

<section data-page="included" class="sheet cal-sheet" aria-labelledby="bill-usage">
    <h2 id="bill-usage">{{ $sub ? 'What your plan includes' : 'What is free' }}</h2>
    @forelse ($usage as $group => $rows)
        <h3 class="cal-sub">{{ $group }}</h3>
        <ul class="bill-usage">
        @foreach ($rows as $row)
            <li>
                <span class="bill-usage__label">{{ $row['label'] }}</span>
                <span class="bill-usage__value">@if ($row['shown_used'] !== null){{ $row['shown_used'] }} of @endif{{ $row['shown_limit'] }}</span>
                @if ($row['percent'] !== null)
                    <span class="bill-meter" role="meter" aria-label="{{ $row['label'] }} used" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $row['percent'] }}"><span style="width: {{ $row['percent'] }}%" @class(['is-full' => $row['percent'] >= 100, 'is-near' => $row['percent'] >= 80 && $row['percent'] < 100])></span></span>
                    @if ($row['full'])<span class="hint">{{ $row['full'] }}</span>@endif
                @endif
            </li>
        @endforeach
        </ul>
    @empty
        <p class="hint">Nothing is included here.</p>
    @endforelse
</section>

@if ($addons->isNotEmpty())
<section data-page="add-ons" class="sheet cal-sheet" id="add-ons" aria-labelledby="bill-addons">
    <h2 id="bill-addons">Add-ons</h2>
    @foreach ($addons as $a)
    <div class="cal-row"><div class="cal-row__what"><strong>{{ $a->quantity > 1 ? $a->quantity.' × ' : '' }}{{ $a->name }}</strong>
        <span class="hint">{{ $money((int) \App\Services\Billing\Addons::price($a, $sub->interval)) }} {{ $sub->interval === 'annual' ? 'a year' : 'a month' }}. {{ $a->auto_renew ? 'Renews with your plan' : 'Ends '.\Illuminate\Support\Carbon::parse($a->period_ends_at)->toFormattedDateString() }}.</span></div>
        @if ($owner)<form method="POST" action="{{ route('billing.addon', ['id' => $a->id, 'workspace' => $workspace->id]) }}" @if ($a->auto_renew) data-confirm="You keep it until {{ \Illuminate\Support\Carbon::parse($a->period_ends_at)->toFormattedDateString() }}. After that it ends and is not paid again." data-confirm-title="Stop {{ $a->name }}?" data-confirm-ok-label="Stop it" @endif>@csrf @method('PATCH')<input type="hidden" name="auto_renew" value="{{ $a->auto_renew ? 0 : 1 }}"><button class="btn btn--secondary btn--sm">{{ $a->auto_renew ? 'Stop' : 'Keep it' }}</button></form>@endif</div>
    @endforeach
</section>
@endif

<section data-page="payments" class="sheet cal-sheet" aria-labelledby="bill-history">
    <h2 id="bill-history">Plan payments</h2>
    @if ($invoices->isEmpty())
        <p class="hint">No plan payments yet.</p>
    @else
    <div class="ai-table-wrap"><table class="ai-table">
        <thead><tr><th scope="col">Date</th><th scope="col">Plan</th><th scope="col">Period</th><th scope="col">Paid</th><th scope="col"><span class="sr-only">Receipt</span></th></tr></thead>
        <tbody>
        @foreach ($invoices as $i)
            <tr><td>{{ \Illuminate\Support\Carbon::parse($i->created_at)->toFormattedDateString() }}</td>
                <td>{{ $i->plan_name }} · {{ ['new' => 'Started', 'change' => 'Changed', 'renewal' => 'Renewed', 'addon' => 'Add-ons'][$i->kind] ?? $i->kind }}</td>
                <td>{{ \Illuminate\Support\Carbon::parse($i->period_starts_at)->toFormattedDateString() }} – {{ \Illuminate\Support\Carbon::parse($i->period_ends_at)->toFormattedDateString() }}</td>
                <td>{{ $money((int) $i->amount_minor) }}@if ($i->credit_minor > 0)<br><span class="hint">{{ $money((int) $i->credit_minor) }} returned</span>@endif</td>
                <td>@if ($owner)<a class="link" href="{{ route('billing.invoice', $i->id) }}">Receipt</a>@endif</td></tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</section>

@if ($owner)
<section data-page="activity" class="sheet cal-sheet" aria-labelledby="bill-ledger">
    <h2 id="bill-ledger">Wallet activity</h2>
    @if ($ledger->isEmpty())
        <p class="hint">No wallet activity yet.</p>
    @else
    <div class="ai-table-wrap"><table class="ai-table cal-num">
        <thead><tr><th scope="col">When</th><th scope="col">What</th><th scope="col">Change</th><th scope="col">Balance after</th></tr></thead>
        <tbody>
        @foreach ($ledger as $l)
            <tr><td>{{ \Illuminate\Support\Carbon::parse($l->created_at)->toDayDateTimeString() }}</td>
                <td>{{ \App\Http\Controllers\BillingController::LEDGER[$l->source_type] ?? ucfirst(str_replace('_', ' ', $l->source_type)) }}</td>
                <td>{{ $l->delta_minor < 0 ? '−' : '+' }}{{ $money(abs((int) $l->delta_minor)) }}</td><td>{{ $money((int) $l->balance_after_minor) }}</td></tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</section>
@endif
@endsection
