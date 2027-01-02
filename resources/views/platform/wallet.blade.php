{{-- Platform console: payouts people asked for, and the money each wallet keeps back. Needs $withdrawals, $accounts. --}}
@extends('layouts.admin', ['console' => true, 'nav' => 'wallet'])
@section('title', 'Wallet review')
@php
    $money = fn (int $minor): string => \App\Services\Billing\WalletBilling::money($minor);
    $new = $withdrawals->where('status', 'requested');
@endphp
@section('content')
<div class="page-head"><div><h1>Wallet review</h1><p>{{ $new->isNotEmpty() ? $new->count().' '.\Illuminate\Support\Str::plural('payout', $new->count()).' to decide on. The money already left the wallet when it was asked for.' : 'Payouts your customers ask for, and the money each wallet keeps back.' }}</p></div></div>
@if ($errors->any() && ! old('_form'))<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif
<x-pages :of="['payouts' => 'Payouts', 'holds' => 'Security holds']" />
<section data-page="payouts" class="sheet cal-sheet"><div class="cal-head"><h2>Payouts</h2><span class="hint">{{ $withdrawals->count() }} open</span></div>
@if ($withdrawals->isEmpty())<p class="cal-empty">Nobody is waiting for a payout.</p>@else
<ul class="cal-list">
@foreach ($withdrawals as $w)
@php($amount = $money((int) $w->amount_minor))
<li class="cal-row pay-row" id="payout-{{ $w->id }}">
<div class="cal-row__what"><span class="cal-row__title">{{ $amount }} to {{ $w->email }}</span>
<span class="hint">Asked {{ \Illuminate\Support\Carbon::parse($w->created_at)->diffForHumans() }}</span>
@if ($w->kind === 'closure')<span class="error">This person closes their account, so this is their last payout.</span>@endif
<span>Pay to: <code>{{ $w->payout_details }}</code></span></div>
<span class="cal-tags"><span class="badge {{ $w->status === 'requested' ? 'badge--warn' : 'badge--info' }}">{{ $w->status === 'requested' ? 'To decide' : 'To pay out' }}</span></span>
<div class="cal-row__do">
@if ($w->status === 'requested')
<form method="POST" action="{{ route('platform.wallet.review', $w->id) }}" data-confirm="Next, send {{ $amount }} from your bank to the details shown, then mark it as paid here." data-confirm-title="Approve this payout?" data-confirm-ok-label="Approve">@csrf<input type="hidden" name="action" value="approve"><button class="btn btn--sm">Approve<span class="sr-only"> {{ $amount }} for {{ $w->email }}</span></button></form>
<form method="POST" action="{{ route('platform.wallet.review', $w->id) }}" data-confirm="{{ $amount }} goes back into the wallet of {{ $w->email }} at once. This can’t be taken back." data-confirm-title="Refuse this payout?" data-confirm-ok-label="Refuse and give back" data-confirm-danger>@csrf<input type="hidden" name="action" value="reject"><button class="btn btn--secondary btn--sm">Refuse and give back<span class="sr-only"> {{ $amount }} to {{ $w->email }}</span></button></form>
@else
<form method="POST" action="{{ route('platform.wallet.review', $w->id) }}" data-confirm="Only when {{ $amount }} has left your bank account. This can’t be taken back." data-confirm-title="Is it paid?" data-confirm-ok-label="Yes, it is paid">@csrf<input type="hidden" name="action" value="paid"><button class="btn btn--sm">Mark as paid<span class="sr-only">, {{ $amount }} to {{ $w->email }}</span></button></form>
@endif
</div></li>
@endforeach
</ul>@endif
</section>
<section data-page="holds" class="sheet cal-sheet"><div class="cal-head"><h2>Security holds</h2></div>
<p class="hint">The part of a wallet that its owner can’t spend or pay out.</p>
@if ($accounts->isEmpty())<p class="cal-empty">Nobody has a wallet yet.</p>@else
<ul class="cal-list">
@foreach ($accounts as $a)
<li class="cal-row pay-row" id="wallet-{{ $a->user_id }}"><div class="cal-row__what"><a class="cal-row__title" href="#hold-{{ $a->user_id }}">{{ $a->name }}</a><span class="hint">{{ $a->email }}</span>@if ((int) $a->security_fee_minor > (int) $a->balance_minor)<span class="hint">The hold is more than the wallet has, so nothing can be spent.</span>@endif</div>
<span>{{ $money((int) $a->balance_minor) }} in the wallet, {{ (int) $a->security_fee_minor > 0 ? $money((int) $a->security_fee_minor).' held' : 'no hold' }}</span>
<div class="cal-row__do"><a class="btn btn--secondary btn--sm" href="#hold-{{ $a->user_id }}">Change hold<span class="sr-only"> of {{ $a->name }}</span></a></div></li>
@endforeach
</ul>
{{ $accounts->links() }}@endif
</section>
@foreach ($accounts as $a)
<section class="sheet cal-sheet" id="hold-{{ $a->user_id }}" data-job="Change the hold" data-job-note="{{ $a->name }}, {{ $money((int) $a->balance_minor) }} in the wallet" data-then="{{ $a->name }} can spend only what is above the hold, from now on" @if ($errors->has('fee') && old('_form') === 'hold-'.$a->user_id) data-job-open @endif>
<h2 data-job-hide>Hold of {{ $a->name }}</h2>
@include('partials.form-errors', ['form' => 'hold-'.$a->user_id])
<form method="POST" action="{{ route('platform.wallet.fee', $a->user_id) }}">@csrf @method('PUT')<input type="hidden" name="_form" value="hold-{{ $a->user_id }}">
<div class="field"><label class="label" for="fee-{{ $a->user_id }}">Money kept back</label><div class="input-affix money"><span class="affix" aria-hidden="true">₹</span><input class="input" id="fee-{{ $a->user_id }}" name="fee" inputmode="decimal" autocomplete="off" required data-miss="Write the amount, or 0 for no hold" value="{{ old('_form') === 'hold-'.$a->user_id ? old('fee') : \App\Support\Rupees::forInput((int) $a->security_fee_minor) }}" pattern="(?:(?:₹|[Rr][Ss]\.?|[Ii][Nn][Rr])\s*)?(?:[0-9]{1,6}|[1-9][0-9]{0,2}(?:,[0-9]{2,3})+)(?:\.[0-9]{1,2})?" data-wrong="Write an amount in rupees, like 500 or 1,499.50" data-warn-over="{{ intdiv((int) $a->balance_minor, 100) }}" data-warn="More than the wallet has: nothing can be spent until money is added"></div><p class="hint">0 for no hold. At most ₹1,00,000.</p></div>
<div class="form-actions"><button class="btn">Save hold</button></div></form>
</section>
@endforeach
@endsection
