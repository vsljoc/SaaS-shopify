{{-- Payment state as a dot and a word, with the method underneath. --}}
@php
    $payTone = ['paid' => 'pay--paid', 'failed' => 'pay--failed'][$order->payment_status] ?? '';
    $payMethod = $order->payment_method
        ? (['razorpay' => 'Razorpay', 'stripe' => 'Stripe', 'phonepe' => 'PhonePe', 'paytm' => 'Paytm'][$order->payment_method] ?? \App\Support\OrderLabels::method($order->payment_method))
        : '—';
@endphp
<div class="pay {{ $payTone }}"><b>{{ \App\Support\OrderLabels::payment($order->payment_status) }}</b>@if ($withMethod ?? true)<small>{{ $payMethod }}</small>@endif</div>
