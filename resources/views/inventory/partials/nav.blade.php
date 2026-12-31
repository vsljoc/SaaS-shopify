{{-- Inventory tabs and, for people who keep more than one stock, the switcher. Needs $workspace, $workspaces and $tab. --}}
<div class="cal-bar">
    <nav class="tabs" aria-label="Inventory">
        @foreach (['stock' => ['Stock', 'inventory.stock'], 'channels' => ['Stores & marketplaces', 'inventory.channels.index'], 'orders' => ['Orders', 'inventory.orders'], 'reorder' => ['Reorder', 'inventory.reorder'], 'analytics' => ['Analytics', 'inventory.analytics'], 'history' => ['History', 'inventory.history']] as $key => [$label, $route])
            @continue(in_array($key, ['reorder', 'analytics'], true) && ! app(\App\Services\ToolSwitches::class)->on('inventory.analytics'))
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
