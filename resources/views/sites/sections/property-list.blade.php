{{--
    Property list: a filter bar (a GET form; PropertyFilter reads ?deal, ?beds, ?budget, ?q and ?sort),
    then the homes. storefront.js ([data-sf-properties]) filters in place and keeps the address in step.
    Each home's button opens the owner's form page with ?about=<the home>, which the form carries along.
--}}
@php
    use App\Site\Properties\PropertyFilter as F;
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $sub = $tag === 'h1' ? 'h2' : 'h3';
    $filter = $data['filter'];
    $cols = max(2, min(3, (int) $settings['columns']));
    $bar = $settings['show_filters'] && count($data['properties']) > 1;
    $button = trim((string) $settings['button_label']) ?: 'Book a visit';
    $count = static fn (int $n): string => $n === 1 ? '1 property' : $n.' properties';
@endphp
<section class="sf-section sf-sec-properties {{ V::background($settings['background']) }}" id="{{ $id }}" aria-labelledby="{{ $id }}-title" data-sf-properties>
    <div class="wrap">
        <div class="sf-head">
            <div>
                <{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $settings['heading'] }}</{{ $tag }}>
                @if (filled($settings['text']))<p class="sf-head__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
            </div>
        </div>
        @if ($bar)
            <form class="sf-propbar" method="get" action="#{{ $id }}" role="search" aria-label="Find a property" data-sf-pfilter @if ($ctx->editing) data-sf-inert @endif>
                @if ($data['deals'] !== [])
                    <fieldset class="sf-propbar__pick">
                        <legend class="sr-only">Buy or rent</legend>
                        @foreach (['' => 'All'] + $data['deals'] as $value => $label)<label><input type="radio" name="deal" value="{{ $value }}" @checked($filter->deal === $value)><span>{{ $label }}</span></label>@endforeach
                    </fieldset>
                @endif
                @if ($data['beds'] !== [])
                    <label class="sf-propbar__field"><span>Bedrooms</span>
                        <select name="beds"><option value="">Any</option>@foreach ($data['beds'] as $n)<option value="{{ $n }}" @selected($filter->beds === $n)>{{ $n === 4 ? '4 or more' : $n.' BHK' }}</option>@endforeach</select></label>
                @endif
                @if ($data['budgets'] !== [])
                    <label class="sf-propbar__field"><span>Budget</span>
                        <select name="budget"><option value="">Any</option>@foreach ($data['budgets'] as $deal => $steps)<optgroup label="{{ $deal === 'rent' ? 'Rent a month' : 'To buy' }}" data-deal="{{ $deal }}">@foreach ($steps as $value => $label)<option value="{{ $value }}" @selected($filter->budget() === $value)>{{ $label }}</option>@endforeach</optgroup>@endforeach</select></label>
                @endif
                <label class="sf-propbar__field sf-propbar__words"><span>Area or word</span>
                    <input type="search" name="q" value="{{ $filter->q }}" maxlength="80" autocomplete="off" placeholder="Garden, lift, street"></label>
                <label class="sf-propbar__field"><span>Order</span>
                    <select name="sort">@foreach (F::SORTS as $value => $label)<option value="{{ $value }}" @selected($filter->sort === $value)>{{ $label }}</option>@endforeach</select></label>
                <button class="sf-btn sf-propbar__go" type="submit">Show</button>
            </form>
            <p class="sf-propbar__count" role="status" data-sf-pcount>{{ $count($data['shown']) }}</p>
        @endif
        <ul class="sf-props sf-props--{{ $cols }}" role="list">
            @foreach ($data['properties'] as $p)
                @php($i = $p['i'])
                <li class="sf-prop{{ $p['open'] ? '' : ' is-taken' }}" data-deal="{{ $p['deal'] }}" data-beds="{{ $p['beds'] }}" data-amount="{{ $p['amount'] }}" data-find="{{ $p['find'] }}" data-order="{{ $p['order'] }}"@unless ($p['shown']) hidden @endunless>
                    <div class="sf-prop__media">
                        @include('sites.sections.partials.img', ['img' => $p['image'], 'alt' => $p['title'], 'sizes' => '(min-width: 990px) '.(int) round(100 / $cols).'vw, (min-width: 640px) 50vw, 100vw', 'ph' => mb_substr($p['title'], 0, 1), 'field' => $ctx->edit('image', $i)])
                        @if ($p['label'] !== '')<span class="sf-prop__label"{!! $ctx->edit('label', $i) !!}>{{ $p['label'] }}</span>@endif
                    </div>
                    <p class="sf-prop__price"><b{!! $ctx->edit('price', $i) !!}>{{ $p['price'] !== '' ? $p['price'] : 'Price on request' }}</b><span>{{ $p['deal'] === 'rent' ? 'To rent' : 'For sale' }}</span></p>
                    <{{ $sub }} class="sf-prop__title display"{!! $ctx->edit('title', $i) !!}>{{ $p['title'] }}</{{ $sub }}>
                    @if ($p['place'] !== '')<p class="sf-prop__place"{!! $ctx->edit('place', $i) !!}>{{ $p['place'] }}</p>@endif
                    @if ($p['beds'] || $p['baths'] || $p['area'] !== '')
                        <ul class="sf-prop__facts" role="list">
                            @if ($p['beds'])<li>{{ $p['beds'] }} {{ $p['beds'] === 1 ? 'bedroom' : 'bedrooms' }}</li>@endif
                            @if ($p['baths'])<li>{{ $p['baths'] }} {{ $p['baths'] === 1 ? 'bath' : 'baths' }}</li>@endif
                            @if ($p['area'] !== '')<li{!! $ctx->edit('area', $i) !!}>{{ $p['area'] }}</li>@endif
                        </ul>
                    @endif
                    @if ($p['text'] !== '' || $p['points'] || $p['image_2'])
                        <details class="sf-prop__more"@if ($ctx->editing) open @endif>
                            <summary>More about it<span class="sr-only">: {{ $p['title'] }}</span></summary>
                            @if ($p['text'] !== '')<p class="sf-pre"{!! $ctx->edit('text', $i) !!}>{{ $p['text'] }}</p>@endif
                            @if ($p['points'])<ul class="sf-checks" role="list"{!! $ctx->edit('points', $i) !!}>@foreach ($p['points'] as $point)<li>{{ $point }}</li>@endforeach</ul>@endif
                            @if ($p['image_2'])<div class="sf-prop__second">@include('sites.sections.partials.img', ['img' => $p['image_2'], 'alt' => $p['title'], 'sizes' => '(min-width: 990px) 33vw, 100vw', 'ph' => '', 'field' => $ctx->edit('image_2', $i)])</div>@endif
                        </details>
                    @endif
                    @if ($p['href'] || $p['whatsapp'])
                        <div class="sf-prop__act">
                            @if ($p['href'])<a class="sf-btn" href="{{ $p['href'] }}"><span{!! $ctx->edit('button_label') !!}>{{ $button }}</span><span class="sr-only">: {{ $p['title'] }}</span></a>@endif
                            @if ($p['whatsapp'])<a class="sf-btn sf-btn--ghost" href="{{ $p['whatsapp'] }}" target="_blank" rel="noopener">WhatsApp<span class="sr-only"> about {{ $p['title'] }}</span></a>@endif
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
        @if ($bar)
            <div class="sf-props__empty" data-sf-pempty @if ($data['shown'] > 0) hidden @endif>
                <p{!! $ctx->edit('empty_text') !!}>{{ trim((string) $settings['empty_text']) ?: 'Nothing on the list fits that today.' }}</p>
                <div class="sf-prop__act">
                    @if ($data['ask'] && filled($settings['empty_label']))<a class="sf-btn" href="{{ $data['ask'] }}"><span{!! $ctx->edit('empty_label') !!}>{{ $settings['empty_label'] }}</span></a>@endif
                    <a class="sf-btn sf-btn--ghost" href="{{ $ctx->demo ? '#'.$id : '?#'.$id }}" data-sf-preset>Show everything</a>
                </div>
            </div>
        @endif
    </div>
</section>
