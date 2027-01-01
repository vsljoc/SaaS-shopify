@extends('layouts.booking')
@section('title', $type->title)
@if ($type->is_hidden)@section('noindex', '1')@endif
@section('content')
{{-- In a frame ($embed) every link stays in the frame, except a time: that opens the booking page itself. --}}
@php($base = ['page' => $page->slug, 'type' => $type->slug, 'tz' => $tz, 'duration' => $minutes] + ($site ? ['site' => $site] : []))
@php($link = fn (array $q) => route('book.event', array_merge($base, $embed && ! isset($q['start']) ? ['embed' => 1] : [], $q)))
<div class="bk-card bk-card--wide" @unless($tzGiven) data-bk-detect-tz="{{ $link(['week' => $calendar['week']]) }}" @endunless>
    @if ($type->is_hidden && ($fromSite ?? null) && ! $embed)<a class="bk-back" href="{{ $fromSite['url'] }}"><x-icon name="arrow-left" />Back to {{ $fromSite['name'] }}</a>@endif
    <header class="bk-intro">
        @unless ($type->is_hidden)<a class="bk-back" href="{{ route('book.page', array_filter(['page' => $page->slug, 'embed' => $embed ? 1 : null, 'site' => $site])) }}"><x-icon name="arrow-left" />{{ $page->title }}</a>@endunless
        <h1>{{ $type->title }}</h1>
        <p class="bk-meta">{{ $minutes }} min · {{ \App\Models\Calendar\EventType::LOCATIONS[$type->location] }}@if($type->isGroup()) · up to {{ $type->seats }} people @endif @if($type->requires_approval) · confirmed by the host @endif @if($type->isPaid()) · <strong>{{ $type->priceLabel() }}</strong>, paid when you book @endif</p>
        @if ($hosts->isNotEmpty())<p class="bk-with">With {{ $hosts->count() <= 3 ? $hosts->join(', ', ' or ') : 'one of our team' }}</p>@endif
        @if ($type->description)<p class="bk-desc">{{ $type->description }}</p>@endif
    </header>

    <form method="GET" action="{{ route('book.event', [$page->slug, $type->slug]) }}" class="bk-options">
        @if ($embed)<input type="hidden" name="embed" value="1">@endif
        @if ($site)<input type="hidden" name="site" value="{{ $site }}">@endif
        @if (count($type->durations) > 1)
            <div class="field"><label class="label" for="bk-duration">Length</label>
                <select class="select" id="bk-duration" name="duration" data-autosubmit>@foreach ($type->durations as $d)<option value="{{ $d }}" @selected($d === $minutes)>{{ $d }} minutes</option>@endforeach</select></div>
        @else<input type="hidden" name="duration" value="{{ $minutes }}">@endif
        <div class="field"><label class="label" for="bk-tz">Your time zone</label>
            <select class="select" id="bk-tz" name="tz" data-autosubmit>@foreach ($zones as $z)<option @selected($z === $tz)>{{ $z }}</option>@endforeach</select></div>
        <noscript><button class="btn btn--secondary">Show times</button></noscript>
    </form>

    @error('start')<div class="alert alert--bad" role="alert">{{ $message }}</div>@enderror
    @if ($startGone)<div class="alert alert--warn" role="alert">That time is no longer free. Please pick another one.</div>@endif

    @include('book.partials.week', ['selected' => $start])

    @if ($start)
    <form method="POST" action="{{ route('book.store', [$page->slug, $type->slug]) }}" class="bk-form" id="bk-form">@csrf
        <h2>{{ $selected->format('l j F, H:i') }} <span class="hint">({{ $tz }})</span></h2>
        @if ($seatsLeft !== null)<p class="hint">{{ $seatsLeft }} {{ \Illuminate\Support\Str::plural('seat', $seatsLeft) }} left.</p>@endif
        <input type="hidden" name="start" value="{{ $start }}">
        <input type="hidden" name="duration" value="{{ $minutes }}">
        <input type="hidden" name="tz" value="{{ $tz }}">
        <input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
        <div class="bk-trap" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="field-row">
            <div class="field"><label class="label" for="bk-name">Your name</label><input class="input" id="bk-name" name="name" value="{{ old('name', $prefill['name'] ?? '') }}" required maxlength="120" autocomplete="name" @error('name') aria-invalid="true" @enderror>@error('name')<span class="error">{{ $message }}</span>@enderror</div>
            <div class="field"><label class="label" for="bk-email">Email</label><input class="input" type="email" id="bk-email" name="email" value="{{ old('email', $prefill['email'] ?? '') }}" required maxlength="255" autocomplete="email" @error('email') aria-invalid="true" @enderror>@error('email')<span class="error">{{ $message }}</span>@enderror</div>
        </div>
        <div class="field"><label class="label" for="bk-phone">Phone <span class="opt">(optional)</span></label><input class="input" type="tel" id="bk-phone" name="phone" value="{{ old('phone') }}" maxlength="32" autocomplete="tel">@error('phone')<span class="error">{{ $message }}</span>@enderror</div>
        @include('book.partials.questions')
        <div class="field"><label class="label" for="bk-notes">Anything to share before the meeting? <span class="opt">(optional)</span></label><textarea class="textarea" id="bk-notes" name="notes" rows="3" maxlength="2000">{{ old('notes') }}</textarea></div>
        @error('website')<p class="error">{{ $message }}</p>@enderror
        <div class="form-actions"><button class="btn btn--action">{{ $type->isPaid() ? 'Continue to payment · '.$type->priceLabel() : ($type->requires_approval ? 'Request this time' : 'Confirm booking') }}</button><a class="btn btn--ghost" href="{{ $link(['week' => $calendar['week']]) }}">Pick another time</a></div>
        <p class="hint">We'll email you a confirmation with a link to cancel or move it.</p>
    </form>
    @endif
</div>
@endsection
