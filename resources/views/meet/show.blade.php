@extends('layouts.booking')
@section('title', $booking->title)
@section('noindex', '1')
@push('head')@vite('resources/js/meet.js')@endpush
@section('content')
@php($isHost = $attendee === null)
<div class="mt" data-meet
     data-token-url="{{ route('meet.token', $key) }}"
     data-end-url="{{ route('meet.end', $key) }}"
     data-remove-url="{{ route('meet.remove', $key) }}"
     data-host="{{ $isHost ? '1' : '0' }}"
     data-opens-at="{{ $decision['opensAt'] ?? '' }}">

    {{-- Before joining: what this is, camera preview, device choice. --}}
    <section class="mt-lobby bk-card" data-stage="lobby">
        <header class="bk-intro">
            <h1>{{ $booking->title }}</h1>
            <p class="bk-meta">{{ $start->format('l j F, H:i') }}–{{ $end->format('H:i') }} <span class="hint">({{ $tz }})</span> · with {{ $booking->host?->name }}</p>
            @if ($isHost)<p class="badge badge--info">You are the host</p>@endif
        </header>

        @if (! $enabled)
            <div class="alert alert--warn" role="alert">Video meetings are not available right now. Please contact {{ $isHost ? 'the platform administrator' : 'the host' }}.</div>
        @elseif (! $decision['ok'] && $decision['status'] !== 425)
            <div class="alert alert--bad" role="alert">{{ $decision['message'] }}</div>
            @if ($isHost && $decision['status'] === 409 && app(\App\Services\ToolSwitches::class)->on('billing'))
                <div class="form-actions"><a class="btn btn--action" href="{{ route('billing.checkout', ['workspace' => $booking->workspace_id]) }}#add-more">Add minutes</a></div>
            @endif
        @else
            @if ($decision['status'] === 425)
                <div class="alert" role="status" data-countdown>{{ $decision['message'] }} <strong data-countdown-left></strong></div>
            @endif
            <div class="mt-preview">
                <video class="mt-preview__video" data-preview autoplay muted playsinline aria-label="Your camera preview"></video>
                <p class="mt-preview__off hint" data-preview-off hidden>Camera is off. You can still join to watch and listen.</p>
            </div>
            <div class="mt-devices">
                <div class="field"><label class="label" for="mt-cam">Camera</label><select class="select" id="mt-cam" data-device="videoinput"><option value="">Default camera</option></select></div>
                <div class="field"><label class="label" for="mt-mic">Microphone</label><select class="select" id="mt-mic" data-device="audioinput"><option value="">Default microphone</option></select></div>
            </div>
            <p class="hint" data-permission-help hidden>Your browser blocked the camera or microphone. Allow them from the lock icon next to the address, then reload. You can still join to watch and listen.</p>
            <div class="form-actions">
                <button class="btn btn--action" type="button" data-join @if($decision['status'] === 425) disabled @endif>Join meeting</button>
                <span class="hint">Joining as <strong>{{ $isHost ? $booking->host?->name : $attendee->name }}</strong></span>
            </div>
        @endif
        <p class="alert alert--bad" role="alert" data-error hidden></p>
    </section>

    {{-- In the meeting. --}}
    <section class="mt-room" data-stage="room" hidden aria-label="Meeting">
        <div class="mt-room__top">
            <strong>{{ $booking->title }}</strong>
            <span class="mt-status" data-status role="status" aria-live="polite"></span>
        </div>
        <div class="mt-grid" data-grid aria-live="polite"></div>
        <aside class="mt-chat" data-chat hidden aria-label="Meeting chat">
            <ol class="mt-chat__log" data-chat-log></ol>
            <form class="mt-chat__form" data-chat-form>
                <label class="sr-only" for="mt-chat-input">Message</label>
                <input class="input" id="mt-chat-input" maxlength="500" autocomplete="off" placeholder="Message everyone">
                <button class="btn btn--secondary" type="submit">Send</button>
            </form>
        </aside>
        @if ($isHost)
        <aside class="mt-people" data-people hidden aria-label="People">
            <h2>People</h2>
            <ul data-people-list></ul>
        </aside>
        @endif
        <div class="mt-bar" role="toolbar" aria-label="Meeting controls">
            <button class="mt-btn" type="button" data-toggle="mic" aria-pressed="true">Mic on</button>
            <button class="mt-btn" type="button" data-toggle="cam" aria-pressed="true">Camera on</button>
            <button class="mt-btn" type="button" data-toggle="screen" aria-pressed="false">Share screen</button>
            <button class="mt-btn" type="button" data-panel="chat" aria-pressed="false">Chat <span class="count" data-unread hidden></span></button>
            @if ($isHost)<button class="mt-btn" type="button" data-panel="people" aria-pressed="false">People</button>@endif
            <button class="mt-btn mt-btn--leave" type="button" data-leave>Leave</button>
            @if ($isHost)<button class="mt-btn mt-btn--end" type="button" data-end>End for everyone</button>@endif
        </div>
    </section>

    <section class="bk-card mt-left" data-stage="left" hidden>
        <h1 data-left-title>You left the meeting</h1>
        <p class="hint" data-left-text>You can rejoin while the meeting is on.</p>
        <div class="form-actions"><button class="btn btn--secondary" type="button" data-rejoin>Rejoin</button></div>
    </section>
</div>
@endsection
