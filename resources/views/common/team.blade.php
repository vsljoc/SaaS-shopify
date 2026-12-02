@extends('layouts.app')

@section('title', 'Invite a team member')

@section('content')
<main class="mx-auto max-w-2xl px-4 py-10 text-[#172321]">
    <a class="font-medium text-[#075b50] underline" href="{{ route('dashboard') }}">Back to sites</a>
    <h1 class="mt-6 text-3xl font-semibold">Invite to {{ $site->store_name }}</h1>
    <p class="mt-2 text-[#4b5a57]">The invitation goes to this email address and expires in seven days. The recipient must sign in and verify that address.</p>

    @if (session('status'))
        <p role="status" class="mt-6 rounded-md bg-green-100 p-4 text-green-900">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div role="alert" class="mt-6 rounded-md bg-red-100 p-4 text-red-900">
            <p>Check the invitation details.</p>
            <ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form class="mt-8 space-y-5" method="POST" action="{{ route('sites.invitations.store', ['tenantId' => $site->id]) }}">
        @csrf
        <div>
            <label class="block font-medium" for="invite-email">Email address</label>
            <input class="mt-2 w-full rounded-md border border-[#6d7976] p-3" id="invite-email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email">
        </div>
        <div>
            <label class="block font-medium" for="invite-role">Workspace role</label>
            <select class="mt-2 w-full rounded-md border border-[#6d7976] p-3" id="invite-role" name="role">
                <option value="staff">Staff — site visibility</option>
                <option value="admin">Admin — site management</option>
            </select>
        </div>
        <button class="min-h-11 rounded-md bg-[#075b50] px-5 font-medium text-white" type="submit">Send invitation</button>
    </form>

    <section class="mt-12 border-t border-[#d7dfdc] pt-8" aria-labelledby="members-heading">
        <h2 id="members-heading" class="text-xl font-semibold">Current members</h2>
        <ul class="mt-4 divide-y divide-[#d7dfdc] rounded-md border border-[#d7dfdc] bg-white">
            @foreach ($members as $member)
                <li class="flex flex-wrap items-center justify-between gap-3 p-4">
                    <div>
                        <p class="font-medium">{{ $member->name }} <span class="text-sm font-normal text-[#4b5a57]">({{ ucfirst($member->role) }})</span></p>
                        <p class="break-all text-sm text-[#4b5a57]">{{ $member->email }}</p>
                    </div>
                    @if ($member->role !== 'owner')
                        <form method="POST" action="{{ route('sites.team.remove', ['tenantId' => $site->id, 'memberId' => $member->id]) }}">
                            @csrf
                            <button class="min-h-11 rounded-md border border-red-700 px-4 font-medium text-red-800" type="submit" aria-label="Remove {{ $member->name }}">Remove</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
</main>
@endsection
