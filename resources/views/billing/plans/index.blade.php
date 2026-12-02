@extends('layouts.app')

@section('title', 'Billing plans')

@section('content')
<main class="mx-auto max-w-5xl px-4 py-10 text-[#172321]">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-3xl font-semibold">Billing plans</h1>
        <a class="rounded-md bg-[#075b50] px-5 py-3 font-medium text-white" href="{{ route('platform.plans.create') }}">Create plan version</a>
    </div>
    @if (session('status'))<p role="status" class="mt-6 rounded-md bg-green-100 p-4">{{ session('status') }}</p>@endif
    @if ($plans->isEmpty())
        <p class="mt-8 rounded-md bg-white p-6">No plans have been configured.</p>
    @else
        <div class="mt-8 overflow-x-auto rounded-md border border-[#d7dfdc] bg-white">
            <table class="w-full min-w-[600px] text-left">
                <thead><tr class="border-b border-[#d7dfdc] bg-[#f5f6f4]"><th class="p-4">Plan</th><th class="p-4">Category</th><th class="p-4">Version</th><th class="p-4">Status</th></tr></thead>
                <tbody>@foreach ($plans as $plan)
                    <tr class="border-b border-[#d7dfdc]"><td class="p-4">{{ $plan->name }} <span class="block text-sm text-[#4b5a57]">{{ $plan->code }}</span></td><td class="p-4">{{ $plan->category }}</td><td class="p-4">{{ $plan->version }}</td><td class="p-4">{{ $plan->active ? 'Active' : 'Draft' }}</td></tr>
                @endforeach</tbody>
            </table>
        </div>
    @endif
</main>
@endsection
