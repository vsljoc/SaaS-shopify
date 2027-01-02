{{-- What is in the cart and what it costs. Needs $cart (SalesCart::read). --}}
@use('App\Support\Money')
<ul role="list" class="buy-lines">@foreach ($cart['lines'] as $line)<li><span>{{ $line['name'] }}@if ($line['once'])<small>Paid once</small>@endif</span><b>{{ Money::format($line['amount']) }}</b></li>@endforeach</ul>
<p class="buy-total"><span>Total</span><b>{{ Money::format($cart['total']) }}</b></p>
