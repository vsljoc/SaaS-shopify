{{-- Booking: the meeting types of the site's booking pages, or the free times themselves in a frame (storefront.js gives it its height). Page titles show only when there are several pages. --}}
@php
    use App\Services\SiteConnections;
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $sub = $tag === 'h1' ? 'h2' : 'h3';
    $heading = trim((string) $settings['heading']);
    $label = trim((string) ($settings['button_label'] ?? '')) ?: 'Book';
    $cards = $settings['layout'] !== 'list';
    $times = $settings['layout'] === 'times';
    $several = $data['pages']->count() > 1;
    $places = ['built_in_video' => 'Video call', 'google_meet' => 'Google Meet', 'custom_url' => 'Online', 'phone' => 'Phone call', 'in_person' => 'In person'];
@endphp
<section class="sf-section sf-sec-booking {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Booking"@endif>
    <div class="wrap">
        @if ($heading !== '' || filled($settings['text']))
            <div class="sf-head">
                <div>
                    @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                    @if (filled($settings['text']))<p class="sf-head__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
                </div>
            </div>
        @endif
        @foreach ($data['pages'] as $page)
            @if ($several)<{{ $sub }} class="sf-booking__page">{{ $page->title }}</{{ $sub }}>@endif
            @if ($times)
            <iframe class="sf-booking-frame" data-book-frame src="{{ SiteConnections::frameUrl($ctx->site, $page) }}" title="{{ $page->title }}: free times" loading="lazy"></iframe>
            @continue
            @endif
            <ul class="sf-booking sf-booking--{{ $cards ? 'cards' : 'list' }}" role="list">
                @foreach ($page->eventTypes as $type)
                    <li class="sf-booking__item">
                        <div class="sf-booking__what">
                            <p class="sf-booking__title">{{ $type->title }}</p>
                            <p class="sf-booking__meta">{{ implode(' or ', $type->durations) }} min · {{ $places[$type->location] ?? 'Online' }}@if ($type->isPaid()) · {{ $type->priceLabel() }}@endif</p>
                            @if (($settings['details'] ?? true) && filled($type->description))<p class="sf-booking__text">{{ \Illuminate\Support\Str::limit($type->description, 200) }}</p>@endif
                        </div>
                        <a class="sf-btn" href="{{ $ctx->editing ? '#' : SiteConnections::bookingUrl($ctx->site, $page, $type) }}">{{ $label }}<span class="sr-only">: {{ $type->title }}</span></a>
                    </li>
                @endforeach
            </ul>
        @endforeach
    </div>
</section>
