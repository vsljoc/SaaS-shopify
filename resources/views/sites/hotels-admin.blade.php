@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'hotels'])
@section('title', 'Hotels and bookings')

@php
    $rupees = fn (?int $minor) => \App\Support\Rupees::forInput($minor);
    $waiting = $bookings->where('status', 'pending');
    $decided = $bookings->where('status', '!=', 'pending');
    $palettes = $site->template_key === 'hotel-house-of-noor'
        ? ['amber' => 'Amber & Ink', 'forest' => 'Forest & Clay', 'coast' => 'Coast & Copper', 'plum' => 'Plum & Rose']
        : ['gold' => 'Classic Gold', 'teal' => 'Coastal Teal', 'olive' => 'Olive Terracotta', 'orange' => 'Urban Orange'];
@endphp

@section('content')
    <div class="page-head">
        <div><h1>Hotels and bookings</h1><p>Locations, room types and booking requests of {{ $site->store_name }}.</p></div>
        <div class="page-head__actions">
            <a class="btn btn--secondary" href="#new-location">Add a location</a>
            <a class="btn" href="#new-room">Add a room type</a>
        </div>
    </div>
    @if ($errors->any())
        <div class="alert alert--bad" role="alert"><x-icon name="alert" /><span><strong>Not saved.</strong> {{ implode(' ', $errors->all()) }}</span></div>
    @endif

    <x-pages :of="['requests' => 'Booking requests', 'rooms' => 'Locations and rooms', 'home' => 'Home page', 'colours' => 'Colours']" />
    <section data-page="requests" class="sheet cal-sheet" aria-labelledby="booking-title">
        <div class="cal-head"><h2 id="booking-title">Booking requests</h2><span class="hint">{{ $waiting->count() }} waiting for you</span></div>
        @if ($bookings->isEmpty())
            <p class="cal-empty">No booking requests yet. A guest's request waits here until you approve it.</p>
        @else
        <ul class="cal-list">
            @foreach ($waiting->concat($decided) as $booking)
                @php($refusal = $refusals[$booking->id] ?? null)
                <li class="cal-row" id="booking-{{ $booking->id }}">
                    <div class="cal-row__what">
                        <strong>{{ $booking->guest_name }}</strong>
                        <span class="hint">{{ $booking->check_in->format('D j M Y') }} – {{ $booking->check_out->format('D j M Y') }} · {{ $booking->guests }} {{ \Illuminate\Support\Str::plural('guest', $booking->guests) }} · {{ $booking->room->location->name }}, {{ $booking->room->name }}</span>
                        <span class="hint cal-wrap">{{ $booking->guest_email }} · {{ $booking->code }}</span>
                        @if ($refusal)<span class="error">Can't be approved: {{ $refusal }}</span>@endif
                    </div>
                    @if ($booking->status === 'pending')
                        <div class="cal-hook__actions">
                            @unless ($refusal)
                            <form method="POST" action="{{ route('sites.hotels.bookings.decision', [$site->id, $booking->id]) }}" data-confirm="{{ $booking->guest_name }} gets an email, and the room is taken for these nights." data-confirm-title="Approve this booking?" data-confirm-ok-label="Approve">@csrf<input type="hidden" name="decision" value="approve"><button class="btn btn--sm" type="submit">Approve</button></form>
                            @endunless
                            <form method="POST" action="{{ route('sites.hotels.bookings.decision', [$site->id, $booking->id]) }}" data-confirm="{{ $booking->guest_name }} gets an email that the room is not available. This can't be taken back." data-confirm-title="Reject this booking?" data-confirm-danger data-confirm-ok-label="Reject">@csrf<input type="hidden" name="decision" value="reject"><button class="btn btn--secondary btn--sm" type="submit">Reject</button></form>
                        </div>
                    @else
                        <span class="hint">{{ $booking->decision_notified_at ? 'Guest email sent' : 'Guest email on its way' }}</span>
                        <span @class(['badge', 'badge--ok' => $booking->status === 'approved'])>{{ ucfirst($booking->status) }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
        @endif
    </section>

    <section data-page="home" class="sheet cal-sheet" aria-labelledby="home-title">
        <div class="cal-head"><h2 id="home-title">Home page</h2><span class="hint">{{ $ownHome ? 'Your own page' : 'Ready-made' }}</span></div>
        <p class="hint">The ready-made page lists your locations and rooms with a booking form. With your own page you decide what is on it, in Design; link to <strong>/stays</strong>, where your rooms and the booking form always are.</p>
        <form method="POST" action="{{ route('sites.hotels.home', $site->id) }}">@csrf @method('PUT')
            <input type="hidden" name="home" value="{{ $ownHome ? 'ready' : 'own' }}">
            <div class="cal-hook__actions"><button class="btn btn--secondary">{{ $ownHome ? 'Use the ready-made page' : 'Use my own page' }}</button>@tool('design')<a class="btn btn--secondary" href="{{ route('sites.design', $site->id) }}">Open Design</a>@endtool</div>
        </form>
    </section>


    @foreach ($locations as $location)
        <section data-page="rooms" class="sheet cal-sheet" aria-labelledby="location-title-{{ $location->id }}">
            <div class="cal-head">
                <h2 id="location-title-{{ $location->id }}">{{ $location->name }} · {{ $location->city }}</h2>
                <span class="cal-tags">@unless ($location->active)<span class="badge badge--plain">Hidden</span>@endunless<a class="btn btn--secondary btn--sm" href="#location-{{ $location->id }}">Edit location</a></span>
            </div>
            @if ($location->rooms->isEmpty())
                <p class="cal-empty">No room types yet, so guests can't book here. <a class="link" href="#new-room">Add a room type</a>.</p>
            @else
            <ul class="cal-list">
                @foreach ($location->rooms as $room)
                    <li class="cal-row" id="room-row-{{ $room->id }}">
                        <div class="cal-row__what">
                            <a class="cal-row__title" href="#room-{{ $room->id }}">{{ $room->name }}</a>
                            <span class="hint">{{ \Illuminate\Support\Str::beforeLast(\App\Services\Billing\WalletBilling::money((int) $room->nightly_rate_minor), '.00') }} a night · {{ $room->units }} {{ \Illuminate\Support\Str::plural('room', $room->units) }} · up to {{ $room->capacity }} {{ \Illuminate\Support\Str::plural('guest', $room->capacity) }}</span>
                        </div>
                        @unless ($room->active)<span class="badge badge--plain">Hidden</span>@endunless
                        <a class="btn btn--secondary btn--sm" href="#dates-{{ $room->id }}">Set a date<span class="sr-only"> for {{ $room->name }}</span></a>
                    </li>
                @endforeach
            </ul>
            @endif
        </section>

        <section id="location-{{ $location->id }}" data-job="{{ $location->name }}" data-job-note="Guests see your changes at once" data-job-edit>
            <form method="POST" action="{{ route('sites.hotels.locations.update', [$site->id, $location->id]) }}">
                @csrf @method('PUT')
                @include('sites.partials.hotel-location', ['prefix' => 'l'.$location->id, 'value' => $location])
                <input type="hidden" name="active" value="0">
                <label class="check"><input type="checkbox" name="active" value="1" @checked($location->active)> <span>Show this location to guests</span></label>
                <div class="form-actions"><button class="btn" type="submit">Save location</button></div>
            </form>
        </section>
        @foreach ($location->rooms as $room)
            <section id="room-{{ $room->id }}" data-job="{{ $room->name }}" data-job-note="{{ $location->name }}, {{ $location->city }}" data-job-edit>
                <form method="POST" action="{{ route('sites.hotels.rooms.update', [$site->id, $room->id]) }}">
                    @csrf @method('PUT')
                    <input type="hidden" name="hotel_location_id" value="{{ $location->id }}">
                    @include('sites.partials.hotel-room', ['prefix' => 'r'.$room->id, 'value' => $room])
                    <input type="hidden" name="active" value="0">
                    <label class="check"><input type="checkbox" name="active" value="1" @checked($room->active)> <span>Show this room to guests</span></label>
                    <div class="form-actions"><button class="btn" type="submit">Save room</button></div>
                </form>
            </section>
            <section id="dates-{{ $room->id }}" data-job="One date for {{ $room->name }}" data-job-note="Fewer rooms, or another price, on that night only">
                <form method="POST" action="{{ route('sites.hotels.rooms.inventory', [$site->id, $room->id]) }}">
                    @csrf
                    <div class="field"><label class="label" for="d{{ $room->id }}-date">Night of</label><input class="input" id="d{{ $room->id }}-date" name="stay_date" type="date" min="{{ now()->toDateString() }}" required data-miss="Which night?"></div>
                    <div class="field"><label class="label" for="d{{ $room->id }}-units">Rooms you can give that night</label><input class="input" id="d{{ $room->id }}-units" name="available_units" type="number" inputmode="numeric" min="0" max="{{ $room->units }}" required data-miss="How many rooms?" data-high="You have {{ $room->units }} of these rooms in all" data-warn-under="1" data-warn="Nobody can book this room for that night."></div>
                    <div class="field"><label class="label" for="d{{ $room->id }}-rate">Price that night <span class="opt">(optional)</span></label><div class="input-affix"><span class="affix">₹</span><input class="input" id="d{{ $room->id }}-rate" name="nightly_rate" type="number" inputmode="decimal" min="1" max="1000000" step="0.01" placeholder="{{ $rupees($room->nightly_rate_minor) }}"></div><p class="hint">Empty keeps ₹{{ $rupees($room->nightly_rate_minor) }}.</p></div>
                    <div class="form-actions"><button class="btn" type="submit">Save date</button></div>
                </form>
            </section>
        @endforeach
    @endforeach
    @if ($locations->isEmpty())
        <section data-page="rooms" class="sheet cal-sheet"><p class="cal-empty">No location yet. <a class="link" href="#new-location">Add your first one</a>, then its room types.</p></section>
    @endif

    <section data-page="colours" class="sheet cal-sheet" aria-labelledby="palette-title">
        <h2 id="palette-title">Hotel colours</h2>
        <form class="cal-inline" method="POST" action="{{ route('sites.hotels.palette', $site->id) }}">
            @csrf @method('PUT')
            <div class="field"><label class="label" for="hotel-palette">Colour preset</label>
                <select class="select" id="hotel-palette" name="palette">
                    @foreach ($palettes as $key => $label)<option value="{{ $key }}" @selected($palette === $key)>{{ $label }}</option>@endforeach
                </select></div>
            <button class="btn btn--secondary" type="submit">Save colours</button>
        </form>
    </section>

    <section id="new-location" data-job="Add a location" data-job-note="One building or property" data-then="Guests see it at once|Add its room types next, so it can be booked">
        <form method="POST" action="{{ route('sites.hotels.locations.store', $site->id) }}">
            @csrf
            <div data-step="Where it is">
                @include('sites.partials.hotel-location', ['prefix' => 'new-location', 'value' => null])
            </div>
            <input type="hidden" name="active" value="1">
            <div class="form-actions"><button class="btn" type="submit">Add location</button></div>
        </form>
    </section>

    <section id="new-room" data-job="Add a room type" data-job-note="Guests book a type, not one certain room" data-then="Guests can ask for it at once|Every request waits here until you approve it">
        @if ($locations->isEmpty())
            <x-needs :items="[['ok' => false, 'text' => 'A room belongs to a location, and there is none yet.', 'fix' => ['Add a location', '#new-location']]]" />
        @endif
        <form method="POST" action="{{ route('sites.hotels.rooms.store', $site->id) }}">
            @csrf
            <div data-step="Location">
                <div class="field"><label class="label" for="new-room-location">Where is it?</label>
                    <select class="select" id="new-room-location" name="hotel_location_id" required>@foreach ($locations as $location)<option value="{{ $location->id }}">{{ $location->name }}, {{ $location->city }}</option>@endforeach</select></div>
            </div>
            <div data-step="The room and its price">
                @include('sites.partials.hotel-room', ['prefix' => 'new-room', 'value' => null])
            </div>
            <input type="hidden" name="active" value="1">
            <div class="form-actions"><button class="btn" type="submit">Add room type</button></div>
        </form>
    </section>
@endsection
