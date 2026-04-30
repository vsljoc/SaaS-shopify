@extends('layouts.app')

@section('content')
<div>
   @if (auth()->check())
        <h1>Welcome back, {{ auth()->user()->name }}!</h1>
        <p>You are logged in as a {{ auth()->user()->role }}.</p>
       
    @else
        <p>Welcome to our platform! Please <a href="{{ route('auth.login') }}" class="text-blue-500">log in</a> or <a href="{{ route('auth.register') }}" class="text-blue-500">register</a> to get started.</p>
    @endif
</div>
@endsection