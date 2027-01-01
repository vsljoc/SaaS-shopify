@extends('layouts.admin', ['nav' => 'billing'])
@section('title', 'Receipt '.$invoice->number)
@section('content')
@php($money = fn (int $m) => \App\Services\Billing\WalletBilling::money($m))
<div class="page-head"><div><h1>Receipt {{ $invoice->number }}</h1><p><a class="link" href="{{ route('billing.index', ['workspace' => $workspace->id]) }}">Back to billing</a></p></div>
    <button type="button" class="btn btn--secondary" onclick="window.print()">Print</button></div>
<section class="sheet cal-sheet bill-receipt">
    <dl class="cal-dl">
        <dt>Date</dt><dd>{{ \Illuminate\Support\Carbon::parse($invoice->created_at)->toDayDateTimeString() }}</dd>
        <dt>Workspace</dt><dd>{{ $workspace->name }}</dd>
        <dt>Paid by</dt><dd>{{ $payer?->name }} ({{ $payer?->email }})</dd>
        <dt>{{ $invoice->kind === 'addon' ? 'Added to' : 'Plan' }}</dt><dd>{{ $plan?->name }} · {{ \App\Services\Billing\WalletBilling::INTERVALS[$invoice->interval] ?? $invoice->interval }}</dd>
        <dt>Period</dt><dd>{{ \Illuminate\Support\Carbon::parse($invoice->period_starts_at)->toFormattedDateString() }} – {{ \Illuminate\Support\Carbon::parse($invoice->period_ends_at)->toFormattedDateString() }}</dd>
        @foreach (json_decode($invoice->lines ?? '[]', true) as $line)<dt>{{ $line['quantity'] > 1 ? $line['quantity'].' × ' : '' }}{{ $line['name'] }}</dt><dd>{{ $money((int) $line['amount']) }}</dd>@endforeach
        @if ($invoice->credit_minor > 0)<dt>Unused time returned</dt><dd>{{ $money((int) $invoice->credit_minor) }}, to the wallet before this payment</dd>@endif
        <dt>Paid</dt><dd><strong>{{ $money((int) $invoice->amount_minor) }}</strong> from the wallet</dd>
    </dl>
</section>
@endsection
