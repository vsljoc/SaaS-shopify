@extends('layouts.app')

@section('title', 'My sites')

@section('content')
<main class="min-h-screen bg-[#f5f6f4] text-[#172321]">
    <div class="mx-auto max-w-5xl px-4 py-8 sm:px-6 sm:py-12">
        <header class="flex flex-wrap items-start justify-between gap-4 border-b border-[#d7dfdc] pb-6">
            <div>
                <h1 class="text-3xl font-semibold tracking-tight">My sites</h1>
                <p class="mt-2 text-[#4b5a57]">Welcome back, {{ auth()->user()->name }}. Choose a site or start a new one.</p>
            </div>
            <div class="flex items-center gap-4"><a class="font-medium text-[#075b50] underline" href="{{ route('settings.edit') }}">Profile & settings</a><form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="min-h-11 rounded-md border border-[#6d7976] px-4 font-medium hover:bg-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1759a8]" type="submit">Log out</button>
            </form></div>
        </header>

        @can('provision-tenant')
            <nav class="mt-8 flex flex-wrap gap-3" aria-label="Create a site">
                <a class="inline-flex min-h-11 items-center rounded-md bg-[#075b50] px-5 font-medium text-white hover:bg-[#06483f] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1759a8]" href="{{ route('makecommerce') }}">Create E-commerce site</a>
                <a class="inline-flex min-h-11 items-center rounded-md border border-[#075b50] px-5 font-medium text-[#075b50] hover:bg-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1759a8]" href="{{ route('makewebsite') }}">Create Dynamic Website</a>
            </nav>
        @endcan

        <section class="mt-10" aria-labelledby="sites-heading">
            <h2 id="sites-heading" class="text-xl font-semibold">Sites in your workspaces</h2>
            @if ($sites->isEmpty())
                <div class="mt-4 rounded-xl bg-white p-8"><h3 class="text-2xl font-semibold">Your first site starts here.</h3><p class="mt-3 max-w-xl text-[#4b5a57]">Pick a storefront to showcase products, or a business website for services and projects. You’ll choose a template and customize it after setup.</p>@can('provision-tenant')<div class="mt-6 flex flex-wrap gap-3"><a class="studio-button" href="{{ route('makecommerce') }}">Create a storefront →</a><a class="studio-button secondary" href="{{ route('makewebsite') }}">Create a website →</a></div>@else<p class="mt-4 text-sm">This account can view sites shared with it. Ask the owner to invite you to a workspace.</p>@endcan</div>
            @else
                <ul class="mt-4 divide-y divide-[#d7dfdc] overflow-hidden rounded-lg bg-white">
                    @foreach ($sites as $site)
                        <li class="flex flex-wrap items-center justify-between gap-4 p-5">
                            <div class="min-w-0">
                                <h3 class="break-words text-lg font-semibold">{{ $site->store_name ?: ($site->slug ?: $site->id) }}</h3>
                                <p class="mt-1 break-all text-sm text-[#4b5a57]">{{ $site->platform_host ?: 'Domain pending' }}</p>
                                <p class="mt-1 text-sm text-[#4b5a57]">{{ match ($site->site_type) { 'ecommerce' => 'E-commerce', 'dynamic_website' => 'Dynamic Website', default => 'Legacy site' } }}</p>
                            </div>
                            <div class="flex items-center gap-4">
                                <span class="rounded-md px-3 py-2 text-sm font-medium {{ $site->status === 'active' ? 'bg-green-100 text-green-900' : ($site->status === 'provisioning' ? 'bg-blue-100 text-blue-900' : 'bg-amber-100 text-amber-900') }}">{{ match ($site->status) { 'active' => 'Ready', 'provisioning' => 'Setting up', 'provisioning_failed' => 'Setup failed', default => 'Needs review' } }}</span>
                                @if ($site->slug && $site->status)
                                    <a class="font-medium text-[#075b50] underline underline-offset-4 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1759a8]" href="{{ route('sites.provisioning', ['tenantId' => $site->id]) }}">View status</a>
                                @endif
                                @can('invite', $site)
                                    <a class="font-medium text-[#075b50] underline underline-offset-4" href="{{ route('sites.team', ['tenantId' => $site->id]) }}">Invite team</a>
                                @endcan
                                @can('manage', $site)
                                    <a class="font-medium text-[#075b50] underline underline-offset-4" href="{{ route('sites.design', ['tenantId' => $site->id]) }}">Design & publish</a>
                                    @if($site->site_type === 'ecommerce' && $site->status === 'active')
                                        <a class="font-medium text-[#075b50] underline underline-offset-4" href="{{ route('admin.orders.index', ['tenantId' => $site->id]) }}">Orders</a>
                                    @endif
                                @endcan
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</main>
@endsection
