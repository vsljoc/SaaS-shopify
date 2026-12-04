{{-- Order status badge for the merchant: waiting on you (amber), moving (blue), done (grey with a green dot), cancelled (red). --}}
@php
    $tone = [
        'pending' => 'badge--warn', 'confirmed' => 'badge--warn',
        'processing' => 'badge--info', 'shipped' => 'badge--info', 'out_for_delivery' => 'badge--info',
        'delivered' => 'badge--done', 'cancelled' => 'badge--bad',
    ][$status] ?? '';
@endphp
<span class="badge {{ $tone }}">{{ \App\Support\OrderLabels::status($status) }}</span>
