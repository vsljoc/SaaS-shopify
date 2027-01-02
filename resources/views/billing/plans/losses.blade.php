{{-- What is on and loses money. Needs $losses (App\Services\Billing\PlanCosts::losses). --}}
@if ($losses)
<div class="alert alert--bad" role="alert" style="margin-bottom:20px"><div><strong>{{ count($losses) === 1 ? 'One thing can lose money' : count($losses).' things can lose money' }}</strong><ul style="margin:6px 0 0;padding-left:18px">@foreach ($losses as $loss)<li>{{ $loss['text'] }} <a class="link" href="{{ $loss['url'] }}">Fix it</a></li>@endforeach</ul></div></div>
@endif
