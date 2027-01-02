{{-- The filters above a list of parcels. Needs $find; an optional $storeField. --}}
<form class="toolbar act-find" method="GET" data-filters>
    @isset($find['show'])<input type="hidden" name="show" value="{{ $find['show'] }}">@endisset
    <div class="field"><label class="label" for="q">Find</label><input class="input" id="q" name="q" type="search" maxlength="80" value="{{ $find['q'] ?? '' }}" placeholder="Order, tracking number, city or pincode"></div>
    @isset($storeField)<div class="field"><label class="label" for="store">Store</label><input class="input" id="store" name="store" type="search" maxlength="80" value="{{ $storeField }}" placeholder="Name of a store"></div>@endisset
    <div class="field"><label class="label" for="courier">Courier</label><select class="select" id="courier" name="courier"><option value="">All</option>@foreach (\App\Platform\CourierCatalog::all() as $key => $c)<option value="{{ $key }}" @selected(($find['courier'] ?? '') === $key)>{{ $c['label'] }}</option>@endforeach</select></div>
    <div class="field"><label class="label" for="pay">Payment</label><select class="select" id="pay" name="pay"><option value="">All</option><option value="prepaid" @selected(($find['pay'] ?? '') === 'prepaid')>Prepaid</option><option value="cod" @selected(($find['pay'] ?? '') === 'cod')>Cash on delivery</option></select></div>
    <div class="field"><label class="label" for="from">Sent from</label><input class="input" id="from" name="from" type="date" value="{{ $find['from'] ?? '' }}"></div>
    <div class="field"><label class="label" for="to">To</label><input class="input" id="to" name="to" type="date" value="{{ $find['to'] ?? '' }}"></div>
    <button class="btn btn--secondary">Show</button>
</form>
<nav class="tabs" aria-label="Where the parcels are" style="margin-bottom:12px">
    @php($rest = array_diff_key(request()->query(), ['show' => 1, 'page' => 1]))
    <a href="{{ url()->current().($rest ? '?'.http_build_query($rest) : '') }}" @if (! isset($find['show'])) aria-current="page" @endif>All <span class="count">{{ $counts['all'] }}</span></a>
    @foreach (\App\Shipping\ParcelStates::GROUPS as $key => [$label])
    <a href="{{ url()->current().'?'.http_build_query($rest + ['show' => $key]) }}" @if (($find['show'] ?? '') === $key) aria-current="page" @endif>{{ $label }} <span class="count {{ $key === 'attention' && $counts[$key] > 0 ? 'count--due' : '' }}">{{ $counts[$key] }}</span></a>
    @endforeach
</nav>
