{{-- Cart and checkout: a quiet page with the way to the payment on top. Sections: title, step (cart, account), content. --}}
@php($steps = ['cart' => 'Cart', 'account' => 'Your account', 'pay' => 'Payment'])
@php($at = array_search(trim($__env->yieldContent('step')), array_keys($steps), true))
<!doctype html>
<html lang="en">
<head>
@include('partials.head')
<meta name="robots" content="noindex">
@vite('resources/js/sales.js')
</head>
<body class="pub sale buy">
<a class="skip-link" href="#main">Skip to content</a>
<header class="pub-header"><div class="wrap">
    <a class="wordmark" href="{{ url('/') }}" aria-label="{{ config('platform.name') }} home">{{ config('platform.name') }}<i>.</i></a>
    <ol class="buy-steps" aria-label="Steps">@foreach (array_values($steps) as $i => $step)<li @class(['is-done' => $i < $at]) @if ($i === $at) aria-current="step" @endif>@if ($i < $at)<x-icon name="check" /><a href="{{ url('/cart') }}">{{ $step }}</a>@else{{ $step }}@endif</li>@endforeach</ol>
    @guest<a class="buy-login" href="{{ route('login') }}">Log in</a>@else<a class="buy-login" href="{{ route('dashboard') }}">Your sites</a>@endguest
</div></header>
<main id="main" class="wrap buy-main">@yield('content')</main>
<footer class="wrap buy-foot">@foreach (app(\App\Services\Company::class)->pages() as $slug => $label)<a href="{{ url($slug) }}">{{ $label }}</a>@endforeach<span>© {{ now()->year }} {{ config('platform.name') }} · Prices in rupees</span></footer>
</body>
</html>
