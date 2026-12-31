{{--
    Time ranges of one day, with buttons to add and remove them. Needs $name (form name, such as
    "days[mon][ranges]"), $ranges and $label (read out for each field). Optional: $keys (default start/end),
    $time (native time fields), $max, $empty (what to say when an open day has no hours), $night (may end after midnight). Without JavaScript one empty row lets you add a range each time you save.
--}}
@php($keys = $keys ?? ['start', 'end'])
@php($time = $time ?? false)
@php($max = $max ?? \App\Services\Calendar\Schedules::MAX_RANGES)
@php($rows = array_values(is_array($ranges) ? $ranges : []))
@php($shown = max(1, count($rows)))
@php($rows = array_slice(array_pad($rows, min($max, $shown + 1), []), 0, $max))
<div class="cal-ranges" data-ranges data-max="{{ $max }}" @if ($empty ?? null) data-empty="{{ $empty }}" @endif @if ($night ?? false) data-night @endif>
    @foreach ($rows as $i => $r)
        <div class="cal-range" data-range @if ($i >= $shown) data-spare @endif>
            <input class="input" @if ($time) type="time" @else type="text" inputmode="numeric" pattern="([01]\d|2[0-3]):[0-5]\d" @endif data-wrong="Write a time like 09:00" name="{{ $name }}[{{ $i }}][{{ $keys[0] }}]" value="{{ is_string($r[$keys[0]] ?? null) ? $r[$keys[0]] : '' }}" placeholder="{{ $i === 0 ? '09:00' : '' }}" aria-label="{{ $label }} from">
            <span aria-hidden="true">–</span>
            <input class="input" @if ($time) type="time" @else type="text" inputmode="numeric" pattern="([01]\d|2[0-3]):[0-5]\d|24:00" @endif data-wrong="Write a time like 17:00" name="{{ $name }}[{{ $i }}][{{ $keys[1] }}]" value="{{ is_string($r[$keys[1]] ?? null) ? $r[$keys[1]] : '' }}" placeholder="{{ $i === 0 ? '17:00' : '' }}" aria-label="{{ $label }} until">
            <button type="button" class="cal-range__x" data-range-remove hidden aria-label="Remove these {{ $label }} hours"><x-icon name="close" /></button>
        </div>
    @endforeach
    <button type="button" class="cal-range__add" data-range-add hidden><x-icon name="plus" />Add hours<span class="sr-only"> on {{ $label }}</span></button>
</div>
