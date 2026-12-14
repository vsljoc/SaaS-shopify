{{--
    Offer countdown: a small line, heading, text, the clock (days, hours, minutes, seconds) and a
    button beside a picture. $data: end (unix seconds), repeat (seconds to add when it runs out: a
    week or a day; 0 for a set date), ended, left [d, h, m, s] at render time, ends_label.
    storefront.js ([data-sf-countdown]) keeps the numbers ticking (not in the editor); without
    script they show the time left when the page was drawn.
--}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $img = $ctx->image($settings['image']);
    $href = filled($settings['button_label']) ? $ctx->href($settings['button_link']) : null;
    $units = ['Days', 'Hours', 'Mins', 'Secs'];
@endphp
<section class="sf-section sf-sec-countdown {{ V::background($settings['background'], 'surface') }}" id="{{ $id }}" aria-labelledby="{{ $id }}-title">
    <div class="wrap">
        <div class="sf-deal{{ $img ? '' : ' sf-deal--text' }}{{ $settings['image_side'] === 'left' ? ' sf-deal--left' : '' }}"{!! $img ? '' : $ctx->edit('image') !!}>
            <div class="sf-deal__body">
                @if (filled($settings['eyebrow']))<p class="sf-deal__eyebrow"{!! $ctx->edit('eyebrow') !!}>{{ $settings['eyebrow'] }}</p>@endif
                <{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $settings['heading'] }}</{{ $tag }}>
                @if (filled($settings['text']))<p class="sf-deal__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
                @if ($data['ended'])
                    <p class="sf-deal__ended"{!! $ctx->edit('ended_text') !!}>{{ $settings['ended_text'] }}</p>
                @else
                    <div class="sf-count" data-sf-countdown data-end="{{ $data['end'] }}" data-repeat="{{ $data['repeat'] }}" data-ended="{{ $settings['ended_text'] }}">
                        <p class="sr-only">Ends {{ $data['ends_label'] }}.</p>
                        <ol class="sf-count__units" role="list" aria-hidden="true">
                            @foreach ($units as $u => $label)
                                <li class="sf-count__unit"><span class="sf-count__num" data-unit="{{ $u }}">{{ str_pad((string) $data['left'][$u], 2, '0', STR_PAD_LEFT) }}</span><span class="sf-count__label">{{ $label }}</span></li>
                            @endforeach
                        </ol>
                    </div>
                @endif
                @if ($href)<a class="sf-btn" href="{{ $href }}"><span{!! $ctx->edit('button_label') !!}>{{ $settings['button_label'] }}</span></a>@endif
            </div>
            @if ($img)
                <div class="sf-deal__media">@include('sites.sections.partials.img', ['img' => $img, 'alt' => '', 'sizes' => '(min-width: 990px) 55vw, 100vw', 'field' => $ctx->edit('image')])</div>
            @endif
        </div>
    </div>
</section>
