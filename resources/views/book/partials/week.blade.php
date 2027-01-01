{{--
    One week of times as plain links, so booking works without JavaScript.
    Needs $calendar, $selected (a start or null) and $link: fn(array $query) => url. In a frame ($embed) a time opens in a new tab.
--}}
<div class="bk-week">
    <div class="bk-week__nav">
        @if ($calendar['week'] > 0)<a class="btn btn--secondary" href="{{ $link(['week' => $calendar['week'] - 1]) }}" rel="nofollow"><x-icon name="arrow-left" /><span class="sr-only">Previous week</span></a>@else<span></span>@endif
        <strong>{{ \Illuminate\Support\Carbon::parse(array_key_first($calendar['days']))->format('j M') }} – {{ \Illuminate\Support\Carbon::parse(array_key_last($calendar['days']))->format('j M Y') }}</strong>
        @if ($calendar['week'] < $calendar['lastWeek'])<a class="btn btn--secondary" href="{{ $link(['week' => $calendar['week'] + 1]) }}" rel="nofollow"><x-icon name="arrow-right" /><span class="sr-only">Next week</span></a>@else<span></span>@endif
    </div>
    @if ($calendar['count'] === 0)
        <p class="bk-empty">No free times this week.@if ($calendar['week'] < $calendar['lastWeek']) <a class="link" href="{{ $link(['week' => $calendar['week'] + 1]) }}" rel="nofollow">Try next week</a>.@endif</p>
    @endif
    <div class="bk-days">
    @foreach ($calendar['days'] as $day => $slots)
        @if ($slots)
        <section class="bk-day" aria-label="{{ \Illuminate\Support\Carbon::parse($day)->format('l j F') }}">
            <h3>{{ \Illuminate\Support\Carbon::parse($day)->format('D') }} <span>{{ \Illuminate\Support\Carbon::parse($day)->format('j M') }}</span></h3>
            <ul>
            @foreach ($slots as $s)
                <li><a @class(['bk-slot', 'is-selected' => $selected === $s['start']]) href="{{ $link(['start' => $s['start'], 'week' => $calendar['week']]) }}#bk-form" @if ($embed ?? false) target="_blank" rel="noopener nofollow" @else rel="nofollow" @endif @if($selected === $s['start']) aria-current="true" @endif>{{ $s['time'] }}@if($s['seatsLeft'] !== null)<small>{{ $s['seatsLeft'] }} left</small>@endif</a></li>
            @endforeach
            </ul>
        </section>
        @endif
    @endforeach
    </div>
</div>
