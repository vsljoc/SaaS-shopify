{{-- About text (stores and the creative template). The first paragraph leads. --}}
@if ($isEditorial)
    <section class="sf-section sf-section--surface sf-story" id="about" aria-labelledby="about-title">
        <div class="wrap">
            <h2 class="sf-h2 display" id="about-title">About {{ $brand }}</h2>
            <div>
                <p class="sf-story__text">{{ $aboutParas[0] }}</p>
                @if (count($aboutParas) > 1)
                    <div class="tpl-ed-more tpl-paras">@foreach (array_slice($aboutParas, 1) as $para)<p>{{ $para }}</p>@endforeach</div>
                @endif
            </div>
        </div>
    </section>
@elseif ($isCreative)
    <section class="sf-section sf-story" id="about" aria-labelledby="about-title">
        <div class="wrap">
            <h2 class="sf-h2 display" id="about-title">About {{ $brand }}</h2>
            <div class="tpl-book tpl-paras">@foreach ($aboutParas as $para)<p>{{ $para }}</p>@endforeach</div>
        </div>
    </section>
@else
    <section class="sf-section sf-story" id="about" aria-labelledby="about-title">
        <div class="wrap">
            <h2 class="sf-h2 display" id="about-title">About {{ $brand }}</h2>
            <div class="sf-story__text tpl-paras">@foreach ($aboutParas as $para)<p>{{ $para }}</p>@endforeach</div>
        </div>
    </section>
@endif
