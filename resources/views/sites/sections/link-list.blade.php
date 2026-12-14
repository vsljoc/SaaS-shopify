{{--
    Link directory: entries in columns (one column on phones, two on tablets). An entry with links under
    it is a <details> that opens with a turning chevron; one without is a plain link or plain text.
--}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $sub = $tag === 'h1' ? 'h2' : 'h3';
    $heading = trim((string) ($settings['heading'] ?? ''));
    $columns = max(2, min(4, (int) ($settings['columns'] ?? 3)));
@endphp
<section class="sf-section sf-sec-links {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Links"@endif>
    <div class="wrap">
        @if ($heading !== '' || filled($settings['subheading'] ?? '') || filled($settings['text'] ?? ''))
            <div class="sf-linklist__head">
                @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                @if (filled($settings['subheading'] ?? ''))<p class="sf-linklist__sub"{!! $ctx->edit('subheading') !!}>{{ $settings['subheading'] }}</p>@endif
                @if (filled($settings['text'] ?? ''))<p class="sf-linklist__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
            </div>
        @endif
        <ul class="sf-linklist" role="list" style="--link-cols:{{ $columns }}">
            @foreach ($data['entries'] as $i => $entry)
                <li class="sf-linklist__item">
                    @if ($entry['links'])
                        <details class="sf-linklist__group">
                            <summary><{{ $sub }} class="sf-linklist__title"{!! $ctx->edit('title', $i) !!}>{{ $entry['title'] }}</{{ $sub }}><svg class="sf-linklist__chev" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
                            <ul class="sf-linklist__links" role="list">
                                @foreach ($entry['links'] as $link)<li><a href="{{ $link['url'] }}">{{ $link['label'] }}</a></li>@endforeach
                            </ul>
                        </details>
                    @elseif ($entry['url'])
                        <a class="sf-linklist__plain" href="{{ $entry['url'] }}"><{{ $sub }} class="sf-linklist__title"{!! $ctx->edit('title', $i) !!}>{{ $entry['title'] }}</{{ $sub }}></a>
                    @else
                        <div class="sf-linklist__plain"><{{ $sub }} class="sf-linklist__title"{!! $ctx->edit('title', $i) !!}>{{ $entry['title'] }}</{{ $sub }}></div>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
</section>
