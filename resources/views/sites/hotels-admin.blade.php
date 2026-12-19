@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'hotels'])
@section('title', 'Hotels and bookings')

@section('content')
    <div class="page-head">
        <div><h1>Hotels and bookings</h1><p>Manage locations and room types for {{ $site->store_name }}. A booking stays pending until you approve it.</p></div>
        <div class="page-head__actions"><a class="btn btn--secondary" href="{{ $site->publicUrl() }}" target="_blank" rel="noopener">View site</a></div>
    </div>
    @if ($errors->any())
        <div class="errors-summary" role="alert"><p>Check the form details:</p><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <section class="wizard__card" aria-labelledby="palette-title">
        <h2 id="palette-title">Hotel colours</h2>
        <form method="POST" action="{{ route('sites.hotels.palette', $site->id) }}">
            @csrf @method('PUT')
            <label class="label" for="hotel-palette">Colour preset</label>
            <select class="select" id="hotel-palette" name="palette">
                @foreach ($site->template_key === 'hotel-house-of-noor' ? ['amber' => 'Amber & Ink', 'forest' => 'Forest & Clay', 'coast' => 'Coast & Copper', 'plum' => 'Plum & Rose'] : ['gold' => 'Classic Gold', 'teal' => 'Coastal Teal', 'olive' => 'Olive Terracotta', 'orange' => 'Urban Orange'] as $key => $label)
                    <option value="{{ $key }}" @selected($palette === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="btn" type="submit">Save colours</button>
        </form>
    </section>

    <section class="wizard__card" aria-labelledby="new-location-title">
        <h2 id="new-location-title">Add a location</h2>
        <form method="POST" action="{{ route('sites.hotels.locations.store', $site->id) }}" class="create-form">
            @csrf
            <div class="create-fields">
                <div class="field"><label class="label" for="new-location-name">Location name</label><input class="input" id="new-location-name" name="name" maxlength="100" required placeholder="e.g. Jaipur"></div>
                <div class="field"><label class="label" for="new-location-city">City</label><input class="input" id="new-location-city" name="city" maxlength="100" required></div>
                <div class="field"><label class="label" for="new-location-address">Address</label><input class="input" id="new-location-address" name="address" maxlength="250"></div>
                <div class="field"><label class="label" for="new-location-description">Description</label><textarea class="textarea" id="new-location-description" name="description" maxlength="2000"></textarea></div>
            </div>
            <input type="hidden" name="active" value="1">
            <button class="btn" type="submit">Add location</button>
        </form>
    </section>

    @foreach ($locations as $location)
        <section class="wizard__card" aria-labelledby="location-{{ $location->id }}">
            <h2 id="location-{{ $location->id }}">{{ $location->name }} · {{ $location->city }}</h2>
            <form method="POST" action="{{ route('sites.hotels.locations.update', [$site->id, $location->id]) }}" class="create-form">
                @csrf @method('PUT')
                <div class="create-fields">
                    <div class="field"><label class="label" for="location-name-{{ $location->id }}">Name</label><input class="input" id="location-name-{{ $location->id }}" name="name" value="{{ $location->name }}" maxlength="100" required></div>
                    <div class="field"><label class="label" for="location-city-{{ $location->id }}">City</label><input class="input" id="location-city-{{ $location->id }}" name="city" value="{{ $location->city }}" maxlength="100" required></div>
                    <div class="field"><label class="label" for="location-address-{{ $location->id }}">Address</label><input class="input" id="location-address-{{ $location->id }}" name="address" value="{{ $location->address }}" maxlength="250"></div>
                    <div class="field"><label class="label" for="location-description-{{ $location->id }}">Description</label><textarea class="textarea" id="location-description-{{ $location->id }}" name="description" maxlength="2000">{{ $location->description }}</textarea></div>
                </div>
                <input type="hidden" name="active" value="0"><label class="choice"><input type="checkbox" name="active" value="1" @checked($location->active)> Show this location to guests</label>
                <button class="btn btn--secondary" type="submit">Save location</button>
            </form>
            <h3>Rooms</h3>
            @forelse ($location->rooms as $room)
                <div class="wizard__card">
                    <form method="POST" action="{{ route('sites.hotels.rooms.update', [$site->id, $room->id]) }}" class="create-form">
                        @csrf @method('PUT')
                        <input type="hidden" name="hotel_location_id" value="{{ $location->id }}">
                        <div class="create-fields">
                            <div class="field"><label class="label" for="room-name-{{ $room->id }}">Room type</label><input class="input" id="room-name-{{ $room->id }}" name="name" value="{{ $room->name }}" required maxlength="100"></div>
                            <div class="field"><label class="label" for="room-description-{{ $room->id }}">Description</label><input class="input" id="room-description-{{ $room->id }}" name="description" value="{{ $room->description }}" maxlength="2000"></div>
                            <div class="field"><label class="label" for="room-capacity-{{ $room->id }}">Guests per unit</label><input class="input" id="room-capacity-{{ $room->id }}" name="capacity" type="number" min="1" max="20" value="{{ $room->capacity }}" required></div>
                            <div class="field"><label class="label" for="room-units-{{ $room->id }}">Total units</label><input class="input" id="room-units-{{ $room->id }}" name="units" type="number" min="1" max="1000" value="{{ $room->units }}" required></div>
                            <div class="field"><label class="label" for="room-rate-{{ $room->id }}">Nightly price in paise</label><input class="input" id="room-rate-{{ $room->id }}" name="nightly_rate_minor" type="number" min="100" value="{{ $room->nightly_rate_minor }}" required></div>
                        </div>
                        <input type="hidden" name="active" value="0"><label class="choice"><input type="checkbox" name="active" value="1" @checked($room->active)> Show this room to guests</label>
                        <button class="btn btn--secondary" type="submit">Save room</button>
                    </form>
                    <form method="POST" action="{{ route('sites.hotels.rooms.inventory', [$site->id, $room->id]) }}" class="create-form" style="margin-top:14px">
                        @csrf
                        <h4>Date availability for {{ $room->name }}</h4>
                        <div class="create-fields">
                            <div class="field"><label class="label" for="inventory-date-{{ $room->id }}">Stay date</label><input class="input" id="inventory-date-{{ $room->id }}" name="stay_date" type="date" required></div>
                            <div class="field"><label class="label" for="inventory-units-{{ $room->id }}">Units for this date</label><input class="input" id="inventory-units-{{ $room->id }}" name="available_units" type="number" min="0" max="{{ $room->units }}" required></div>
                            <div class="field"><label class="label" for="inventory-rate-{{ $room->id }}">Price in paise (optional)</label><input class="input" id="inventory-rate-{{ $room->id }}" name="nightly_rate_minor" type="number" min="100"></div>
                        </div>
                        <button class="btn btn--secondary" type="submit">Save date</button>
                    </form>
                </div>
            @empty
                <p>No room types yet.</p>
            @endforelse
            <h3>Add a room type</h3>
            <form method="POST" action="{{ route('sites.hotels.rooms.store', $site->id) }}" class="create-form">
                @csrf
                <input type="hidden" name="hotel_location_id" value="{{ $location->id }}">
                <div class="create-fields">
                    <div class="field"><label class="label" for="new-room-name-{{ $location->id }}">Room name</label><input class="input" id="new-room-name-{{ $location->id }}" name="name" maxlength="100" required></div>
                    <div class="field"><label class="label" for="new-room-description-{{ $location->id }}">Description</label><input class="input" id="new-room-description-{{ $location->id }}" name="description" maxlength="2000"></div>
                    <div class="field"><label class="label" for="new-room-capacity-{{ $location->id }}">Guests per unit</label><input class="input" id="new-room-capacity-{{ $location->id }}" name="capacity" type="number" min="1" max="20" value="2" required></div>
                    <div class="field"><label class="label" for="new-room-units-{{ $location->id }}">Total units</label><input class="input" id="new-room-units-{{ $location->id }}" name="units" type="number" min="1" max="1000" value="1" required></div>
                    <div class="field"><label class="label" for="new-room-rate-{{ $location->id }}">Nightly price in paise</label><input class="input" id="new-room-rate-{{ $location->id }}" name="nightly_rate_minor" type="number" min="100" required></div>
                </div>
                <input type="hidden" name="active" value="1">
                <button class="btn" type="submit">Add room</button>
            </form>
        </section>
    @endforeach

    <section class="wizard__card" aria-labelledby="booking-title">
        <h2 id="booking-title">Booking requests</h2>
        @forelse ($bookings as $booking)
            <article class="wizard__card">
                <h3>{{ $booking->room->location->name }} · {{ $booking->room->name }}</h3>
                <p><strong>{{ $booking->guest_name }}</strong> · {{ $booking->guest_email }} · {{ $booking->guests }} guests</p>
                <p>{{ $booking->check_in->format('d M Y') }} – {{ $booking->check_out->format('d M Y') }} · {{ ucfirst($booking->status) }} · {{ $booking->code }}</p>
                @if ($booking->status === 'pending')
                    <form method="POST" action="{{ route('sites.hotels.bookings.decision', [$site->id, $booking->id]) }}" style="display:inline">@csrf<input type="hidden" name="decision" value="approve"><button class="btn" type="submit">Approve</button></form>
                    <form method="POST" action="{{ route('sites.hotels.bookings.decision', [$site->id, $booking->id]) }}" style="display:inline">@csrf<input type="hidden" name="decision" value="reject"><button class="btn btn--secondary" type="submit">Reject</button></form>
                @else
                    <p>{{ $booking->decision_notified_at ? 'Guest email sent' : 'Guest email pending' }}</p>
                @endif
            </article>
        @empty
            <p>No booking requests yet.</p>
        @endforelse
    </section>
@endsection
