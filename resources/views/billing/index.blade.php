@extends('layouts.admin', ['nav' => 'billing'])
@section('title', 'Billing & plan')
@section('content')
@php($money = fn (int $m) => \App\Services\Billing\WalletBilling::money($m))
<div class="page-head"><div><h1>Billing &amp; plan</h1><p>Your plan, what it includes, what you use, and every charge in one place.</p></div>
@if (count($workspaces) > 1)
    <form method="GET" class="cal-switch"><label class="sr-only" for="bill-ws">Workspace</label>
        <select class="select" id="bill-ws" name="workspace" data-autosubmit>@foreach ($workspaces as $w)<option value="{{ $w->id }}" @selected($w->id === $workspace->id)>{{ $w->name }}</option>@endforeach</select>
        <noscript><button class="btn btn--secondary">Switch</button></noscript></form>
@endif
</div>
@if ($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif

<div class="bill-top">
<section class="sheet bill-card" aria-labelledby="bill-plan">
    <h2 id="bill-plan">Plan</h2>
    @if ($sub && $plan)
        <p class="bill-big">{{ $plan->name }}</p>
        <p>
            @if ($sub->price_minor !== null){{ $money((int) $sub->price_minor) }} {{ $sub->interval === 'annual' ? 'a year' : 'a month' }} · @endif
            @if ($sub->auto_renew && ! $sub->cancelled_at)
                Renews {{ \Illuminate\Support\Carbon::parse($sub->period_ends_at)->toFormattedDateString() }}{{ $sub->price_minor ? ' from the owner\'s wallet' : '' }}
            @else
                Ends {{ \Illuminate\Support\Carbon::parse($sub->period_ends_at)->toFormattedDateString() }}
            @endif
        </p>
        @if ($sub->renewal_failed_at)<div class="alert alert--bad" role="alert">The renewal could not be paid: the wallet does not have enough above the security hold. We try again every hour until the plan ends.</div>@endif
        @if ($owner && $sub->price_minor !== null)
            <form method="POST" action="{{ route('billing.renewal', ['workspace' => $workspace->id]) }}" @if ($sub->auto_renew && ! $sub->cancelled_at) data-confirm="{{ $plan->name }} works until {{ \Illuminate\Support\Carbon::parse($sub->period_ends_at)->toFormattedDateString() }}. After that, everything that needs a plan stops. You can switch renewal on again before then." data-confirm-title="Stop renewing this plan?" data-confirm-danger data-confirm-ok-label="Stop renewing" @endif>@csrf @method('PATCH')
                <input type="hidden" name="auto_renew" value="{{ $sub->auto_renew && ! $sub->cancelled_at ? 0 : 1 }}">
                <button class="btn btn--secondary">{{ $sub->auto_renew && ! $sub->cancelled_at ? 'Stop renewing' : 'Renew from my wallet' }}</button>
            </form>
        @elseif ($owner)
            <p class="hint">This plan was set up by the platform. Choose a plan below to pay for it from your wallet.</p>
        @endif
    @else
        <p class="bill-big">No plan</p>
        <p class="hint">Features that need a plan are off. {{ $owner ? 'Choose a plan below.' : 'Ask the workspace owner to choose a plan.' }}</p>
    @endif
</section>

@if ($owner)
<section class="sheet bill-card" aria-labelledby="bill-wallet">
    <h2 id="bill-wallet">Wallet</h2>
    <p class="bill-big">{{ $money($spendable) }}</p>
    <p class="hint">Available to spend. Balance {{ $money((int) $account->balance_minor) }}, of which {{ $money((int) $account->security_fee_minor) }} is the security hold.</p>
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

<section class="sheet cal-sheet" aria-labelledby="bill-usage">
    <h2 id="bill-usage">What your plan includes</h2>
    @forelse ($usage as $group => $rows)
        <h3 class="cal-sub">{{ $group }}</h3>
        <ul class="bill-usage">
        @foreach ($rows as $row)
            <li>
                <span class="bill-usage__label">{{ $row['label'] }}</span>
                <span class="bill-usage__value">@if ($row['shown_used'] !== null){{ $row['shown_used'] }} of @endif{{ $row['shown_limit'] }}</span>
                @if ($row['percent'] !== null)
                    <span class="bill-meter" role="meter" aria-label="{{ $row['label'] }} used" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $row['percent'] }}"><span style="width: {{ $row['percent'] }}%" @class(['is-full' => $row['percent'] >= 100, 'is-near' => $row['percent'] >= 80 && $row['percent'] < 100])></span></span>
                    @if ($row['percent'] >= 100)<span class="hint">Limit reached: new ones are blocked until you free some up or change plan.</span>@endif
                @endif
            </li>
        @endforeach
        </ul>
    @empty
        <p class="hint">Nothing yet: there is no plan on this workspace.</p>
    @endforelse
</section>

@if ($owner)
<section class="sheet cal-sheet" id="plans" aria-labelledby="bill-plans">
    <h2 id="bill-plans">{{ $sub ? 'Change plan' : 'Choose a plan' }}</h2>
    @if ($credit > 0)<p class="hint">If you change plan now, {{ $money($credit) }} for the unused part of your current period goes back to your wallet first.</p>@endif
    @if ($catalog->isEmpty())
        <p class="hint">No plans are on offer right now.</p>
    @else
    <div class="bill-plans">
    @foreach ($catalog as $p)
        <article class="bill-plan" aria-labelledby="plan-{{ $p->id }}">
            <h3 id="plan-{{ $p->id }}">{{ $p->name }}</h3>
            @php($included = $p->features->reject(fn ($f) => app(\App\Services\ToolSwitches::class)->hidesFeature($f->feature_key))->values())
            <ul class="bill-plan__features">
                @foreach ($included->take(8) as $f)<li>{{ \App\Billing\FeatureCatalog::label($f->feature_key) }}@if ($f->limit_quantity !== null && \App\Billing\FeatureCatalog::unit($f->feature_key)): {{ \App\Services\Billing\UsageMeter::amount((int) $f->limit_quantity, \App\Billing\FeatureCatalog::unit($f->feature_key)) }}@endif</li>@endforeach
                @if ($included->count() > 8)<li class="hint">and {{ $included->count() - 8 }} more</li>@endif
            </ul>
            @foreach ($p->quotes as $interval => $q)
                <form method="POST" action="{{ route('billing.subscribe', ['workspace' => $workspace->id]) }}" class="bill-plan__buy"
                      data-confirm="{{ $q['price'] > 0 ? 'Pay '.$money($q['price']).' from your wallet for '.$p->name.' ('.strtolower(\App\Services\Billing\WalletBilling::INTERVALS[$interval]).')?' : 'Switch to '.$p->name.'?' }}{{ $q['credit'] > 0 ? ' '.$money($q['credit']).' of unused time comes back first.' : '' }} The new period starts now." data-confirm-title="{{ $sub ? 'Change' : 'Start' }} your plan?" data-confirm-ok-label="{{ $q['price'] > 0 ? 'Pay '.$money($q['price']) : 'Switch' }}">@csrf
                    <input type="hidden" name="plan" value="{{ $p->id }}"><input type="hidden" name="interval" value="{{ $interval }}"><input type="hidden" name="reference" value="{{ \Ramsey\Uuid\Uuid::uuid5($reference, $p->id.$interval)->toString() }}">
                    <span><strong>{{ $q['price'] > 0 ? $money($q['price']) : 'Free' }}</strong> {{ $interval === 'annual' ? 'a year' : 'a month' }}</span>
                    @if ($q['current'])<span class="badge badge--ok">Current</span>
                    @elseif ($q['short'] > 0)<a class="link" href="{{ route('wallet.index') }}#add-money">Add {{ $money($q['short']) }} first</a>
                    @else<button class="btn btn--secondary">{{ $q['price'] > 0 ? 'Pay from wallet' : 'Switch' }}</button>@endif
                </form>
            @endforeach
        </article>
    @endforeach
    </div>
    <p class="hint">Plans are paid from your wallet, never by card on this page. Money reaches your wallet only after the payment provider confirms it.</p>
    @endif
</section>
@endif

<section class="sheet cal-sheet" aria-labelledby="bill-history">
    <h2 id="bill-history">Plan payments</h2>
    @if ($invoices->isEmpty())
        <p class="hint">No plan payments yet.</p>
    @else
    <div class="ai-table-wrap"><table class="ai-table">
        <thead><tr><th scope="col">Date</th><th scope="col">Plan</th><th scope="col">Period</th><th scope="col">Paid</th><th scope="col"><span class="sr-only">Receipt</span></th></tr></thead>
        <tbody>
        @foreach ($invoices as $i)
            <tr><td>{{ \Illuminate\Support\Carbon::parse($i->created_at)->toFormattedDateString() }}</td>
                <td>{{ $i->plan_name }} · {{ ['new' => 'Started', 'change' => 'Changed', 'renewal' => 'Renewed'][$i->kind] ?? $i->kind }}</td>
                <td>{{ \Illuminate\Support\Carbon::parse($i->period_starts_at)->toFormattedDateString() }} – {{ \Illuminate\Support\Carbon::parse($i->period_ends_at)->toFormattedDateString() }}</td>
                <td>{{ $money((int) $i->amount_minor) }}@if ($i->credit_minor > 0)<br><span class="hint">{{ $money((int) $i->credit_minor) }} returned</span>@endif</td>
                <td>@if ($owner)<a class="link" href="{{ route('billing.invoice', $i->id) }}">Receipt</a>@endif</td></tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</section>

@if ($owner)
<section class="sheet cal-sheet" aria-labelledby="bill-ledger">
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
