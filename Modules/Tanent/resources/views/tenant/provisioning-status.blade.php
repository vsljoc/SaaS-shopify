{{--
    Site setup status (sites.provisioning). Statuses from ProvisionTenant: provisioning (page
    refreshes every 5 seconds), active (open the editor with the chosen template), anything else is
    shown as provisioning_failed with the incident reference only, never the exception.
    The database, its tables and the address are made in one transaction, so those three steps
    are shown together: there is no per-step progress to report.
--}}
@php
    $status = $tenant->status;
    $isStore = $tenant->site_type === 'ecommerce';
    $noun = $isStore ? 'store' : 'website';
    $host = $tenant->platform_host;
    $templateName = $manifest['name'] ?? null;
    $tables = $isStore ? ['Adding the store tables', 'Store tables added', 'Products, carts, orders and customer accounts']
                       : ['Adding the website tables', 'Website tables added', 'Projects, settings and visitor accounts'];
    $steps = match ($status) {
        'active' => [
            ['is-done', 'done', 'Name and address reserved', $host.' is held for this '.$noun],
            ['is-done', 'done', 'Database created', 'A schema of its own, apart from every other site'],
            ['is-done', 'done', $tables[1], $tables[2]],
            ['is-done', 'done', 'Address connected', $host.' points to this '.$noun],
            ['is-done', 'done', 'Ready to design', $templateName ? 'The editor opens with '.$templateName : 'The editor is ready'],
        ],
        'provisioning' => [
            ['is-done', 'done', 'Name and address reserved', $host.' is held for this '.$noun],
            ['is-now', 'in progress', 'Creating its database', 'A schema of its own, apart from every other site'],
            ['is-now', 'in progress', $tables[0], $tables[2]],
            ['is-now', 'in progress', 'Connecting the address', 'So '.$host.' points to this '.$noun],
            ['', 'not started', 'Ready to design', $templateName ? 'The editor opens with '.$templateName : 'The editor opens next'],
        ],
        default => [
            ['is-done', 'done', 'Name and address reserved', $host.' stays held for this '.$noun],
            ['is-failed', 'failed', 'Database not created', 'Stopped and rolled back'],
            ['is-failed', 'failed', str_replace(' added', ' not added', $tables[1]), 'Rolled back with the database'],
            ['is-failed', 'failed', 'Address not connected', 'Rolled back with the database'],
            ['', 'not started', 'Ready to design', 'Waiting on the steps above'],
        ],
    };
@endphp
@extends('layouts.wizard', ['step' => $status === 'active' ? 3 : 2])

@if ($status === 'provisioning')
    @push('head')
        <meta http-equiv="refresh" content="5">
    @endpush
@endif

@section('title', match ($status) { 'active' => $tenant->store_name.' is ready', 'provisioning' => 'Setting up '.$tenant->store_name, default => 'Setup could not finish' })

@section('content')
    @if ($status === 'active')
        <h1>{{ $tenant->store_name }} is ready</h1>
        <p class="lead">Your {{ $noun }} has its own database and address. It stays private until you publish, so take your time.</p>
        <div class="alert alert--ok setup__alert" role="status"><x-icon name="check" /><span><strong>Your site setup is complete.</strong> @tool('design') Next, choose colours, add your logo and write the words for your home page. @endtool </span></div>
        <div class="form-actions">
            @tool('design')
                <a class="btn btn--action btn--lg" href="{{ route('sites.design', ['tenantId' => $tenant->id, 'template' => $template]) }}">{{ $templateName ? 'Customise '.$templateName : 'Open the editor' }}</a>
            @endtool
            <a class="btn btn--ghost btn--lg" href="{{ route('dashboard') }}">Back to your sites</a>
        </div>
    @elseif ($status === 'provisioning')
        <h1>Setting up {{ $tenant->store_name }}</h1>
        <p class="lead">Your {{ $noun }}’s address is reserved. We are building its own database, which usually takes under a minute.</p>
        <div class="alert setup__alert" role="status"><x-icon name="info" /><span><strong>Your site is being prepared.</strong> This page checks again every 5 seconds. You can leave it: {{ $tenant->store_name }} shows in your sites as soon as it is ready.</span></div>
    @else
        <h1>{{ $tenant->store_name }} couldn’t be set up</h1>
        <p class="lead">Building its database stopped part way, so everything after the reservation was rolled back. Nothing is half-built.</p>
        <div class="alert alert--bad setup__alert" role="alert"><x-icon name="alert" /><span><strong>Site setup could not finish.</strong>
            @if ($tenant->incident_id)
                Send this reference to {{ config('platform.name') }} support so we can look into it: <span class="setup__ref">{{ $tenant->incident_id }}</span>
            @else
                Contact {{ config('platform.name') }} support so we can look into it.
            @endif
        </span></div>
    @endif

    <section class="wizard__card setup" aria-labelledby="setup-title">
        <div>
            <h2 id="setup-title">Setup</h2>
            <ol class="timeline setup__steps">
                @foreach ($steps as [$class, $state, $title, $text])
                    <li @if ($class) class="{{ $class }}" @endif><div><strong>{{ $title }}<span class="sr-only">, {{ $state }}</span></strong><span>{{ $text }}</span></div></li>
                @endforeach
            </ol>
            @if ($status === 'provisioning')
                <p class="setup__note">The database, its tables and the address are made in one go. If anything fails, nothing is left half-built.</p>
            @elseif ($status !== 'active')
                <p class="setup__note">The address stays reserved for {{ $tenant->store_name }} while support looks into it. Meanwhile you can create another site at a different address.</p>
            @endif
        </div>
        <div class="setup__site">
            @if ($manifest)
                <div class="setup__shot"><img src="{{ asset($manifest['thumbnail']) }}" alt="{{ $templateName }} template home page" width="640" height="440"></div>
            @endif
            <dl class="dl">
                <dt>Name</dt><dd>{{ $tenant->store_name }}</dd>
                <dt>Address</dt><dd>{{ $host }}</dd>
                <dt>Kind</dt><dd>{{ $isStore ? 'Online store' : 'Business website' }}</dd>
                <dt>Template</dt><dd>@if ($templateName){{ $templateName }}@else<span class="muted">—</span>@endif</dd>
                <dt>Started</dt><dd>@if ($tenant->created_at)<span class="num">{{ $tenant->created_at->format('j F Y, H:i T') }}</span>@else<span class="muted">—</span>@endif</dd>
            </dl>
        </div>
    </section>

    @if ($status === 'provisioning')
        <div class="form-actions"><a class="btn btn--secondary" href="{{ route('dashboard') }}">Back to your sites</a></div>
    @elseif ($status !== 'active')
        <div class="form-actions">
            <a class="btn btn--lg" href="{{ route('dashboard') }}">Back to your sites</a>
            @if (app(\App\Services\ToolSwitches::class)->on($isStore ? 'new.store' : 'new.website'))
                <a class="btn btn--secondary btn--lg" href="{{ route($isStore ? 'makecommerce' : 'makewebsite') }}">Create another site</a>
            @endif
        </div>
    @endif
@endsection
