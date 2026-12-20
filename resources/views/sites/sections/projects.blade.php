{{--
    Projects: business case studies in white framed cards, creative selected work on a 12-column
    spread. $data: projects (newest first), total (all published).
--}}
@php
    use App\Site\Sections\SectionView as V;
    use App\Support\SiteContent;
    use Illuminate\Support\Str;

    $t = V::tpl($ctx);
    $business = $t === 'business';
    $creative = $t === 'creative';
    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $workClass = ['grid' => '', 'horizontal' => 'tpl-work--rows', 'featured' => 'tpl-work--featured'][$settings['layout']] ?? '';
    if ($settings['layout'] === 'grid' && in_array($settings['columns'] ?? 'auto', ['2', '3', '4'], true)) {
        $workClass .= ' sf-work--cols-'.$settings['columns'];
    }
    $cue = V::cue($settings['card_icon']);
    $cueLabel = trim((string) ($settings['cue_label'] ?? 'Read the case study'));
    // The creative style has only an arrow by the title, unless the owner wrote their own words.
    $ownCue = $creative && $cueLabel !== '' && $cueLabel !== 'Read the case study';
    $fit = $settings['fit'] === 'contain' ? 'contain' : 'cover';
    $total = (int) $data['total'];
    $hasHeadLink = filled($settings['link_label'] ?? '') && $ctx->href($settings['link'] ?? null) !== null;
    $ratio = in_array($settings['ratio'] ?? 'auto', ['portrait', 'tall', 'square', 'landscape', 'wide'], true) ? ' sf-ratio--'.$settings['ratio'] : '';
    $bg = V::background($settings['background'], $business ? 'surface' : '');
@endphp
<section class="sf-section sf-sec-projects {{ $bg }} {{ $creative ? 'tpl-cr-work' : '' }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Projects"@endif>
    <div class="wrap">
        @if ($heading !== '' || $settings['show_count'] || filled($settings['text']) || $hasHeadLink)
            <div class="sf-head">
                @if ($heading !== '' || filled($settings['text']))
                    <div>
                        @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                        @if (filled($settings['text']))<p class="sf-head__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
                    </div>
                @endif
                @if ($settings['show_count'])<p class="tpl-count">{{ $total }} {{ Str::plural('project', $total) }}</p>@endif
                @include('sites.sections.partials.head-link')
            </div>
        @endif
        @if ($settings['layout'] === 'carousel')
            {{-- Carousel: one project large in the middle with its neighbours peeking; its title,
                 summary and link show under it (storefront.js marks the middle one .is-active). --}}
            <div class="sf-carousel sf-carousel--center" data-sf-carousel>
                <ul class="sf-carousel__track" id="{{ $id }}-track" role="list" tabindex="0" aria-label="{{ $heading !== '' ? $heading : 'Projects' }}">
                    @foreach ($data['projects'] as $n => $project)
                        @php
                            $url = $ctx->projectUrl($project);
                            $img = SiteContent::imageUrl($project);
                        @endphp
                        <li class="sf-carousel__slide{{ $n === 0 ? ' is-active' : '' }}">
                            <div class="sf-carousel__media{{ $ratio }}" style="--fit:{{ $fit }}">@if ($img)<img src="{{ $img }}" alt="{{ $project->title }}" width="1600" height="900" loading="lazy" decoding="async">@else<span class="sf-card__ph" aria-hidden="true">{{ V::initial($project->title) }}</span>@endif</div>
                            <div class="sf-carousel__caption">
                                <h3>{{ $project->title }}</h3>
                                @if (filled($project->summary ?? null))<p>{{ $project->summary }}</p>@endif
                                @if ($url)<a class="sf-btn" href="{{ $url }}">@if ($cueLabel === '' || $cueLabel === 'Read the case study')Discover {{ $project->title }}@else{{ $cueLabel }}<span class="sr-only">: {{ $project->title }}</span>@endif</a>@endif
                            </div>
                        </li>
                    @endforeach
                </ul>
                @include('sites.sections.partials.carousel-nav', ['track' => $id.'-track'])
            </div>
        @elseif ($settings['layout'] === 'index')
            {{-- Index: large titles one under the other. On computers the picture floats by the pointer
                 (storefront.js sets --px/--py) or at the right on keyboard focus; on touch screens it
                 sits under the title. --}}
            <ol class="sf-index" role="list" data-sf-index>
                @foreach ($data['projects'] as $project)
                    @php
                        $url = $ctx->projectUrl($project);
                        $img = SiteContent::imageUrl($project);
                    @endphp
                    <li class="sf-index__item">
                        <h3 class="display">@if ($url)<a href="{{ $url }}">{{ $project->title }}</a>@else{{ $project->title }}@endif</h3>
                        @if (filled($project->summary ?? null))<p>{{ $project->summary }}</p>@endif
                        @if ($img)<div class="sf-index__pic" style="--fit:{{ $fit }}"><img src="{{ $img }}" alt="" width="1200" height="900" loading="lazy" decoding="async"></div>@endif
                    </li>
                @endforeach
            </ol>
        @else
        <ul class="sf-work {{ $workClass }}" role="list">
            @foreach ($data['projects'] as $project)
                @php
                    $url = $ctx->projectUrl($project);
                    $img = SiteContent::imageUrl($project);
                @endphp
                <li class="sf-work__item">
                    <div class="sf-work__media{{ $ratio }}" style="--fit:{{ $fit }}">@if ($img)<img src="{{ $img }}" alt="{{ $project->title }}" width="1200" height="900" loading="lazy" decoding="async">@else<span class="sf-card__ph" aria-hidden="true">{{ V::initial($project->title) }}</span>@endif</div>
                    <h3>@if ($url)<a href="{{ $url }}">{{ $project->title }}</a>@else{{ $project->title }}@endif @if ($creative && $cue && ! $ownCue)<span class="tpl-cr-cue" aria-hidden="true">{{ $cue }}</span>@endif</h3>
                    @if (filled($project->summary ?? null))<p>{{ $project->summary }}</p>@endif
                    @if (($business || $ownCue) && $cue && filled($cueLabel))<span class="tpl-cue" aria-hidden="true">{{ $cueLabel }} {{ $cue }}</span>@endif
                </li>
            @endforeach
        </ul>
        @endif
    </div>
</section>
