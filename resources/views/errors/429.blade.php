{{--
    Too many requests. The login form shows its own throttled state (the limit stays exactly as
    configured: throttle:central-login); every other limited action gets the plain page.
--}}
@php
    $headers = isset($exception) && method_exists($exception, 'getHeaders') ? $exception->getHeaders() : [];
    $retry = (int) ($headers['Retry-After'] ?? 60);
    $wait = $retry <= 60 ? 'a minute' : (int) ceil($retry / 60).' minutes';
@endphp
@if (request()->routeIs('auth.login'))
    @include('auth.login', ['throttled' => true, 'wait' => $wait])
@else
    @include('errors.partials.too-many', ['wait' => $wait])
@endif
