{{-- Bookings by state, and the month view. Needs $workspace, $view, $pendingCount and $filters, which stay on between tabs. --}}
<nav class="tabs cal-subtabs" aria-label="Filter bookings">
    @foreach (\App\Http\Controllers\CalendarBookingController::VIEWS as $key => $label)
        <a href="{{ route('calendar.bookings.index', ['workspace' => $workspace->id, 'view' => $key] + $filters) }}" @if($view === $key) aria-current="page" @endif>{{ $label }}@if($key === 'pending' && $pendingCount) <span class="count">{{ $pendingCount }}</span>@endif</a>
    @endforeach
</nav>
