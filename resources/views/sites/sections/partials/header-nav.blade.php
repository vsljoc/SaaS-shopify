{{-- The header menu (shared by every header layout): $items from StoreMenu::header(). --}}
@if ($items !== [])
    <nav class="sf-nav{{ isset($navClass) ? ' '.$navClass : '' }}" aria-label="{{ $navLabel ?? 'Main' }}">
        <ul class="sf-menu" role="list">
            @foreach ($items as $n => $item)
                <li class="sf-menu__item{{ $item['children'] || $item['mega'] ? ' sf-menu__item--parent' : '' }}{{ $item['mega'] ? ' cat-mega-item' : '' }}">
                    @if ($item['mega'])
                        @php($mega = $item['mega'])
                        <a href="{{ $item['href'] }}"@if ($item['current']) aria-current="page"@endif>{{ $item['label'] }}</a>
                        <button class="sf-menu__toggle" type="button" aria-expanded="false" aria-controls="sf-sub-{{ $n }}" data-sf-sub><span class="sr-only">More in {{ $item['label'] }}</span><x-icon name="chevron-down" class="" /></button>
                        <div class="cat-mega" id="sf-sub-{{ $n }}">
                            <div class="wrap cat-mega__inner">
                                <div>
                                    <div class="cat-mega__cols">
                                        @foreach ($mega['columns'] as $column)
                                            <div class="cat-mega__col">
                                                <a class="cat-mega__head" href="{{ $column['href'] }}"@if ($column['current']) aria-current="page"@endif>{{ $column['label'] }}</a>
                                                @if ($column['links'] !== [])
                                                    <ul role="list">@foreach ($column['links'] as $link)<li><a href="{{ $link['href'] }}"@if ($link['current']) aria-current="page"@endif>{{ $link['label'] }}</a></li>@endforeach</ul>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                    <a class="cat-mega__all" href="{{ $item['href'] }}">{{ $mega['all'] }} @include('sites.catalogue.glyph', ['name' => 'arrow'])</a>
                                </div>
                                @if ($mega['image'] || $mega['tagline'] !== '')
                                    <div class="cat-mega__feature"><a href="{{ $item['href'] }}">@if ($mega['image'])<span class="cat-mega__pic"><img src="{{ $mega['image']['url'] }}"@if (($mega['image']['srcset'] ?? '') !== '') srcset="{{ $mega['image']['srcset'] }}" sizes="300px"@endif alt="" width="{{ $mega['image']['width'] ?? 800 }}" height="{{ $mega['image']['height'] ?? 600 }}" loading="lazy"></span>@endif<strong>{{ $mega['name'] }}</strong>@if ($mega['tagline'] !== '')<span>{{ $mega['tagline'] }}</span>@endif</a></div>
                                @endif
                            </div>
                        </div>
                    @elseif ($item['children'])
                        @if ($item['href'])
                            <a href="{{ $item['href'] }}"@if ($item['current']) aria-current="page"@endif>{{ $item['label'] }}</a>
                            <button class="sf-menu__toggle" type="button" aria-expanded="false" aria-controls="sf-sub-{{ $n }}" data-sf-sub><span class="sr-only">More in {{ $item['label'] }}</span><x-icon name="chevron-down" class="" /></button>
                        @else
                            <button class="sf-menu__toggle sf-menu__toggle--label" type="button" aria-expanded="false" aria-controls="sf-sub-{{ $n }}" data-sf-sub>{{ $item['label'] }}<x-icon name="chevron-down" class="" /></button>
                        @endif
                        <ul class="sf-sub" id="sf-sub-{{ $n }}" role="list">
                            @foreach ($item['children'] as $child)
                                <li><a href="{{ $child['href'] }}"@if ($child['current']) aria-current="page"@endif>{{ $child['label'] }}</a></li>
                            @endforeach
                        </ul>
                    @else
                        <a href="{{ $item['href'] }}"@if ($item['current']) aria-current="page"@endif>{{ $item['label'] }}</a>
                    @endif
                </li>
            @endforeach
        </ul>
    </nav>
@endif
