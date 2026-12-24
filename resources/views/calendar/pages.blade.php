@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', 'Booking pages')
@section('content')
<div class="page-head"><div><h1>Calendar &amp; bookings</h1><p>A booking page is the public link you share. It lists the meeting types you choose.</p></div></div>
@include('calendar.partials.nav', ['tab' => 'pages'])

@foreach ($pages as $p)
<section class="sheet cal-sheet">
    <div class="cal-head">
        <h2>{{ $p->title }}</h2>
        <span @class(['badge', 'badge--ok' => $p->is_active])>{{ $p->is_active ? 'Live' : 'Off' }}</span>
    </div>
    @if ($p->is_active)<p class="cal-wrap">Share: <a class="link" href="{{ route('book.page', $p->slug) }}" target="_blank" rel="noopener">{{ route('book.page', $p->slug) }}</a></p>@endif
    <details class="cal-more">
        <summary>Edit page</summary>
        <form method="POST" action="{{ route('calendar.pages.update', ['page' => $p->id, 'workspace' => $workspace->id]) }}">@csrf @method('PUT')
            @include('calendar.partials.page-form', ['page' => $p, 'prefix' => 'p'.$p->id])
            <div class="form-actions"><button class="btn">Save page</button></div>
        </form>
    </details>
</section>
@endforeach

<section class="sheet cal-sheet">
    <h2>{{ $pages->isEmpty() ? 'Create your booking page' : 'New booking page' }}</h2>
    @if ($types->isEmpty())
        <p class="hint">Create a <a class="link" href="{{ route('calendar.event-types.index', ['workspace' => $workspace->id]) }}">meeting type</a> first.</p>
    @else
    <form method="POST" action="{{ route('calendar.pages.store', ['workspace' => $workspace->id]) }}">@csrf
        @include('calendar.partials.page-form', ['page' => new \App\Models\Calendar\BookingPage, 'prefix' => 'new'])
        <div class="form-actions"><button class="btn">Create page</button></div>
    </form>
    @endif
</section>
@endsection
