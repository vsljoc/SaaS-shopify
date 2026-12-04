{{--
    Saved addresses (design/notes/ACCOUNT.md §3). Designs: design/pages/store-account-addresses.html,
    store-account-addresses--empty.html. Needs $customer, $addresses (CustomerAddress, default first)
    and $max (the most a shopper can keep). Delete asks first in a popover dialog; browsers without
    popovers show the question inline.
--}}
@extends('layouts.storefront')
@use('Illuminate\Support\Str')

@php
    $count = $addresses->count();
    $max = (int) ($max ?? 20);
    $full = $count >= $max;
@endphp

@section('title', 'Your addresses')

@section('content')
<div class="sf-page">
    <div class="wrap">
        <h1 class="sf-page__title display">Your addresses</h1>
        <div class="sf-account">
            @include('storefront.partials.account-nav', ['current' => 'addresses'])
            <div class="sfc-stack">
                @if (session('status'))<p class="sf-alert sf-alert--ok" role="status">{{ session('status') }}</p>@endif
                @if ($errors->any())<p class="sf-alert sf-alert--bad" role="alert">{{ $errors->first() }}</p>@endif

                @if ($addresses->isEmpty())
                    <div class="sf-empty sfc-empty">
                        <h2>No saved addresses yet</h2>
                        <p>Save the places you send parcels to, like home, work or family, and pick one at checkout instead of typing it again.</p>
                        <a class="sf-btn sfc-empty-action" href="{{ route('storefront.addresses.create') }}">Add an address</a>
                    </div>
                @else
                    <div class="sfc-addr-bar">
                        @if ($full)
                            <p class="sfc-fine">You have saved {{ $max }} addresses, the most you can keep. Delete one you no longer use to add another.</p>
                        @else
                            <p class="sfc-fine">{{ $count }} of {{ $max }} saved. Your default is filled in at checkout, and you can pick any other there.</p>
                            <a class="sf-btn" href="{{ route('storefront.addresses.create') }}">Add an address</a>
                        @endif
                    </div>

                    <ul class="sfc-addrs" role="list">
                        @foreach ($addresses as $saved)
                            @php
                                $label = $saved->labelText();
                                $titleId = 'addr-'.$saved->id;
                                $popId = 'delete-'.$saved->id;
                            @endphp
                            <li>
                                <article class="sf-panel sfc-addr {{ $saved->is_default ? 'sfc-addr--default' : '' }}" aria-labelledby="{{ $titleId }}">
                                    <div class="sfc-addr__head">
                                        <h2 id="{{ $titleId }}">{{ $label }}</h2>
                                        @if ($saved->is_default)<span class="sf-status">Default</span>@endif
                                    </div>
                                    <div class="sfc-addr__body">
                                        @if (filled($saved->name))<p class="sfc-addr__name">{{ $saved->name }}</p>@endif
                                        <address class="sfc-address">{{ $saved->line_1 }}@if (filled($saved->line_2))<br>{{ $saved->line_2 }}@endif<br>{{ $saved->city }}, {{ $saved->state }} {{ $saved->postal_code }}</address>
                                        @if (filled($saved->phone))<p class="sfc-addr__phone"><span class="sr-only">Phone </span>{{ $saved->phone }}</p>@endif
                                    </div>
                                    <div class="sfc-addr__actions">
                                        <a class="sfc-textbtn" href="{{ route('storefront.addresses.edit', $saved->id) }}">Edit<span class="sr-only"> {{ $label }}</span></a>
                                        @unless ($saved->is_default)
                                            <form method="POST" action="{{ route('storefront.addresses.default', $saved->id) }}">
                                                @csrf
                                                <button class="sfc-textbtn" type="submit">Make default<span class="sr-only">: {{ $label }}</span></button>
                                            </form>
                                        @endunless
                                        <button class="sfc-textbtn sfc-textbtn--bad" type="button" popovertarget="{{ $popId }}">Delete<span class="sr-only"> {{ $label }}</span></button>
                                        <div class="sfc-pop" id="{{ $popId }}" popover role="dialog" aria-labelledby="{{ $popId }}-title">
                                            <h3 id="{{ $popId }}-title">Delete “{{ $label }}”?</h3>
                                            <p>{{ Str::limit($saved->line_1, 60) }}, {{ $saved->city }} is removed from your saved addresses. Orders already sent there keep their delivery details.</p>
                                            @if ($saved->is_default && $count > 1)<p>The address you saved or changed most recently becomes your default.</p>@endif
                                            <div class="sfc-pop__actions">
                                                <form method="POST" action="{{ route('storefront.addresses.destroy', $saved->id) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="sf-btn sfc-btn-bad" type="submit">Delete address</button>
                                                </form>
                                                <button class="sf-btn sf-btn--ghost" type="button" popovertarget="{{ $popId }}" popovertargetaction="hide">Keep it</button>
                                            </div>
                                        </div>
                                    </div>
                                </article>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
