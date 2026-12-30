{{-- Search and filters for bookings. Needs $workspace, $view, $filters, $types, $hosts; $month in the month view. --}}
<form method="GET" action="{{ route('calendar.bookings.index') }}" class="cal-search" role="search" aria-label="Find bookings">
    <input type="hidden" name="workspace" value="{{ $workspace->id }}">
    <input type="hidden" name="view" value="{{ $view }}">
    @isset($month)<input type="hidden" name="month" value="{{ $month->format('Y-m') }}">@endisset
    <div class="field cal-search__q"><label class="sr-only" for="cal-q">Search</label><input class="input" type="search" id="cal-q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Guest name, email, phone or meeting"></div>
    @if ($types->count() > 1)
        <div class="field"><label class="sr-only" for="cal-type">Meeting type</label><select class="select" id="cal-type" name="type" data-autosubmit><option value="">All meeting types</option>@foreach ($types as $id => $title)<option value="{{ $id }}" @selected(($filters['type'] ?? null) === (int) $id)>{{ $title }}</option>@endforeach</select></div>
    @endif
    @if ($hosts->count() > 1)
        <div class="field"><label class="sr-only" for="cal-host">Host</label><select class="select" id="cal-host" name="host" data-autosubmit><option value="">All hosts</option>@foreach ($hosts as $id => $name)<option value="{{ $id }}" @selected(($filters['host'] ?? null) === (int) $id)>{{ $name }}</option>@endforeach</select></div>
    @endif
    <button class="btn btn--secondary">Search</button>
    @if ($filters)<a class="btn btn--ghost" href="{{ route('calendar.bookings.index', ['workspace' => $workspace->id, 'view' => $view]) }}">Clear</a>@endif
</form>
