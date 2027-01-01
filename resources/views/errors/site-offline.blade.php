{{-- A site the platform took offline (SiteLifecycle::suspend). The reason is for its owner only. --}}
@extends('layouts.state')
@section('title', 'Not available')
@section('code', '503')
@section('heading', 'This site is not available')
@section('content')
    <p>It may come back later. If it is yours, sign in to {{ config('platform.name') }} to see why.</p>
@endsection
@section('actions')
@endsection
