@extends('layouts.app')

@section('title', 'Create plan version')

@section('content')
<main class="mx-auto max-w-4xl px-4 py-10 text-[#172321]">
    <a class="font-medium text-[#075b50] underline" href="{{ route('platform.plans.index') }}">Back to plans</a>
    <h1 class="mt-6 text-3xl font-semibold">Create plan version</h1>
    <p class="mt-2 text-[#4b5a57]">Prices are entered in minor units: paise for INR and cents for USD. Existing subscriptions retain their plan version.</p>
    @if ($errors->any())<div role="alert" class="mt-6 rounded-md bg-red-100 p-4"><p>Check the plan details.</p><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form class="mt-8 space-y-8" method="POST" action="{{ route('platform.plans.store') }}">
        @csrf
        <div class="grid gap-5 sm:grid-cols-2">
            <label class="block font-medium">Code <input class="mt-2 w-full rounded-md border p-3" name="code" value="{{ old('code') }}" required></label>
            <label class="block font-medium">Name <input class="mt-2 w-full rounded-md border p-3" name="name" value="{{ old('name') }}" required></label>
            <label class="block font-medium">Category <select class="mt-2 w-full rounded-md border p-3" name="category"><option value="ecommerce">E-commerce</option><option value="dynamic_website">Dynamic Website</option></select></label>
            <label class="block font-medium">Version <input class="mt-2 w-full rounded-md border p-3" name="version" type="number" min="1" value="{{ old('version', 1) }}" required></label>
        </div>
        <fieldset class="rounded-md border p-5"><legend class="px-2 text-xl font-semibold">Prices in minor units</legend>
            <div class="grid gap-5 sm:grid-cols-2">@foreach (['INR', 'USD'] as $currency) @foreach (['monthly', 'annual'] as $interval)
                <label class="block font-medium">{{ $currency }} {{ ucfirst($interval) }} <input class="mt-2 w-full rounded-md border p-3" name="prices[{{ $currency }}][{{ $interval }}]" type="number" min="0" value="{{ old('prices.'.$currency.'.'.$interval, 0) }}" required></label>
            @endforeach @endforeach</div>
        </fieldset>
        <fieldset class="rounded-md border p-5"><legend class="px-2 text-xl font-semibold">Feature grants</legend>
            <p class="mb-5 text-sm text-[#4b5a57]">Leave a limit empty for unlimited use. Disabled features do not use a limit.</p>
            <div class="space-y-3">@foreach ($features as $feature)
                <div class="grid items-center gap-3 border-b pb-3 sm:grid-cols-[1fr_8rem]">
                    <div><input type="hidden" name="features[{{ $loop->index }}][key]" value="{{ $feature }}"><input type="hidden" name="features[{{ $loop->index }}][enabled]" value="0">
                        <label class="flex items-center gap-3"><input type="checkbox" name="features[{{ $loop->index }}][enabled]" value="1" @checked(old('features.'.$loop->index.'.enabled'))> <span>{{ $feature }}</span></label></div>
                    <label class="text-sm">Limit <input class="mt-1 w-full rounded-md border p-2" name="features[{{ $loop->index }}][limit]" type="number" min="0" value="{{ old('features.'.$loop->index.'.limit') }}"></label>
                </div>
            @endforeach</div>
        </fieldset>
        <label class="flex items-center gap-3"><input type="checkbox" name="active" value="1" @checked(old('active'))> Activate this version</label>
        <button class="min-h-11 rounded-md bg-[#075b50] px-5 font-medium text-white" type="submit">Create plan version</button>
    </form>
</main>
@endsection
