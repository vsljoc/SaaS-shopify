{{-- Hero block, one composition per template. --}}
@if ($isEditorial)
    <section class="sf-hero {{ $heroUrl ? '' : 'tpl-hero--text' }}" aria-labelledby="hero-title">
        <div class="wrap">
            <div class="tpl-ed-hero__text">
                <h1 class="display" id="hero-title" data-len="{{ $headlineLength }}">{{ $content['headline'] }}</h1>
                @if (filled($content['intro'] ?? null))<p>{{ $content['intro'] }}</p>@endif
                <div class="tpl-actions">
                    <a class="sf-btn" href="#shop">Shop the collection</a>
                    @if ($showAbout && $aboutParas)<a class="tpl-textlink" href="#about">Read our story</a>@endif
                </div>
            </div>
            @if ($heroUrl)@include('sites.blocks.hero-media')@endif
        </div>
    </section>
@elseif ($isBusiness)
    <section class="sf-hero tpl-biz-hero {{ $heroUrl ? '' : 'tpl-hero--text' }}" aria-labelledby="hero-title">
        <div class="wrap">
            <h1 class="display" id="hero-title" data-len="{{ $headlineLength }}">{{ $content['headline'] }}</h1>
            <div class="tpl-biz-hero__text">
                @if (filled($content['intro'] ?? null))<p>{{ $content['intro'] }}</p>@endif
                @if ($showContact || $projects->isNotEmpty())
                    <div class="tpl-actions">
                        @if ($showContact)<a class="sf-btn" href="#contact">Start a project</a>@endif
                        @if ($projects->isNotEmpty())<a class="sf-btn sf-btn--ghost" href="#work">See our work</a>@endif
                    </div>
                @endif
            </div>
            @if ($heroUrl)@include('sites.blocks.hero-media')@endif
        </div>
    </section>
@elseif ($isCreative)
    <section class="sf-hero" aria-labelledby="hero-title">
        <div class="wrap">
            <h1 class="display" id="hero-title" data-len="{{ $headlineLength }}">{{ $content['headline'] }}</h1>
            <div class="tpl-cr-hero__foot">
                @if (filled($content['intro'] ?? null))<p>{{ $content['intro'] }}</p>@endif
                @if ($projects->isNotEmpty())<a class="tpl-textlink" href="#work">See selected work</a>@endif
            </div>
            @if ($heroUrl)@include('sites.blocks.hero-media')@endif
        </div>
    </section>
@else
    <section class="sf-hero" aria-labelledby="hero-title">
        <div class="wrap">
            <div>
                <h1 class="display" id="hero-title" data-len="{{ $headlineLength }}">{{ $content['headline'] }}</h1>
                @if (filled($content['intro'] ?? null))<p>{{ $content['intro'] }}</p>@endif
                <a class="sf-btn" href="#shop">Shop the collection <span aria-hidden="true">→</span></a>
            </div>
            @if ($heroUrl)
                @include('sites.blocks.hero-media')
            @else
                <div class="sf-hero__placeholder" aria-hidden="true">{{ $brand }}</div>
            @endif
        </div>
    </section>
@endif
