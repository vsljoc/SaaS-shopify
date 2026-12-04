{{-- Business: the about text as the practice's approach. Lede on the left, the rest as ruled rows;
     a single paragraph sits on the right of the heading instead. --}}
<section class="sf-section" id="about" aria-labelledby="about-title">
    <div class="wrap tpl-approach">
        @if (count($aboutParas) > 1)
            <div>
                <h2 class="sf-h2 display" id="about-title">Our approach</h2>
                <p class="tpl-approach__lede">{{ $aboutParas[0] }}</p>
            </div>
            <div class="tpl-approach__rows tpl-paras">@foreach (array_slice($aboutParas, 1) as $para)<p>{{ $para }}</p>@endforeach</div>
        @else
            <h2 class="sf-h2 display" id="about-title">Our approach</h2>
            <div class="tpl-approach__rows tpl-paras"><p class="tpl-approach__single">{{ $aboutParas[0] }}</p></div>
        @endif
    </div>
</section>
