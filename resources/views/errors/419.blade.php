{{-- Page expired: the form's CSRF token no longer matches the session. --}}
@extends('layouts.state')

@php
    $onPlatform = in_array(request()->getHost(), (array) config('tenancy.central_domains'), true);
    $referer = request()->headers->get('referer');
    $back = is_string($referer) && parse_url($referer, PHP_URL_HOST) === request()->getHost() ? $referer : url('/');
    $minutes = max(1, (int) config('session.lifetime', 120));
    $idle = $minutes % 60 === 0 ? ($minutes / 60 === 1 ? 'an hour' : ($minutes / 60).' hours') : $minutes.' minutes';
@endphp

@section('title', 'Page expired')
@section('code', '419')
@section('heading', 'This page expired')

@section('content')
    <p>Forms stop working after {{ $idle }} without activity, to keep your account safe. Go back, reload the page and send it again.</p>
@endsection

@section('actions')
    <a class="btn" href="{{ $back }}">Go back and reload</a>
    @if ($onPlatform)
        <a class="btn btn--secondary" href="{{ route('sites.index') }}">Your sites</a>
    @else
        <a class="btn btn--secondary" href="{{ url('/') }}">Home page</a>
    @endif
@endsection
