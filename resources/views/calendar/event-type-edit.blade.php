@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', $type->title)
@section('content')
<div class="page-head">
    <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('calendar.event-types.index', ['workspace' => $workspace->id]) }}">Meeting types</a><span aria-hidden="true">/</span><span>{{ $type->title }}</span></nav>
    <div><h1>{{ $type->title }}</h1><p>Changes apply to new bookings. Meetings already booked keep the details they were booked with.</p></div>
</div>
@if ($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif
<section class="sheet cal-sheet" data-job-page="{{ $type->title }}" data-job-note="Changes apply to new bookings. Meetings already booked keep their details." data-job-edit>
    <form method="POST" action="{{ route('calendar.event-types.update', $type->id) }}" class="cal-type-form" data-cal-type-form data-dirty-guard>@csrf @method('PUT')
        @include('calendar.partials.event-type-form')
        <div class="form-actions"><button class="btn">Save</button><a class="btn btn--ghost" href="{{ route('calendar.event-types.index', ['workspace' => $workspace->id]) }}">Back</a></div>
    </form>
    @if ($upcoming)
        <p class="hint">People still have {{ $upcoming }} upcoming {{ \Illuminate\Support\Str::plural('meeting', $upcoming) }} of this type, so it can't be deleted yet. Switch "Taking bookings" off to stop new ones.</p>
    @else
    <form method="POST" action="{{ route('calendar.event-types.destroy', $type->id) }}" class="cal-delete" data-confirm-title="Delete this meeting type?" data-confirm="Delete the meeting type &quot;{{ $type->title }}&quot;? Its links stop working and it leaves your booking pages. Past meetings stay in your bookings. This cannot be undone." data-confirm-danger data-confirm-ok-label="Delete meeting type">@csrf @method('DELETE')<button class="btn btn--danger">Delete meeting type</button></form>
    @endif
    @error('type')<p class="error">{{ $message }}</p>@enderror
</section>
@endsection
