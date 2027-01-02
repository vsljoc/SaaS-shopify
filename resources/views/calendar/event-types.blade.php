@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', 'Meeting types')
@section('content')
<div class="page-head"><div><h1>Calendar &amp; bookings</h1><p>Meeting types are what people can book: a call, a consultation, a webinar.</p></div><a class="btn" href="#new-type">New meeting type</a></div>
@include('calendar.partials.nav', ['tab' => 'types'])

<section class="sheet cal-sheet">
    <div class="cal-head">
        <h2>Meeting types</h2>
        <span class="hint">{{ $limit === 0 ? 'Not included in your plan' : $active.' of '.$limit.' active' }}</span>
    </div>
    @if ($limit === 0)
        <div class="alert alert--warn" role="note">Bookable meeting types are not part of your plan yet. Ask the platform administrator to enable "Bookable meeting types". You can still prepare types and keep them switched off.</div>
    @endif
    @if ($types->isEmpty())
        <p class="cal-empty">No meeting types yet. <a class="link" href="#new-type">Create your first one</a>.</p>
    @else
        <ul class="cal-list" data-short="Find a meeting type">
        @foreach ($types as $t)
            <li class="cal-row">
                <span class="cal-dot" aria-hidden="true"></span>
                <div class="cal-row__what">
                    <x-open class="cal-row__title" href="{{ route('calendar.event-types.edit', $t->id) }}">{{ $t->title }}</x-open>
                    <span class="hint">{{ \App\Models\Calendar\EventType::KINDS[$t->kind] }} · {{ implode(' / ', $t->durations) }} min{{ $t->isGroup() ? ' · '.$t->seats.' seats' : '' }} · {{ $t->hosts->pluck('name')->join(', ') ?: 'No host' }}</span>
                    @if (! empty($warnings[$t->id]))<span class="error">No working hours for {{ implode(', ', $warnings[$t->id]) }} — nobody can book {{ count($warnings[$t->id]) === 1 ? 'them' : 'these hosts' }}.</span>@endif
                    @if ($t->is_active && $firstPage)
                        @php($address = \App\Services\Calendar\OwnAddress::link($pageOf[$t->id], 'book.event', [$pageOf[$t->id]->slug, $t->slug]))
                        <div class="cal-feed-link cal-type-link"><input class="input" id="type-link-{{ $t->id }}" value="{{ $address }}" readonly onclick="this.select()" aria-label="{{ $t->is_hidden ? 'Private link' : 'Link' }} of {{ $t->title }}"><button type="button" class="btn btn--secondary btn--sm" data-copy="#type-link-{{ $t->id }}">Copy link</button><a class="btn btn--ghost btn--sm" href="{{ $address }}" target="_blank" rel="noopener">Open<span class="sr-only"> {{ $t->title }}</span></a></div>
                        @if ($t->is_hidden)<span class="hint">Only people you send this link to can book it.</span>@endif
                    @endif
                </div>
                <span class="cal-tags">
                    @if ($t->is_hidden)<span class="badge badge--plain">Private link</span>@endif
                    @if ($t->requires_approval)<span class="badge badge--plain">Needs approval</span>@endif
                    <span @class(['badge', 'badge--ok' => $t->is_active])>{{ $t->is_active ? 'Taking bookings' : 'Off' }}</span>
                </span>
            </li>
        @endforeach
        </ul>
        @if (! $firstPage)<p class="hint">Add types to a <a class="link" href="{{ route('calendar.pages.index', ['workspace' => $workspace->id]) }}">booking page</a> to get links you can share.</p>@endif
    @endif
</section>

<section class="sheet cal-sheet" id="new-type" data-job="New meeting type" data-job-note="Something people can book with you" data-then="It is saved to your meeting types|Add it to a booking page, and people can book it from there">
    <h2 data-job-hide>New meeting type</h2>
    <form method="POST" action="{{ route('calendar.event-types.store') }}" class="cal-type-form" data-cal-type-form>@csrf
        @include('calendar.partials.event-type-form', ['type' => new \App\Models\Calendar\EventType])
        <div class="form-actions"><button class="btn">Create meeting type</button></div>
    </form>
</section>
@endsection
