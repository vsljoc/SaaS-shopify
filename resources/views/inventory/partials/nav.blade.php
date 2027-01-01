{{-- Inventory tabs and, for people who keep more than one stock, the switcher. Needs $workspace, $workspaces and $tab. --}}
<div class="cal-bar">
    <nav class="tabs" aria-label="Inventory">
        @php($off = ['reorder' => 'inventory.analytics', 'analytics' => 'inventory.analytics', 'purchases' => 'inventory.purchases', 'places' => 'inventory.places', 'prices' => 'inventory.prices'])
        @foreach (['stock' => ['Stock', 'inventory.stock'], 'channels' => ['Stores & marketplaces', 'inventory.channels.index'], 'prices' => ['Prices', 'inventory.prices'], 'orders' => ['Orders', 'inventory.orders'], 'reorder' => ['Reorder', 'inventory.reorder'], 'purchases' => ['Purchases', 'inventory.purchases.index'], 'places' => ['Places', 'inventory.places.index'], 'analytics' => ['Analytics', 'inventory.analytics'], 'history' => ['History', 'inventory.history']] as $key => [$label, $route])
            @continue(isset($off[$key]) && ! app(\App\Services\ToolSwitches::class)->on($off[$key]))
            <a href="{{ route($route, ['workspace' => $workspace->id]) }}" @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <x-account-switch :accounts="$workspaces" :current="$workspace" :action="route('inventory.stock')" />
</div>
@if ($errors->any())<div class="alert alert--bad" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif
