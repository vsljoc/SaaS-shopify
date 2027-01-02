<section class="sale-sec sale-sec--blue"><div class="wrap sale-closing">
    <div><h2>{{ $close[0] }}</h2><p>{{ $close[1] }}</p></div>
    <div class="sale-actions"><a class="btn btn--action btn--lg" href="{{ route('auth.register.show') }}">{{ $cta }}</a><a class="btn btn--lg sale-btn--light" href="{{ url(\App\Platform\FunnelPages::PRICING) }}">See all plans</a></div>
</div></section>
