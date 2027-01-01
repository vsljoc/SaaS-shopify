@extends('layouts.admin', ['nav' => 'wallet'])

@section('title', 'Wallet')

@php
    $inr = fn (int $minor) => \App\Services\Billing\WalletBilling::money($minor);
    $free = $closing ? 0 : max(0, $account->balance_minor - $account->security_fee_minor);
    $held = (int) $account->security_fee_minor > 0;
    $states = ['pending' => ['', 'Waiting for the payment'], 'credited' => ['ok', 'Added'], 'paid' => ['ok', 'Paid out'], 'requested' => ['warn', 'Being reviewed'], 'approved' => ['warn', 'On its way'], 'rejected' => ['bad', 'Turned down']];
@endphp
@section('content')
<div class="page-head"><div><h1>Wallet</h1><p>Your balance in rupees. It pays for plans and AI credits.</p></div>
    <div class="page-head__actions">
        @tool('wallet.withdraw')<a class="btn btn--secondary" href="#withdraw">Withdraw</a>@endtool
        @tool('wallet.deposit')<a class="btn" href="#add-money">Add money</a>@endtool
    </div></div>
@if ($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif
@if ($closing)<div class="alert alert--warn" role="note"><x-icon name="alert" /><span>You asked to close this wallet. Nothing can be added, spent or withdrawn while that is being reviewed.</span></div>@endif
<dl class="inv-numbers" aria-label="Wallet balance">
    <div><dt>You can spend</dt><dd>{{ $inr($free) }}</dd></div>
    @if ($held)<div><dt>Security hold</dt><dd>{{ $inr((int) $account->security_fee_minor) }}</dd></div>@endif
    <div><dt>Balance</dt><dd>{{ $inr((int) $account->balance_minor) }}</dd></div>
</dl>
@tool('wallet.deposit')
<section class="sheet" id="add-money" data-job="Add money" data-job-note="You have {{ $inr((int) $account->balance_minor) }} in your wallet" data-then="The payment page opens, and you pay there|Your balance changes when the payment is confirmed">
    <h2 data-job-hide>Add money</h2>
    @if ($closing || ! $takesDeposits)<x-needs :items="array_values(array_filter([$closing ? ['ok' => false, 'text' => 'You asked to close this wallet, so nothing can be added.'] : null, $takesDeposits ? null : ['ok' => false, 'text' => 'Adding money is not possible right now: the platform has no payment account yet. Ask its administrator.']]))" />@endif
    <form method="POST" action="{{ route('wallet.deposit') }}">@csrf
        <div data-step="Amount">
        <div class="field"><label class="label" for="deposit-amount">How much?</label>
            <div class="input-affix"><span class="affix">₹</span><input class="input" id="deposit-amount" name="amount" type="number" inputmode="decimal" min="100" max="100000" step="0.01" required data-miss="How much would you like to add?" data-low="At least ₹100" data-high="₹1,00,000 at most in one payment"></div>
            <p class="hint">From ₹100 to ₹1,00,000. @if ($account->balance_minor < $account->security_fee_minor)The first {{ $inr($account->security_fee_minor - $account->balance_minor) }} fill up the security hold and can't be spent.@endif</p></div>
        </div>
        @include('billing.partials.ways')
        <div class="form-actions"><button class="btn" type="submit">{{ count($ways) === 1 ? 'Pay with '.reset($ways) : 'Go and pay' }}</button></div>
    </form>
</section>
@endtool
@tool('wallet.withdraw')
@php($all = $account->balance_minor / 100)
<section class="sheet" id="withdraw" data-job="Withdraw money" data-job-note="You can take out {{ $inr($free) }}" data-then="The amount leaves your balance now|We review the request, then send the money to the details you wrote" data-final>
    <h2 data-job-hide>Withdraw money</h2>
    @if ($closing || $account->balance_minor < 100)<x-needs :items="[['ok' => false, 'text' => $closing ? 'You asked to close this wallet. That request is being reviewed.' : 'There is no money in your wallet to take out.']]" />@endif
    <form method="POST" action="{{ route('wallet.withdraw') }}">@csrf
        <div data-step="What to take out">
        <fieldset class="field fieldset"><legend class="label">What would you like to do?</legend>
            <div class="choice-grid">
                <label class="choice choice--radio"><input type="radio" name="kind" value="ordinary" @checked($free >= 100) @disabled($free < 100)><span class="choice__title">Take money out</span><span class="choice__text">{{ $free < 100 ? ($held ? 'Nothing above the security hold yet.' : 'There is nothing to take out yet.') : 'Up to '.$inr($free).($held ? '. The security hold stays.' : '.') }}</span></label>
                <label class="choice choice--radio"><input type="radio" name="kind" value="closure" required data-miss="Choose what to do" @checked($free < 100)><span class="choice__title">Close the wallet</span><span class="choice__text">Everything comes out, {{ $inr((int) $account->balance_minor) }}{{ $held ? ' with the hold' : '' }}. Plans can't renew after that.</span></label>
            </div>
        </fieldset>
        <div class="field"><label class="label" for="withdraw-amount">How much?</label>
            <div class="input-affix"><span class="affix">₹</span><input class="input" id="withdraw-amount" name="amount" type="number" inputmode="decimal" min="1" step="0.01" required data-miss="How much would you like to take out?" data-limits="{{ json_encode([['kind', 'ordinary', 1, $free / 100, 'You can take out '.$inr($free).' at most'.($held ? '. The security hold stays' : '')], ['kind', 'closure', $all, $all, 'Closing takes out everything: write '.\App\Support\Rupees::forInput((int) $account->balance_minor)]]) }}"></div></div>
        </div>
        <div data-step="Where it goes">
        <div class="field"><label class="label" for="payout-details">Bank account or UPI ID</label><textarea class="textarea" id="payout-details" name="payout_details" maxlength="1000" rows="3" required data-miss="Where should the money go?" placeholder="UPI: name@bank, or account number, IFSC and name"></textarea><p class="hint">Stored encrypted. Check it well: the money goes exactly there.</p></div>
        </div>
        <div class="form-actions"><button class="btn" type="submit">Request withdrawal</button></div>
    </form>
</section>
@endtool
@foreach ([['Money added', $deposits, 'Nothing added yet.'], ['Withdrawals', $withdrawals, 'No withdrawals yet.']] as [$heading, $rows, $none])
<section class="sheet cal-sheet"><h2>{{ $heading }}</h2>
    @if ($rows->isEmpty())<p class="cal-empty">{{ $none }}</p>@else
    <ul class="cal-list">@foreach ($rows as $row)
        @php([$colour, $words] = $states[$row->status] ?? ['', ucfirst($row->status)])
        <li class="cal-row"><div class="cal-row__what"><strong>{{ $inr((int) $row->amount_minor) }}</strong><span class="hint">{{ \Illuminate\Support\Carbon::parse($row->created_at)->format('j M Y, H:i') }}{{ ($row->kind ?? '') === 'closure' ? ' · closing the wallet' : '' }}</span></div><span @class(['badge', 'badge--'.$colour => $colour])>{{ $words }}</span></li>
    @endforeach</ul>@endif
</section>
@endforeach
@if (session('wallet_checkout'))
    @php($checkout = session('wallet_checkout'))
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
    <script>
        new Razorpay({
            key: @json($checkout['key']), amount: @json($checkout['amount']), currency: 'INR',
            order_id: @json($checkout['order_id']), name: @json(config('platform.name')),
            description: 'Wallet deposit', handler: function (paid) { location.href = @json(route('payments.back', $checkout['deposit'])) + '?' + new URLSearchParams(paid); }
        }).open();
    </script>
@endif
@endsection
