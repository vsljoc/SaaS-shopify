@extends('layouts.app')

@section('title', 'Site setup status')

@if ($tenant->status === 'provisioning')
    @push('css')
        <meta http-equiv="refresh" content="5">
    @endpush
@endif

@section('content')
    <main class="container py-5">
        <h1>{{ $tenant->store_name }}</h1>
        <p>Site address: {{ $tenant->platform_host }}</p>

        @if ($tenant->status === 'active')
            <div role="status" class="alert alert-success">Your site setup is complete.</div>
            <a class="studio-button" href="{{ route('sites.design', ['tenantId' => $tenant->id, 'template' => $template]) }}">Customize your template →</a>
        @elseif ($tenant->status === 'provisioning')
            <div role="status" class="alert alert-info">Your site is being prepared. This page updates every five seconds.</div>
        @else
            <div role="alert" class="alert alert-warning">Site setup could not finish. Contact support with reference {{ $tenant->incident_id }}.</div>
        @endif

        <a href="{{ route('dashboard') }}">Back to dashboard</a>
    </main>
@endsection
