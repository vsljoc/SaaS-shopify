{{-- Inventory tabs and, for people who keep more than one stock, the switcher. Needs $workspace, $workspaces and $tab. --}}
<div class="cal-bar">
    <nav class="tabs" aria-label="Inventory">
        @php($off = ['reorder' => 'inventory.analytics', 'analytics' => 'inventory.analytics', 'purchases' => 'inventory.purchases', 'places' => 'inventory.places', 'prices' => 'inventory.prices'])
        @foreach (['stock' => ['Stock', 'inventory.stock'], 'channels' => ['Stores & marketplaces', 'inventory.channels.index'], 'prices' => ['Prices', 'inventory.prices'], 'orders' => ['Orders', 'inventory.orders'], 'reorder' => ['Reorder', 'inventory.reorder'], 'purchases' => ['Purchases', 'inventory.purchases.index'], 'places' => ['Places', 'inventory.places.index'], 'analytics' => ['Analytics', 'inventory.analytics'], 'history' => ['History', 'inventory.history']] as $key => [$label, $route])
            @continue(isset($off[$key]) && ! app(\App\Services\ToolSwitches::class)->on($off[$key]))
            <a href="{{ route($route, ['workspace' => $workspace->id]) }}" @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if (count($workspaces) > 1)
        <form method="GET" action="{{ route('inventory.stock') }}" class="cal-switch">
            <label class="sr-only" for="inv-workspace">Whose stock</label>
            <select class="select" id="inv-workspace" name="workspace" data-autosubmit>
                @foreach ($workspaces as $w)<option value="{{ $w->id }}" @selected($w->id === $workspace->id)>{{ $w->name }}</option>@endforeach
            </select>
            <noscript><button class="btn btn--secondary">Switch</button></noscript>
        </form>
    @endif
</div>
@if ($errors->any())<div class="alert alert--bad" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif
