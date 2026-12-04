{{--
    Text. "Heading beside the text" is each template's about/story composition:
      modern     heading left, paragraphs right
      editorial  heading left, the first paragraph set large, the rest in two columns
      business   "approach": heading and lede left, the other paragraphs as ruled rows right
      creative   heading left, book paragraphs indented rather than spaced
    "Heading above the text" is a reading column for longer pages (policies, FAQs, notes).
--}}
@php
    use App\Site\Sections\SectionView as V;

    $t = V::tpl($ctx);
    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $body = (string) $settings['body'];
    $hasBody = V::hasText($body);
    $beside = $settings['layout'] !== 'stacked';
    [$lede, $rest] = V::lede($body);
    $labelled = $heading !== '' ? ' aria-labelledby="'.e($id).'-title"' : '';
@endphp
@if ($beside && $t === 'business')
    <section class="sf-section sf-sec-rich-text sf-rt {{ V::background($settings['background']) }}" id="{{ $id }}"{!! $labelled !!}>
        <div class="wrap tpl-approach">
            @if ($lede !== '' && V::hasText($rest))
                <div>
                    @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                    <p class="tpl-approach__lede"{!! $ctx->edit('body') !!}>{!! $lede !!}</p>
                </div>
                <div class="tpl-approach__rows tpl-paras sf-prose"{!! $ctx->edit('body') !!}>{!! $rest !!}</div>
            @else
                @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                <div class="tpl-approach__rows tpl-paras sf-prose"{!! $ctx->edit('body') !!}>@if ($lede !== '')<p class="tpl-approach__single">{!! $lede !!}</p>{!! $rest !!}@else{!! $body !!}@endif</div>
            @endif
        </div>
    </section>
@elseif ($beside && $t === 'editorial')
    <section class="sf-section sf-sec-rich-text sf-rt sf-story {{ V::background($settings['background'], 'surface') }}" id="{{ $id }}"{!! $labelled !!}>
        <div class="wrap">
            @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@else<span aria-hidden="true"></span>@endif
            <div{!! $ctx->edit('body') !!}>
                @if ($lede !== '')
                    <p class="sf-story__text">{!! $lede !!}</p>
                    @if (V::hasText($rest))<div class="tpl-ed-more tpl-paras sf-prose">{!! $rest !!}</div>@endif
                @else
                    <div class="tpl-ed-more tpl-paras sf-prose">{!! $body !!}</div>
                @endif
            </div>
        </div>
    </section>
@elseif ($beside)
    <section class="sf-section sf-sec-rich-text sf-rt sf-story {{ V::background($settings['background']) }}" id="{{ $id }}"{!! $labelled !!}>
        <div class="wrap">
            @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@else<span aria-hidden="true"></span>@endif
            <div class="{{ $t === 'creative' ? 'tpl-book' : 'sf-story__text' }} tpl-paras sf-prose"{!! $ctx->edit('body') !!}>{!! $body !!}</div>
        </div>
    </section>
@else
    <section class="sf-section sf-sec-rich-text sf-rt sf-rt--column sf-rt--{{ $settings['width'] === 'wide' ? 'wide' : 'narrow' }} sf-rt--{{ $settings['align'] === 'center' ? 'center' : 'left' }} {{ V::background($settings['background']) }}" id="{{ $id }}"{!! $labelled !!}>
        <div class="wrap">
            <div class="sf-rt__inner">
                @if ($heading !== '')<{{ $tag }} class="sf-rt__title display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                @if ($hasBody)<div class="sf-prose sf-rt__body"{!! $ctx->edit('body') !!}>{!! $body !!}</div>@endif
            </div>
        </div>
    </section>
@endif
