{{-- Featured project: one project set large with its picture, summary and a link to its page. $data['project']. --}}
@php
    use App\Site\Sections\SectionView as V;
    use App\Support\SiteContent;

    $t = V::tpl($ctx);
    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $project = $data['project'];
    $url = $ctx->demo ? '#'.$id : $ctx->pageUrl('work/'.$project->slug);
    $img = SiteContent::imageUrl($project);
    $titleTag = $heading !== '' ? 'h3' : $tag;
@endphp
<section class="sf-section sf-sec-featured-project sf-fp sf-fp--{{ $settings['image_side'] === 'right' ? 'right' : 'left' }} {{ V::background($settings['background']) }}" id="{{ $id }}" aria-labelledby="{{ $id }}-title">
    <div class="wrap">
        @if ($heading !== '')<div class="sf-head"><{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}></div>@endif
        <article class="sf-fp__card">
            <div class="sf-fp__media sf-work__media" style="--fit:{{ $settings['fit'] === 'contain' ? 'contain' : 'cover' }}">@if ($img)<img src="{{ $img }}" alt="{{ $project->title }}" width="1200" height="900" loading="lazy" decoding="async">@else<span class="sf-card__ph" aria-hidden="true">{{ V::initial($project->title) }}</span>@endif</div>
            <div class="sf-fp__text">
                <{{ $titleTag }} class="sf-fp__title display"@if ($heading === '') id="{{ $id }}-title"@endif>{{ $project->title }}</{{ $titleTag }}>
                @if (filled($project->summary ?? null))<p>{{ $project->summary }}</p>@endif
                @if ($url && filled($settings['button_label']))<a class="{{ $t === 'business' ? 'sf-btn' : 'tpl-textlink' }}" href="{{ $url }}"><span{!! $ctx->edit('button_label') !!}>{{ $settings['button_label'] }}</span><span class="sr-only">: {{ $project->title }}</span></a>@endif
            </div>
        </article>
    </div>
</section>
