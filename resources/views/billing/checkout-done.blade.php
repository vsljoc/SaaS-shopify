@extends('layouts.pay')
@use('App\Support\Money')
@use('Illuminate\Support\Carbon')
@section('title', 'Paid')
@section('back')<a class="pay-back" href="{{ route('billing.index', ['workspace' => $workspace->id]) }}">Billing</a>@endsection
@section('content')
@php($paid = (int) $invoice->amount_minor - (int) $invoice->credit_minor)
<section class="co-done">
    <span class="co-done__mark"><x-icon name="check" /></span>
    <h1>{{ $invoice->kind === 'addon' ? 'Your add-ons are on' : $plan.' is on' }}</h1>
    <p>For everything you make here, from now on.@if ($sub) {{ $sub->auto_renew ? 'It renews on' : 'It ends on' }} {{ Carbon::parse($sub->period_ends_at)->format('j M Y') }}.@endif</p>
    <ul role="list" class="co-lines">
        @foreach ($lines as $line)<li><span>{{ $line['quantity'] > 1 ? $line['quantity'].' × ' : '' }}{{ $line['name'] }}</span><b>{{ Money::format($line['amount']) }}</b></li>@endforeach
        @if ($invoice->credit_minor > 0)<li class="is-less"><span>Unused time of your old plan</span><b>−{{ Money::format($invoice->credit_minor) }}</b></li>@endif
    </ul>
    <p class="co-total"><span>{{ $paid < 0 ? 'Back in your wallet' : 'Paid' }}</span><b>{{ Money::format(abs($paid)) }}</b></p>
    @if ($services)<p class="co-alert co-alert--info">We do the setup by hand and write to you soon at the email address of your account.</p>@endif
    <div class="co-done__next"><a class="btn btn--lg" href="{{ route('dashboard') }}">Go to your site</a><a class="btn btn--secondary btn--lg" href="{{ route('billing.invoice', $invoice->id) }}">Receipt</a></div>
</section>
@endsection
