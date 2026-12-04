{{-- Team: a portrait, name, role and a short note for each person. --}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    // Without any photo the team is set as names and notes on a rule, rather than empty frames.
    $withPhotos = collect($blocks)->contains(fn (array $b) => $ctx->image($b['settings']['photo'] ?? null) !== null);
@endphp
<section class="sf-section sf-sec-team {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Team"@endif>
    <div class="wrap">
        @if ($heading !== '' || filled($settings['text']))
            <div class="sf-head">
                <div>
                    @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                    @if (filled($settings['text']))<p class="sf-head__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
                </div>
            </div>
        @endif
        <ul class="sf-team{{ $withPhotos ? '' : ' sf-team--text' }}" role="list">
            @foreach ($blocks as $i => $block)
                @php $name = trim((string) ($block['settings']['name'] ?? '')); @endphp
                @continue($name === '')
                <li class="sf-member"{!! $ctx->image($block['settings']['photo'] ?? null) ? '' : $ctx->edit('photo', $i) !!}>
                    @if ($withPhotos)<div class="sf-member__photo">@include('sites.sections.partials.img', ['img' => $ctx->image($block['settings']['photo'] ?? null), 'alt' => $name, 'sizes' => '(min-width: 990px) 25vw, 40vw', 'ph' => V::initial($name), 'field' => $ctx->edit('photo', $i)])</div>@endif
                    <div class="sf-member__text">
                        <h3{!! $ctx->edit('name', $i) !!}>{{ $name }}</h3>
                        @if (filled($block['settings']['role'] ?? ''))<p class="sf-member__role"{!! $ctx->edit('role', $i) !!}>{{ $block['settings']['role'] }}</p>@endif
                        @if (filled($block['settings']['bio'] ?? ''))<p class="sf-member__bio sf-pre"{!! $ctx->edit('bio', $i) !!}>{{ $block['settings']['bio'] }}</p>@endif
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</section>
