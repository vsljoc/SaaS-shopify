{{-- Questions and answers: each question opens its answer (details/summary, no script needed). --}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $beside = $settings['layout'] !== 'stacked';
@endphp
<section class="sf-section sf-sec-faq sf-faq sf-faq--{{ $beside ? 'beside' : 'stacked' }} {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Questions and answers"@endif>
    <div class="wrap sf-faq__grid">
        @if ($heading !== '' || filled($settings['text']))
            <div class="sf-faq__head">
                @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                @if (filled($settings['text']))<p class="sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
            </div>
        @endif
        <div class="sf-faq__list">
            @foreach ($blocks as $i => $block)
                @continue(trim((string) ($block['settings']['question'] ?? '')) === '')
                <details class="sf-faq__item"@if ($ctx->editing) open @endif>
                    <summary><span{!! $ctx->edit('question', $i) !!}>{{ $block['settings']['question'] }}</span><x-icon name="chevron-down" class="sf-faq__icon" /></summary>
                    @if (filled($block['settings']['answer'] ?? ''))<div class="sf-faq__answer"><p class="sf-pre"{!! $ctx->edit('answer', $i) !!}>{{ $block['settings']['answer'] }}</p></div>@endif
                </details>
            @endforeach
        </div>
    </div>
</section>
