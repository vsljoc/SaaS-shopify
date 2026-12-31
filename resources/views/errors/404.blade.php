{{-- Not found. Also what Studio answers for a site or invitation the signed-in account may not see. --}}
@extends('layouts.state')

@php($onPlatform = in_array(request()->getHost(), (array) config('tenancy.central_domains'), true))

@section('title', 'Page not found')
@section('code', '404')
@section('heading', $onPlatform ? 'We can’t find that page' : 'This page isn’t here')

@section('content')
    @if ($onPlatform)
        <p>The link may be old or mistyped. You also see this for a site you don’t have access to.</p>
    @else
        <p>The link may be old or mistyped, or the page has moved.</p>
    @endif
@endsection

@section('actions')
    @if ($onPlatform)
        <a class="btn" href="{{ route('sites.index') }}">Go to your sites</a>
        <a class="btn btn--secondary" href="{{ url('/') }}">{{ config('platform.name') }} home</a>
    @else
        <a class="btn" href="{{ url('/') }}">Go to the home page</a>
    @endif
@endsection
