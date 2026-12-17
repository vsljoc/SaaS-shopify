{{--
    Stay search: heading (with an accent dot), icon tabs, a search bar and a picture collage.
    The bar is a GET form to the "Search opens" page with the App\Site\Stays\StaySearch fields
    (destination, check_in, check_out, guests, rooms); without that link it shows but sends nothing
    (and says so in the editor). [data-sf-hints] lists suggestions storefront.js types into the empty
    box; the collage pictures pop in one after another (CSS, not while editing or with reduced motion).
--}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $text = trim((string) ($settings['text'] ?? ''));
    $action = $ctx->href($settings['search_link'] ?? null);
    $search = $data['search'];
    $tabs = [];
    $pictures = [];
    foreach ($blocks as $i => $block) {
        if ($block['type'] === 'tab') {
            $tabs[$i] = $block['settings'] ?? [];
        } elseif ($block['type'] === 'picture') {
            $pictures[$i] = $ctx->image($block['settings']['image'] ?? null);
        }
    }
    $pictures = $ctx->editing ? $pictures : array_filter($pictures);
    $placeholder = trim((string) ($settings['placeholder'] ?? '')) ?: 'Search places or hotels';
    $button = trim((string) ($settings['button_label'] ?? '')) ?: 'Search';
    $dates = (bool) ($settings['show_dates'] ?? true);
    $guests = (bool) ($settings['show_guests'] ?? true);
    $hints = $data['hints'];
@endphp
<section class="sf-section sf-sec-staysearch sf-staysearch {{ V::background($settings['background']) }}{{ $pictures ? ' sf-staysearch--collage' : '' }}" id="{{ $id }}" aria-labelledby="{{ $id }}-title">
    <div class="wrap sf-staysearch__grid">
        <div class="sf-staysearch__copy">
            <{{ $tag }} class="sf-staysearch__title display" id="{{ $id }}-title"><span{!! $ctx->edit('heading') !!}>{{ $heading }}</span>@if ($settings['dot'] ?? true)<span class="sf-staysearch__dot" aria-hidden="true">.</span>@endif</{{ $tag }}>
            @if ($text !== '')<p class="sf-staysearch__text sf-pre"{!! $ctx->edit('text') !!}>{{ $text }}</p>@endif

            @if ($tabs)
                <ul class="sf-staysearch__tabs" role="list">
                    @foreach ($tabs as $i => $tab)
                        @php $href = $ctx->href($tab['link'] ?? null); $active = (bool) ($tab['active'] ?? false); @endphp
                        <li class="sf-staysearch__tab{{ $active ? ' is-active' : '' }}">
                            @if ($href)<a href="{{ $href }}"@if ($active) aria-current="page"@endif>@else<span>@endif
                                <span class="sf-staysearch__icon">@include('sites.sections.partials.stay-icon', ['icon' => $tab['icon'] ?? 'bed'])</span>
                                <span class="sf-staysearch__label"{!! $ctx->edit('label', $i) !!}>{{ $tab['label'] ?? '' }}</span>
                            @if ($href)</a>@else</span>@endif
                        </li>
                    @endforeach
                </ul>
            @endif

            <form class="sf-staysearch__bar{{ $dates || $guests ? '' : ' sf-staysearch__bar--simple' }}" method="get" @if ($action && ! $ctx->editing) action="{{ $action }}"@else action="#" data-sf-inert @endif role="search" aria-label="Search stays" data-sf-stay-search>
                <label class="sf-staysearch__where">
                    <span class="sr-only">Where to?</span>
                    <svg class="sf-staysearch__glass" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg>
                    <input type="search" name="destination" value="{{ $search->destination }}" maxlength="120" autocomplete="off" placeholder="{{ $placeholder }}"{!! $ctx->edit('placeholder') !!}@if ($hints) data-sf-hints="{{ json_encode($hints, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) }}"@endif>
                </label>
                @if ($dates || $guests)
                    <div class="sf-staysearch__when">
                        @if ($dates)
                            <label class="sf-staysearch__field"><span>Check-in</span><input type="date" name="check_in" min="{{ $data['today'] }}" value="{{ $search->checkIn?->format('Y-m-d') }}" data-sf-check-in></label>
                            <label class="sf-staysearch__field"><span>Check-out</span><input type="date" name="check_out" min="{{ $data['today'] }}" value="{{ $search->checkOut?->format('Y-m-d') }}" data-sf-check-out></label>
                        @endif
                        @if ($guests)
                            <label class="sf-staysearch__field"><span>Guests</span><select name="guests">@for ($n = 1; $n <= 20; $n++)<option value="{{ $n }}" @selected($n === $search->guests)>{{ $n }}</option>@endfor</select></label>
                            <label class="sf-staysearch__field"><span>Rooms</span><select name="rooms">@for ($n = 1; $n <= 10; $n++)<option value="{{ $n }}" @selected($n === $search->rooms)>{{ $n }}</option>@endfor</select></label>
                        @endif
                    </div>
                @endif
                <button class="sf-btn sf-staysearch__go" type="submit"><span{!! $ctx->edit('button_label') !!}>{{ $button }}</span></button>
            </form>
            @if ($ctx->editing && ! $action)<p class="sf-staysearch__note">Choose the page the search opens (a page with a "Stay enquiry" section).</p>@endif
        </div>

        @if ($pictures)
            <div class="sf-staysearch__collage" aria-hidden="true">
                @foreach ($pictures as $i => $img)
                    <div class="sf-staysearch__pic sf-staysearch__pic--{{ $loop->iteration }}" style="--pop:{{ $loop->index }}">@include('sites.sections.partials.img', ['img' => $img, 'alt' => '', 'sizes' => '(min-width: 990px) 16vw, 40vw', 'eager' => $loop->index < 2, 'field' => $ctx->edit('image', $i)])</div>
                @endforeach
            </div>
        @endif
    </div>
</section>
