{{-- Testimonials: short quotes with the person's name and role or city. --}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $quotes = array_values(array_filter($blocks, static fn (array $b) => trim((string) ($b['settings']['quote'] ?? '')) !== ''));
@endphp
<section class="sf-section sf-sec-testimonials sf-quotes-sec {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Testimonials"@endif>
    <div class="wrap">
        @if ($heading !== '')<div class="sf-head"><{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}></div>@endif
        <ul class="sf-quotes sf-quotes--{{ min(count($blocks), 3) }}" role="list">
            @foreach ($blocks as $i => $block)
                @continue(trim((string) ($block['settings']['quote'] ?? '')) === '')
                <li>
                    <figure class="sf-quote">
                        <blockquote><p class="sf-pre"{!! $ctx->edit('quote', $i) !!}>{{ $block['settings']['quote'] }}</p></blockquote>
                        @if (filled($block['settings']['name'] ?? '') || filled($block['settings']['role'] ?? ''))
                            <figcaption>
                                @if (filled($block['settings']['name'] ?? ''))<strong{!! $ctx->edit('name', $i) !!}>{{ $block['settings']['name'] }}</strong>@endif
                                @if (filled($block['settings']['role'] ?? ''))<span{!! $ctx->edit('role', $i) !!}>{{ $block['settings']['role'] }}</span>@endif
                            </figcaption>
                        @endif
                    </figure>
                </li>
            @endforeach
        </ul>
    </div>
</section>
