{{-- Unavailable: maintenance mode (php artisan down) or a service that is not answering. --}}
@extends('layouts.state')

@php
    $onPlatform = in_array(request()->getHost(), (array) config('tenancy.central_domains'), true);
    $again = request()->isMethod('GET') ? request()->fullUrl() : url('/');
@endphp

@section('title', 'Back in a few minutes')
@section('code', '503')
@section('heading', 'Back in a few minutes')

@section('content')
    @if ($onPlatform)
        <p>{{ config('platform.name') }} is being updated. Try again in a few minutes.</p>
    @else
        <p>This site is being updated. Try again in a few minutes.</p>
    @endif
@endsection

@section('actions')
    <a class="btn" href="{{ $again }}">Try again</a>
@endsection
