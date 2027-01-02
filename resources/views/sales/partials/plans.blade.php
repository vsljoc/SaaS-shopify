{{-- Plans on sale. Needs $plans (SalesSite::plans). With two kinds of site, one is shown at a time; that works without a script. --}}
@if ($plans === [])
    <p class="sale-lead">We are setting our plans. You can create an account and design your site now, and choose a plan later.</p>
    <p><a class="btn btn--action btn--lg" href="{{ route('auth.register.show') }}">Create your account</a></p>
@else
<div class="sale-plans">
    @if (count($plans) > 1)
        @foreach ($plans as $kind => $set)<input class="sr-only" type="radio" name="plan-kind" id="kind-{{ $kind }}" value="{{ $kind }}" @checked($loop->first)>@endforeach
        <div class="sale-plans__kinds">@foreach ($plans as $kind => $set)<label for="kind-{{ $kind }}">{{ $set['label'] }}</label>@endforeach</div>
    @endif
    @foreach ($plans as $kind => $set)
    <div class="sale-plans__set" @if (count($plans) > 1) data-kind="{{ $kind }}" @endif>
        @if (! empty($free))
        <article class="sale-plan sale-plan--free">
            <div class="sale-plan__top"><h3>Free</h3></div>
            <p class="sale-plan__for">To try it, without a card and without an end date.</p>
            <p class="sale-plan__price"><strong>₹0</strong></p>
            <ul class="sale-ticks">@foreach ($free as $line)<li><x-icon name="check" /><span>{{ $line }}</span></li>@endforeach</ul>
            <a class="btn btn--lg btn--secondary" href="{{ route('auth.register.show') }}">Start free</a>
        </article>
        @endif
        @foreach ($set['plans'] as $plan)
        <article @class(['sale-plan', 'is-best' => $plan['best']])>
            <div class="sale-plan__top"><h3>{{ $plan['name'] }}</h3>@if ($plan['best'])<span class="badge badge--ok">Recommended</span>@endif</div>
            @if ($plan['summary'])<p class="sale-plan__for">{{ $plan['summary'] }}</p>@endif
            <p class="sale-plan__price"><strong>{{ $plan['price'] }}</strong> {{ $plan['per'] }}</p>
            @if ($plan['year'])<p class="sale-plan__year">{{ $plan['year'] }}</p>@endif
            @if ($plan['lines'])<ul class="sale-ticks">@foreach ($plan['lines'] as $line)<li><x-icon name="check" /><span>{{ $line }}</span></li>@endforeach</ul>@endif
            <a class="btn btn--lg {{ $plan['best'] ? 'btn--action' : 'btn--secondary' }}" href="{{ url('/cart') }}?plan={{ $plan['id'] }}">Choose {{ $plan['name'] }}</a>
        </article>
        @endforeach
    </div>
    @endforeach
</div>
@endif
