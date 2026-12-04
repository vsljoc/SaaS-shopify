{{-- Server error. Never shows the exception; it is in the log. --}}
@extends('layouts.state')

@php
    $onPlatform = in_array(request()->getHost(), (array) config('tenancy.central_domains'), true);
    $again = request()->isMethod('GET') ? request()->fullUrl() : url('/');
@endphp

@section('title', 'Something went wrong')
@section('code', '500')
@section('heading', 'Something went wrong')

@section('content')
    <p>This one is on our side and it has been logged. Try again in a moment.</p>
@endsection

@section('actions')
    <a class="btn" href="{{ $again }}">Try again</a>
    @if ($onPlatform)
        <a class="btn btn--secondary" href="{{ url('/') }}">{{ config('platform.name') }} home</a>
    @endif
@endsection
