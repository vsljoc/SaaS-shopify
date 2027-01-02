@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', 'Booking pages')
@section('content')
<div class="page-head"><div><h1>Calendar &amp; bookings</h1><p>A booking page is the public link you share. It lists the meeting types you choose.</p></div><a class="btn" href="#new-page">New booking page</a></div>
@include('calendar.partials.nav', ['tab' => 'pages'])

@foreach ($pages as $p)
<section class="sheet cal-sheet">
    <div class="cal-head">
        <h2>{{ $p->title }}</h2>
        <span @class(['badge', 'badge--ok' => $p->is_active])>{{ $p->is_active ? 'Live' : 'Off' }}</span>
    </div>
    @if ($p->is_active)<p class="cal-wrap">Share: <a class="link" href="{{ \App\Services\Calendar\OwnAddress::link($p, 'book.page', $p->slug) }}" target="_blank" rel="noopener">{{ \App\Services\Calendar\OwnAddress::link($p, 'book.page', $p->slug) }}</a></p>@endif
    <p class="hint">Hours: {{ $p->schedule?->name ?? 'as set on each meeting type' }}@if ($p->schedule) ({{ $p->schedule->timezone }})@endif · {{ isset($shownOn[$p->id]) ? 'On '.$shownOn[$p->id]->pluck('store_name')->implode(', ') : 'Not on a website yet' }}</p>
    @if ($p->chat_deployment_id && ($bot = $chatbots->firstWhere('id', $p->chat_deployment_id)))<p class="hint">Chatbot: {{ $bot->name }}{{ $bot->enabled && $bot->verified_at ? '' : ' (off, so visitors do not see it)' }}</p>@endif
    <div class="cal-hook__actions"><a class="btn btn--secondary" href="#page-{{ $p->id }}">Edit page</a><a class="btn btn--secondary" href="#share-{{ $p->id }}">Share &amp; embed</a></div>
    @include('calendar.partials.page-share', ['page' => $p])
    <div id="page-{{ $p->id }}" data-job="{{ $p->title }}" data-job-note="People see your changes at once" data-job-edit @if ($errors->any() && old('_page') === (string) $p->id) data-job-open @endif>
        <form method="POST" action="{{ route('calendar.pages.update', ['page' => $p->id, 'workspace' => $workspace->id]) }}" enctype="multipart/form-data">@csrf @method('PUT')
            @include('calendar.partials.page-form', ['page' => $p, 'prefix' => 'p'.$p->id])
            <div class="form-actions"><button class="btn">Save page</button></div>
        </form>
        <form method="POST" action="{{ route('calendar.pages.destroy', $p->id) }}" class="cal-delete" data-confirm-title="Delete this booking page?" data-confirm="Delete the booking page &quot;{{ $p->title }}&quot;? Its link stops working, websites and chatbots stop showing it, and its visit counts are removed. Meetings already booked stay. This cannot be undone." data-confirm-danger data-confirm-ok-label="Delete page">@csrf @method('DELETE')<button class="btn btn--danger">Delete page</button></form>
    </div>
</section>
@endforeach

@if ($pages->isEmpty())<section class="sheet cal-sheet"><p class="cal-empty">No booking page yet. <a class="link" href="#new-page">Create your first one</a>, then share its link.</p></section>@endif

<section class="sheet cal-sheet" id="new-page" data-job="New booking page" data-job-note="The public link you share" data-then="The page gets its link|You can share it, and it shows on the websites you ticked" @if ($errors->any() && old('_page') === 'new') data-job-open @endif>
    <h2 data-job-hide>{{ $pages->isEmpty() ? 'Create your booking page' : 'New booking page' }}</h2>
    @if ($types->isEmpty())
        <x-needs :items="[['ok' => false, 'text' => 'A page lists meeting types, and there are none yet.', 'fix' => ['Create a meeting type', route('calendar.event-types.index', ['workspace' => $workspace->id]).'#new-type']]]" />
    @else
    <form method="POST" action="{{ route('calendar.pages.store', ['workspace' => $workspace->id]) }}" enctype="multipart/form-data">@csrf
        @include('calendar.partials.page-form', ['page' => new \App\Models\Calendar\BookingPage, 'prefix' => 'new'])
        <div class="form-actions"><button class="btn">Create page</button></div>
    </form>
    @endif
</section>
@endsection
