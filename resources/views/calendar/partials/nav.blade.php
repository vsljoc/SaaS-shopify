{{-- Calendar section tabs and the workspace switcher. Needs $workspace, $workspaces and $tab; $manage hides owner-only tabs. --}}
@php($manage = $manage ?? true)
@php($tools = app(\App\Services\ToolSwitches::class))
@php($tabs = array_filter([
    'bookings' => ['Bookings', route('calendar.bookings.index', ['workspace' => $workspace->id])],
    'types' => $manage ? ['Meeting types', route('calendar.event-types.index', ['workspace' => $workspace->id])] : null,
    'availability' => ['My availability', route('calendar.availability', ['workspace' => $workspace->id])],
    'pages' => $manage ? ['Booking pages', route('calendar.pages.index', ['workspace' => $workspace->id])] : null,
    'contacts' => $manage && $tools->on('calendar.contacts') ? ['Contacts', route('calendar.contacts.index', ['workspace' => $workspace->id])] : null,
    'payments' => $manage && $tools->on('calendar.payments') ? ['Payments', route('calendar.payments', ['workspace' => $workspace->id])] : null,
    'insights' => $tools->on('calendar.insights') ? ['Insights', route('calendar.insights', ['workspace' => $workspace->id])] : null,
    'developers' => $manage && $tools->on('calendar.api') ? ['API & webhooks', route('calendar.developers', ['workspace' => $workspace->id])] : null,
]))
<div class="cal-bar">
    <nav class="tabs" aria-label="Calendar">
        @foreach ($tabs as $key => [$label, $url])
            <a href="{{ $url }}" @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if (count($workspaces) > 1)
        <form method="GET" class="cal-switch">
            <label class="sr-only" for="cal-workspace">Workspace</label>
            <select class="select" id="cal-workspace" name="workspace" data-autosubmit>
                @foreach ($workspaces as $w)<option value="{{ $w->id }}" @selected($w->id === $workspace->id)>{{ $w->name }}</option>@endforeach
            </select>
            <noscript><button class="btn btn--secondary">Switch</button></noscript>
        </form>
    @endif
</div>
@if ($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif
