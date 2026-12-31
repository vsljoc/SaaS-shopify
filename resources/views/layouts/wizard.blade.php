{{--
    Onboarding wizard: new site form and its setup status.

    @extends('layouts.wizard', ['step' => 2])   // 0 account, 1 email, 2 name/template/address, 3 design
    Sections: title, content. @push('head') for extras such as the status page's refresh.
--}}
@php
    $step = (int) ($step ?? 2);
    $steps = ['Account created', 'Email confirmed', 'Name, template and address', 'Design and publish'];
@endphp
<!doctype html>
<html lang="en">
<head>
@include('partials.head')
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<div class="wizard">
    <header class="wizard__top">
        @include('partials.ai-balance')
        <a class="wordmark" href="{{ route('dashboard') }}" aria-label="{{ config('platform.name') }}, your sites">{{ config('platform.name') }}<i>.</i></a>
        <a class="btn btn--ghost" href="{{ route('sites.index') }}"><x-icon name="arrow-left" />Your sites</a>
    </header>
    <ol class="wizard__steps" aria-label="Getting started">
        @foreach ($steps as $i => $name)
            <li @class(['is-done' => $i < $step, 'is-now' => $i === $step]) @if ($i === $step) aria-current="step" @endif><span class="sr-only">{{ $name }}{{ $i < $step ? ', done' : ($i === $step ? ', current' : '') }}</span></li>
        @endforeach
    </ol>
    <main class="wizard__body" id="main">
        @yield('content')
    </main>
</div>
@stack('scripts')
</body>
</html>
