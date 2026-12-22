@extends('layouts.admin', ['console' => true, 'nav' => 'wallet'])

@section('title', 'Platform wallet')

@section('content')
<div class="page-head"><div><h1>Wallet review</h1><p>Review payouts and set each user's security hold.</p></div></div>
@if (session('status'))<div class="alert" role="status">{{ session('status') }}</div>@endif
<section class="sheet"><h2>Withdrawal requests</h2>
    @forelse ($withdrawals as $withdrawal)
        <article class="sheet">
            <h3>{{ $withdrawal->email }} · ₹{{ number_format($withdrawal->amount_minor / 100, 2) }}</h3>
            <p>{{ $withdrawal->kind }} · {{ $withdrawal->status }} · {{ $withdrawal->created_at }}</p>
            <p>Payout details: {{ $withdrawal->payout_details }}</p>
            @if ($withdrawal->status === 'requested')
                <form method="POST" action="{{ route('platform.wallet.review', $withdrawal->id) }}">@csrf<button class="btn" name="action" value="approve">Approve</button><button class="btn btn--secondary" name="action" value="reject">Reject and refund</button></form>
            @else
                <form method="POST" action="{{ route('platform.wallet.review', $withdrawal->id) }}">@csrf<button class="btn" name="action" value="paid">Mark paid after sending payout</button></form>
            @endif
        </article>
    @empty<p>No pending withdrawals.</p>@endforelse
</section>
<section class="sheet"><h2>User security holds</h2>
    @foreach ($accounts as $account)
        <form method="POST" action="{{ route('platform.wallet.fee', $account->user_id) }}">@csrf @method('PUT')
            <label>{{ $account->name }} ({{ $account->email }}) · balance ₹{{ number_format($account->balance_minor / 100, 2) }}
                <span class="sr-only">Security hold in paise</span>
                <input class="input" type="number" name="fee_minor" value="{{ $account->security_fee_minor }}" min="0" max="10000000" required>
            </label><button class="btn btn--secondary">Save hold (paise)</button>
        </form>
    @endforeach
    {{ $accounts->links() }}
</section>
@endsection
