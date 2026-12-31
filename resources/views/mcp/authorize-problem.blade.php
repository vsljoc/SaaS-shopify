{{-- An app's request that cannot be answered. The way back is a link, never automatic (McpSignInController::problem). --}}
@extends('layouts.auth')
@section('title', 'This app cannot be connected')
@section('say', 'Nothing was connected.')
@section('content')
    <h1>This app cannot be connected</h1>
    <p>{{ $problem->getMessage() }}</p>
    <p>Nothing was connected or changed.</p>
    <div class="form-actions">
        <a class="btn btn--lg" href="{{ route('mcp.index') }}">Go to Connect AI</a>
        @if ($problem->returnTo)<a class="btn btn--ghost btn--lg" href="{{ $problem->returnTo }}" rel="noreferrer">Back to {{ $place }}</a>@endif
    </div>
@endsection
