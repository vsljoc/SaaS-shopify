@php
    $isNoor = $site->template_key === 'hotel-house-of-noor';
    $brand = $site->store_name;
    $chosen = (string) ($filters['location'] ?? '');
    $checkIn = (string) ($filters['check_in'] ?? '');
    $checkOut = (string) ($filters['check_out'] ?? '');
    $guests = (int) ($filters['guests'] ?? 2);
    $bookUrl = $preview ? null : route('hotel.bookings.store');
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $brand }} · Stays</title>
    <meta name="description" content="Explore locations and rooms at {{ $brand }}. Request a stay and receive confirmation after hotel approval.">
    @if ($preview)<meta name="robots" content="noindex,nofollow">@endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600&display=swap" rel="stylesheet">
    @vite('resources/css/hotel.css')
    @if (! $preview && ($customCode['css'] ?? '') !== '')<link rel="stylesheet" href="{{ route('public.custom-code', ['kind' => 'css', 'pageId' => $homePageId ?? null]) }}">@endif
</head>
<body class="{{ $isNoor ? 'hotel-noor' : 'hotel-atlas' }} palette-{{ $palette }}">
    <a class="hotel-skip" href="#rooms">Skip to rooms</a>
    @if ($preview)
        <div class="hotel-ribbon"><span>Design preview · sample content</span><a href="{{ $backUrl }}">Back to templates</a>@if ($useUrl)<a href="{{ $useUrl }}">Use this template</a>@endif</div>
    @endif
    <header class="hotel-header">
        <a class="hotel-logo" href="{{ $preview ? '#' : route('public.home') }}">{{ $brand }}<span>.</span></a>
        <nav aria-label="Main navigation"><a href="#locations">Locations</a><a href="#rooms">Rooms</a><a href="#about">About</a></nav>
        <a class="hotel-header-cta" href="#search">Plan a stay ↗</a>
    </header>
    <main>
        <section class="hotel-hero">
            <div class="hotel-hero-copy">
                <p class="hotel-kicker">{{ $isNoor ? 'ONE WELCOME · EVERYWHERE' : 'A COLLECTION OF REMARKABLE STAYS' }}</p>
                <h1>{{ $isNoor ? 'A stay that stays with you.' : 'The art of arriving somewhere extraordinary.' }}</h1>
                <p>{{ $isNoor ? 'A familiar welcome in every location. Find your place, settle in and make it yours.' : 'Explore beautiful stays across our destinations, with thoughtful rooms for every journey.' }}</p>
                <a href="#locations">{{ $isNoor ? 'Explore our places' : 'Discover the collection' }} <span aria-hidden="true">→</span></a>
            </div>
            <div class="hotel-hero-photo" role="img" aria-label="Welcoming hotel exterior">
                <div class="hotel-hero-caption">{{ $isNoor ? 'Made for moments that matter.' : 'Arrive. Unwind. Remember.' }}</div>
            </div>
        </section>

        @if (session('hotel_booking_status'))<div class="hotel-status" role="status">{{ session('hotel_booking_status') }}</div>@endif
        @if ($errors->any())<div class="hotel-errors" role="alert"><strong>Check your stay details</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

        <form id="search" class="hotel-search" method="GET" action="{{ $preview ? '#' : route('hotel.stays') }}">
            <div><label for="location">Location</label><select id="location" name="location"><option value="">All locations</option>@foreach ($locations as $location)<option value="{{ $location->slug }}" @selected($chosen === $location->slug)>{{ $location->name }} · {{ $location->city }}</option>@endforeach</select></div>
            <div><label for="check_in">Check in</label><input id="check_in" name="check_in" type="date" value="{{ $checkIn }}"></div>
            <div><label for="check_out">Check out</label><input id="check_out" name="check_out" type="date" value="{{ $checkOut }}"></div>
            <div><label for="guests">Guests</label><select id="guests" name="guests">@foreach (range(1, 8) as $count)<option value="{{ $count }}" @selected($guests === $count)>{{ $count }} {{ $count === 1 ? 'guest' : 'guests' }}</option>@endforeach</select></div>
            <button type="submit">Find rooms →</button>
            <div class="hotel-more-filters"><label for="max_price">Max nightly price (₹)</label><input id="max_price" name="max_price" type="number" min="1" value="{{ $filters['max_price'] ?? '' }}" placeholder="Any price"><label for="amenity">Amenity</label><input id="amenity" name="amenity" value="{{ $filters['amenity'] ?? '' }}" maxlength="60" placeholder="e.g. Wi-Fi"></div>
        </form>

        <section class="hotel-intro" id="about">
            <p class="hotel-kicker">THE {{ mb_strtoupper($brand) }} EXPERIENCE</p>
            <div><h2>{{ $isNoor ? 'Different places. One feeling of home.' : 'A place for every journey.' }}</h2><p>One hotel brand with a personal welcome across every location. Each place offers its own rooms, nightly rates and date availability. Browse the collection and request the stay that fits your plans.</p></div>
        </section>

        <section class="hotel-locations" id="locations">
            <div class="hotel-section-head"><div><p class="hotel-kicker">OUR LOCATIONS</p><h2>{{ $isNoor ? 'Find your place.' : 'The collection.' }}</h2></div><p>Choose one location or discover every place in our collection.</p></div>
            <div class="hotel-location-grid">
                @forelse ($locations as $index => $location)
                    <article class="hotel-location-card">
                        <div class="hotel-location-art hotel-location-art-{{ $index % 3 }}"></div>
                        <div class="hotel-location-body"><span class="hotel-kicker">{{ $location->city }}</span><h3>{{ $location->name }}</h3><p>{{ $location->description ?: $location->address }}</p><a href="{{ $preview ? '#rooms' : route('hotel.stays', ['location' => $location->slug]) }}">Explore rooms →</a></div>
                    </article>
                @empty
                    <p>Our locations are being prepared. Please check back soon.</p>
                @endforelse
            </div>
        </section>

        <section class="hotel-rooms" id="rooms">
            <div class="hotel-section-head"><div><p class="hotel-kicker">ROOMS &amp; SUITES</p><h2>Stay your way.</h2></div><p>Prices shown per night. A request is confirmed only after hotel approval.</p></div>
            <div class="hotel-room-list">
                @forelse ($results as $entry)
                    @php $room = $entry['room']; $location = $entry['location']; @endphp
                    <article class="hotel-room-card">
                        <div class="hotel-room-art" role="img" aria-label="{{ $room->name }} room"></div>
                        <div class="hotel-room-info"><span class="hotel-kicker">{{ $location->name }} · {{ $location->city }}</span><h3>{{ $room->name }}</h3><p>{{ $room->description }}</p><small>Up to {{ $room->capacity }} guests · {{ $room->units }} {{ $room->units === 1 ? 'unit' : 'units' }}</small></div>
                        <div class="hotel-room-action"><small>{{ $entry['nights'] ? 'TOTAL FOR '.$entry['nights'].' NIGHTS' : 'FROM / NIGHT' }}</small><strong>₹{{ number_format($entry['total'] / 100) }}</strong>@tool('hotels.requests') <a href="#request-{{ $room->id }}">Request stay ↗</a> @endtool </div>
                        @tool('hotels.requests')
                        <form class="hotel-request" id="request-{{ $room->id }}" method="POST" action="{{ $bookUrl ?? '#' }}">
                            @csrf
                            <input type="hidden" name="hotel_room_type_id" value="{{ $room->id }}">
                            <h4>Request {{ $room->name }} in {{ $location->name }}</h4>
                            <p>The hotel will review your request and email you after approving or rejecting it.</p>
                            <div><label>Check in<input type="date" name="check_in" value="{{ $checkIn }}" required></label><label>Check out<input type="date" name="check_out" value="{{ $checkOut }}" required></label><label>Guests<input type="number" name="guests" min="1" max="{{ $room->capacity }}" value="{{ min($guests, $room->capacity) }}" required></label><label>Your name<input type="text" name="guest_name" maxlength="120" required></label><label>Email<input type="email" name="guest_email" maxlength="255" required></label></div>
                            @if ($preview)<span class="hotel-preview-note">Sample preview: booking requests are disabled.</span>@else<button type="submit">Send booking request</button>@endif
                        </form>
                        @endtool
                    </article>
                @empty
                    <p class="hotel-empty">No rooms match these filters. Try another location, date or guest count.</p>
                @endforelse
            </div>
        </section>
    </main>
    <footer class="hotel-footer"><strong>{{ $brand }}<span>.</span></strong><p>Thoughtful stays, wherever you find us.</p><a href="#search">Plan your stay ↑</a></footer>
    @if (! $preview)
        {!! $customCode['html'] ?? '' !!}
        @if (($customCode['js'] ?? '') !== '')<script defer src="{{ route('public.custom-code', ['kind' => 'js', 'pageId' => $homePageId ?? null]) }}"></script>@endif
    @endif
</body>
</html>
