{{-- The pages of Parcels in the platform console. Needs $tab. --}}
<nav class="tabs" aria-label="Parcels" style="margin-bottom:20px">
@foreach (['overview' => ['Overview', 'platform.parcels'], 'all' => ['All parcels', 'platform.parcels.all'], 'people' => ['People', 'platform.parcels.people'], 'fees' => ['Fee for each order', 'platform.parcels.fees'], 'couriers' => ['Couriers', 'platform.parcels.couriers'], 'bharatship' => ['BharatShip', 'platform.parcels.bharatship'], 'cash' => ['Cash collected', 'platform.parcels.cash']] as $key => [$label, $route])<a href="{{ route($route) }}" @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>@endforeach
</nav>
@if ($errors->any())<div class="alert alert--bad" style="margin-bottom:20px" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif
