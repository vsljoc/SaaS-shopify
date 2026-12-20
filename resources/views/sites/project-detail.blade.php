{{--
    Project page for the two website templates (/work/{slug}).
    Business: a case study with a sticky enquiry panel and two more case studies.
    Creative: a large title, the picture on a mount, the story, then the next project.
    Data: $ctx, $site, $content, $template, $project; optional $nextProject, $moreProjects and
    $links (App\Site\Projects\ProjectLinks: the list it belongs to, and the site's form with this
    project's title in it). Without a form on the site the button writes an email.
--}}
@extends('layouts.storefront')

@section('title', $project->title)
@section('description', $project->summary)

@php
    $isBusiness = ($template['style'] ?? $template['key']) === 'dynamic-business-professional';
    $email = (string) ($content['contact_email'] ?? '');
    $showContact = (bool) ($content['show_contact'] ?? true) && $email !== '';
    $fit = ($content['image_fit'] ?? 'cover') === 'contain' ? 'contain' : 'cover';
    $paras = \App\Support\SiteContent::paragraphs($project->body);
    $img = \App\Support\SiteContent::imageUrl($project);
    $nextProject = $nextProject ?? null;
    $moreProjects = $moreProjects ?? collect();
    $links = ($links ?? []) + ['list' => null, 'heading' => '', 'cue' => '', 'ask' => null];
    $listUrl = $links['list'] ?? $ctx->pageUrl();
    $listName = $links['heading'] !== '' ? $links['heading'] : ($isBusiness ? 'Case studies' : 'Selected work');
    $cue = $links['cue'] !== '' ? $links['cue'] : 'Read more';
    $ask = $links['ask'];
@endphp

@section('content')
@if ($isBusiness)
    <article class="sf-article" aria-labelledby="project-title">
        <div class="wrap">
            <nav class="sf-crumbs" aria-label="Breadcrumb"><a href="{{ $listUrl }}">{{ $listName }}</a><span aria-hidden="true">/</span><span aria-current="page">{{ $project->title }}</span></nav>
            <h1 class="display" id="project-title">{{ $project->title }}</h1>
            <p class="sf-article__lead">{{ $project->summary }}</p>
            @if ($img)
                <div class="sf-article__media" style="--fit:{{ $fit }}"><img src="{{ $img }}" alt="{{ $project->title }}" width="2000" height="1400"></div>
            @endif
            <div class="{{ $paras !== [] ? 'tpl-case' : '' }}">
                @if ($paras !== [])<div class="sf-article__body tpl-paras">@foreach ($paras as $para)<p>{{ $para }}</p>@endforeach</div>@endif
                @if ($ask || $showContact)
                    <aside class="tpl-case__aside" aria-labelledby="aside-title">
                        <div class="sf-panel">
                            @if ($ask)
                                <h2 id="aside-title">Interested in this one?</h2>
                                <p>Send us a message. It will already say which one you mean.</p>
                                <a class="sf-btn sf-btn--block" href="{{ $ask }}">Ask about this</a>
                            @else
                                <h2 id="aside-title">Planning something similar?</h2>
                                <p>Tell us what you need and when you hope to begin, and we will reply by email.</p>
                                <a class="sf-btn sf-btn--block" href="mailto:{{ $email }}">Write to us</a>
                            @endif
                            @if ($showContact)<a class="sf-contact__line" href="mailto:{{ $email }}">{{ $email }}</a>@endif
                        </div>
                    </aside>
                @endif
            </div>
        </div>
    </article>

    @if ($moreProjects->isNotEmpty())
        <section class="sf-section sf-section--surface" aria-labelledby="more-title">
            <div class="wrap">
                <div class="sf-head"><h2 class="sf-h2 display" id="more-title">Have a look at these too</h2><a class="tpl-textlink" href="{{ $listUrl }}">See all</a></div>
                <ul class="sf-work" role="list">
                    @foreach ($moreProjects as $other)
                        @php $otherImg = \App\Support\SiteContent::imageUrl($other); @endphp
                        <li class="sf-work__item">
                            <div class="sf-work__media" style="--fit:{{ $fit }}">@if ($otherImg)<img src="{{ $otherImg }}" alt="{{ $other->title }}" width="1200" height="900" loading="lazy">@else<span class="sf-card__ph" aria-hidden="true">{{ mb_strtoupper(mb_substr($other->title, 0, 1)) }}</span>@endif</div>
                            <h3><a href="{{ $ctx->projectUrl($other) ?? $listUrl }}">{{ $other->title }}</a></h3>
                            <p>{{ $other->summary }}</p>
                            <span class="tpl-cue" aria-hidden="true">{{ $cue }} →</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif
@else
    <article class="sf-article" aria-labelledby="project-title">
        <div class="wrap">
            <nav class="sf-crumbs" aria-label="Breadcrumb"><a href="{{ $listUrl }}">{{ $listName }}</a><span aria-hidden="true">/</span><span aria-current="page">{{ $project->title }}</span></nav>
            <h1 class="display" id="project-title">{{ $project->title }}</h1>
            <p class="sf-article__lead">{{ $project->summary }}</p>
            @if ($img)
                <div class="sf-article__media" style="--fit:{{ $fit }}"><img src="{{ $img }}" alt="{{ $project->title }}" width="2000" height="1400"></div>
            @endif
            @if ($paras !== [])
                <div class="tpl-cr-body">
                    <div class="sf-article__body tpl-paras">@foreach ($paras as $para)<p>{{ $para }}</p>@endforeach</div>
                </div>
            @endif
        </div>
    </article>

    @if ($nextProject)
        @php $nextImg = \App\Support\SiteContent::imageUrl($nextProject); @endphp
        <div class="wrap">
            <a class="tpl-next" href="{{ $ctx->projectUrl($nextProject) ?? $listUrl }}" aria-label="Next project: {{ $nextProject->title }}">
                <span><span class="tpl-next__title">{{ $nextProject->title }}</span><span class="tpl-next__label">Next project →</span></span>
                @if ($nextImg)<span class="tpl-next__media"><img src="{{ $nextImg }}" alt="" width="800" height="1000" loading="lazy"></span>@endif
            </a>
        </div>
    @endif

    @if ($ask || $showContact)
        <section class="sf-section tpl-cr-contact" id="contact" aria-labelledby="contact-title">
            <div class="wrap">
                @if ($ask)
                    <h2 id="contact-title">Want something like this?</h2>
                    <a class="sf-btn" style="margin-top:20px" href="{{ $ask }}">Ask about this</a>
                @else
                    <h2 id="contact-title">Have a project in mind? Write to</h2>
                    <a class="sf-contact__line display" href="mailto:{{ $email }}">{{ $email }}</a>
                @endif
            </div>
        </section>
    @endif
@endif
@endsection
