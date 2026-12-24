@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', $type->title)
@section('content')
<div class="page-head">
    <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('calendar.event-types.index', ['workspace' => $workspace->id]) }}">Meeting types</a><span aria-hidden="true">/</span><span>{{ $type->title }}</span></nav>
    <div><h1>{{ $type->title }}</h1><p>Changes apply to new bookings. Meetings already booked keep the details they were booked with.</p></div>
</div>
@if ($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif
<section class="sheet cal-sheet">
    <form method="POST" action="{{ route('calendar.event-types.update', $type->id) }}" class="cal-type-form" data-cal-type-form data-dirty-guard>@csrf @method('PUT')
        @include('calendar.partials.event-type-form')
        <div class="form-actions"><button class="btn">Save</button><a class="btn btn--ghost" href="{{ route('calendar.event-types.index', ['workspace' => $workspace->id]) }}">Back</a></div>
    </form>
</section>
@endsection
