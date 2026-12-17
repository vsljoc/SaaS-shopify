{{--
    Restaurant list: heading, a search box (and order menu), cuisine buttons, then the cards. Without
    script the buttons are links and the box a GET form (RestaurantFilter reads ?cuisine, ?q, ?sort and
    the cards that don't match are hidden); storefront.js ([data-sf-restaurants]) filters in place and
    keeps the address in step. Each card is one link when the owner chose where it opens.
--}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $sub = $tag === 'h1' ? 'h2' : 'h3';
    $filter = $data['filter'];
    $cols = max(2, min(4, (int) ($settings['columns'] ?? 3)));
    $chips = ($settings['show_cuisines'] ?? true) && count($data['cuisines']) > 1;
    $search = (bool) ($settings['show_search'] ?? true);
    $sort = (bool) ($settings['show_sort'] ?? false);
    $inert = $ctx->editing;
    $link = function (array $merge) use ($filter): string {
        $query = array_filter(array_merge($filter->toQuery(), $merge), fn ($v) => $v !== '' && $v !== null);

        return $query === [] ? '?' : '?'.http_build_query($query);
    };
    $allLabel = trim((string) ($settings['all_label'] ?? '')) !== '' ? trim((string) $settings['all_label']) : 'All';
    $hint = trim((string) ($settings['search_hint'] ?? '')) !== '' ? trim((string) $settings['search_hint']) : 'Search restaurants';
@endphp
<section class="sf-section sf-sec-restaurants {{ V::background($settings['background']) }}" id="{{ $id }}" aria-labelledby="{{ $id }}-title" data-sf-restaurants>
    <div class="wrap">
        <div class="sf-restaurants__top">
            <div class="sf-head sf-restaurants__head">
                <div>
                    <{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $settings['heading'] }}</{{ $tag }}>
                    @if (filled($settings['text'] ?? ''))<p class="sf-head__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
                </div>
            </div>
            @if ($search || $sort)
                <form class="sf-restaurants__tools" method="get" action="" role="search" aria-label="Find a restaurant" data-sf-rfilter @if ($inert) data-sf-inert @endif>
                    @if ($filter->cuisine !== '')<input type="hidden" name="cuisine" value="{{ $filter->cuisine }}" data-sf-rcuisine>@endif
                    @if ($search)
                        <label class="sf-restaurants__search">
                            <span class="sr-only">Search restaurants</span>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                            <input type="search" name="q" value="{{ $filter->q }}" placeholder="{{ $hint }}" maxlength="80" autocomplete="off" data-sf-rq{!! $ctx->edit('search_hint') !!}>
                        </label>
                    @endif
                    @if ($sort)
                        <label class="sf-restaurants__sort">
                            <span class="sr-only">Order</span>
                            <select name="sort" data-sf-rsort>
                                @foreach (\App\Site\Restaurants\RestaurantFilter::SORTS as $value => $label)
                                    <option value="{{ $value }}" @selected($filter->sort === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    <button class="sf-btn sf-restaurants__go" type="submit">Find</button>
                </form>
            @endif
        </div>
        @if ($chips)
            <ul class="sf-chips" role="list" aria-label="Cuisines">
                <li><a class="sf-chip{{ $filter->cuisine === '' ? ' is-on' : '' }}" href="{{ $link(['cuisine' => '']) }}" data-sf-cuisine=""@if ($filter->cuisine === '') aria-current="true"@endif><span{!! $ctx->edit('all_label') !!}>{{ $allLabel }}</span></a></li>
                @foreach ($data['cuisines'] as $slug => $label)
                    <li><a class="sf-chip{{ $filter->cuisine === $slug ? ' is-on' : '' }}" href="{{ $link(['cuisine' => $slug]) }}" data-sf-cuisine="{{ $slug }}"@if ($filter->cuisine === $slug) aria-current="true"@endif>{{ $label }}</a></li>
                @endforeach
            </ul>
        @endif
        <ul class="sf-restaurants sf-restaurants--{{ $cols }}" role="list">
            @foreach ($data['restaurants'] as $n => $r)
                @php($i = $r['index'])
                <li class="sf-rest" data-cuisines="{{ implode(' ', array_keys($r['cuisines'])) }}" data-find="{{ $r['haystack'] }}" data-rating="{{ $r['rating'] ?? 0 }}" data-offer="{{ $r['offer'] ? 1 : 0 }}" data-order="{{ $n }}"@unless ($r['shown']) hidden @endunless>
                    @if ($r['href'])<a class="sf-rest__link" href="{{ $r['href'] }}">@else<div class="sf-rest__link">@endif
                        <div class="sf-rest__media">
                            @include('sites.sections.partials.img', ['img' => $r['image'], 'alt' => '', 'sizes' => '(min-width: 990px) '.(int) round(100 / $cols).'vw, (min-width: 600px) 50vw, 100vw', 'ph' => mb_substr($r['name'], 0, 1), 'field' => $ctx->edit('image', $i)])
                            @if ($r['badge'] !== '')<span class="sf-rest__badge"{!! $ctx->edit('badge', $i) !!}>{{ $r['badge'] }}</span>@endif
                        </div>
                        <div class="sf-rest__row">
                            <{{ $sub }} class="sf-rest__name"{!! $ctx->edit('name', $i) !!}>{{ $r['name'] }}</{{ $sub }}>
                            @if ($r['rating'] !== null)
                                <p class="sf-rest__rating"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/></svg><span class="sr-only">Rated</span><b{!! $ctx->edit('rating', $i) !!}>{{ number_format($r['rating'], 1) }}</b><span class="sr-only"> out of 5</span>@if ($r['reviews'] !== '')<span class="sf-rest__count"{!! $ctx->edit('reviews', $i) !!}>({{ $r['reviews'] }})</span>@endif</p>
                            @endif
                        </div>
                        @if ($r['cuisines'] || $r['note'] !== '')
                            <p class="sf-rest__meta">@if ($r['cuisines'])<span{!! $ctx->edit('cuisines', $i) !!}>{{ implode(' · ', $r['cuisines']) }}</span>@endif @if ($r['note'] !== '')<span class="sf-rest__note"{!! $ctx->edit('note', $i) !!}>{{ $r['note'] }}</span>@endif</p>
                        @endif
                        @if ($r['tags'])
                            <ul class="sf-rest__tags" role="list">
                                @foreach ($r['tags'] as $t => $label)
                                    <li class="sf-rest__tag"{!! $ctx->edit('tag_'.($t + 1), $i) !!}><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.5 14.4 4l2.8-.2 1.1 2.6 2.5 1.3-.4 2.8L22 12l-1.6 1.5.4 2.8-2.5 1.3-1.1 2.6-2.8-.2L12 21.5 9.6 20l-2.8.2-1.1-2.6-2.5-1.3.4-2.8L2 12l1.6-1.5-.4-2.8 2.5-1.3 1.1-2.6 2.8.2z"/><path class="sf-rest__pct" d="m9 15 6-6M9.5 9.5h.01M14.5 14.5h.01"/></svg>{{ $label }}</li>
                                @endforeach
                            </ul>
                        @endif
                    @if ($r['href'])</a>@else</div>@endif
                </li>
            @endforeach
        </ul>
        <p class="sf-restaurants__empty" data-sf-rempty @if ($data['shown'] > 0) hidden @endif{!! $ctx->edit('empty_text') !!}>{{ $settings['empty_text'] }}</p>
        <p class="sr-only" aria-live="polite" data-sf-rlive></p>
    </div>
</section>
