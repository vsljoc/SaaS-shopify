@extends('layouts.app')

@section('title', 'Verify your email')

@section('content')
<main class="min-h-screen bg-[#f5f6f4] px-4 py-16 text-[#172321]">
    <div class="mx-auto max-w-xl rounded-lg bg-white p-8">
        <h1 class="text-3xl font-semibold">Verify your email</h1>
        @if (auth()->user()->hasVerifiedEmail())
            <p class="mt-4">Your email is verified. You can create a site now.</p>
            <a class="mt-6 inline-block text-[#075b50] underline" href="{{ route('dashboard') }}">Go to my sites</a>
        @else
            <p class="mt-4">We sent a verification link to <strong>{{ auth()->user()->email }}</strong>. Open the email and click its link to unlock site creation.</p><p class="mt-3 text-sm text-[#4b5a57]">You are signed in, but your account is waiting for email verification. If you are testing locally, check the configured mail inbox or the local mail log. After clicking the link, return to My sites.</p>
            @if (session('status')) <p role="status" class="mt-4 text-green-900">{{ session('status') }}</p> @endif
            <form class="mt-6" method="POST" action="{{ route('verification.send') }}">
                @csrf
                <button class="min-h-11 rounded-md bg-[#075b50] px-5 font-medium text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1759a8]" type="submit">Resend verification link</button>
            </form>
            @if(app()->environment('local') && config('mail.default') === 'log')<div class="mt-6 rounded-lg bg-[#eaf4f1] p-5"><p class="font-semibold">Local testing</p><p class="mt-2 text-sm">This app writes email to the local log. You can continue testing without opening an inbox.</p><form method="POST" action="{{ route('verification.local') }}" class="mt-4">@csrf<button type="submit" class="studio-button">Verify for local testing →</button></form></div>@endif
            <form class="mt-4" method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="text-[#075b50] underline">Use another email address</button></form>
        @endif
    </div>
</main>
@endsection
