@extends('layouts.admin', ['nav' => 'wallet'])

@section('title', 'Wallet')

@section('content')
<div class="page-head"><div><h1>Wallet</h1><p>Manage your INR balance and withdrawal requests.</p></div></div>
@if (session('status'))<div class="alert" role="status">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif
<section class="sheet" aria-label="Wallet balance">
    <h2>Balance: ₹{{ number_format($account->balance_minor / 100, 2) }}</h2>
    <p>Security hold: ₹{{ number_format($account->security_fee_minor / 100, 2) }}. Available for ordinary withdrawal: ₹{{ number_format(max(0, $account->balance_minor - $account->security_fee_minor) / 100, 2) }}.</p>
</section>
@tool('wallet.deposit')
<section class="sheet" aria-labelledby="add-money-title">
    <h2 id="add-money-title">Add money</h2>
    <form method="POST" action="{{ route('wallet.deposit') }}">@csrf
        <label for="deposit-amount">Amount in rupees</label>
        <input class="input" id="deposit-amount" name="amount" type="number" min="100" max="100000" step="0.01" required>
        <button class="btn" type="submit">Pay with Razorpay</button>
    </form>
    <p>Your balance updates after payment confirmation.</p>
</section>
@endtool
@tool('wallet.withdraw')
<section class="sheet" aria-labelledby="withdraw-title">
    <h2 id="withdraw-title">Request withdrawal</h2>
    <form method="POST" action="{{ route('wallet.withdraw') }}">@csrf
        <label for="withdraw-amount">Amount in rupees</label>
        <input class="input" id="withdraw-amount" name="amount" type="number" min="1" step="0.01" required>
        <label for="withdraw-kind">Request type</label>
        <select class="input" id="withdraw-kind" name="kind"><option value="ordinary">Ordinary withdrawal</option><option value="closure">Close account and release security hold</option></select>
        <label for="payout-details">Bank or UPI payout details</label>
        <textarea class="input" id="payout-details" name="payout_details" maxlength="1000" required></textarea>
        <button class="btn" type="submit">Request withdrawal</button>
    </form>
</section>
@endtool
<section class="sheet"><h2>Recent activity</h2>
    <h3>Deposits</h3><ul>@forelse ($deposits as $deposit)<li>₹{{ number_format($deposit->amount_minor / 100, 2) }} · {{ $deposit->status }} · {{ $deposit->created_at }}</li>@empty<li>No deposits yet.</li>@endforelse</ul>
    <h3>Withdrawals</h3><ul>@forelse ($withdrawals as $withdrawal)<li>₹{{ number_format($withdrawal->amount_minor / 100, 2) }} · {{ $withdrawal->kind }} · {{ $withdrawal->status }} · {{ $withdrawal->created_at }}</li>@empty<li>No withdrawals yet.</li>@endforelse</ul>
</section>
@if (session('wallet_checkout'))
    @php($checkout = session('wallet_checkout'))
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
    <script>
        new Razorpay({
            key: @json($checkout['key']), amount: @json($checkout['amount']), currency: 'INR',
            order_id: @json($checkout['order_id']), name: @json(config('platform.name')),
            description: 'Wallet deposit', handler: function () { location.href = @json(route('wallet.index')); }
        }).open();
    </script>
@endif
@endsection
