@extends('layouts.app')

@section('title', 'Accept invitation')

@push('css')
<meta name="referrer" content="no-referrer">
@endpush

@section('content')
<main class="mx-auto max-w-xl px-4 py-12 text-[#172321]">
    <h1 class="text-3xl font-semibold">Join this workspace</h1>
    <p class="mt-3 text-[#4b5a57]">Your signed-in, verified email must match the invitation address.</p>
    <form class="mt-8" method="POST" action="{{ route('invitations.accept', ['token' => $token]) }}">
        @csrf
        <button class="min-h-11 rounded-md bg-[#075b50] px-5 font-medium text-white" type="submit">Accept invitation</button>
    </form>
</main>
@endsection
