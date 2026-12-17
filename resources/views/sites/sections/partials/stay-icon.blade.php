{{-- A line icon for the stay search tabs ($icon: a key of Types\StaySearch::ICONS). --}}
<svg class="sf-stay-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
@switch($icon ?? 'bed')
    @case('plane')<path d="M10.5 13.5 3 11l1.2-1.2 7.8.6 4.6-4.6c.8-.8 2.2-.8 2.6-.4.4.4.4 1.8-.4 2.6l-4.6 4.6.6 7.8L13.6 21l-2.5-7.5-3.4 3.4.3 2.4-1 1-1.6-3.2L2.2 15.5l1-1 2.4.3z"/>@break
    @case('car')<path d="M5 16v2.5M19 16v2.5M3.5 16h17v-4.2L18.6 7a1.5 1.5 0 0 0-1.4-1H6.8a1.5 1.5 0 0 0-1.4 1L3.5 11.8zM3.5 11.8h17M7 13.8h1.5M15.5 13.8H17"/>@break
    @case('beach')<path d="M3 20h18M12.5 20 10 8M5 9.5c1.5-3.5 6-5 9.5-3.5M10 8c2.8-1.2 6.3-.4 8 1.8M10 8 6.6 12"/>@break
    @case('train')<path d="M7 3.5h10a2 2 0 0 1 2 2V15a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V5.5a2 2 0 0 1 2-2zM5 10.5h14M8.5 14h.01M15.5 14h.01M8 17l-2 3.5M16 17l2 3.5"/>@break
    @case('bus')<path d="M6 3.5h12a1.5 1.5 0 0 1 1.5 1.5v11.5h-15V5A1.5 1.5 0 0 1 6 3.5zM4.5 11h15M7 16.5V19M17 16.5V19M8 13.8h.01M16 13.8h.01"/>@break
    @case('spa')<path d="M12 20c-4.5 0-8-3-8-7 3 0 6 1.5 8 4 2-2.5 5-4 8-4 0 4-3.5 7-8 7zM12 17c-1.6-2.4-1.6-6.6 0-10 1.6 3.4 1.6 7.6 0 10z"/>@break
    @case('food')<path d="M4 11h16a8 8 0 0 1-16 0zM12 3v3M8.5 4.5 9.5 6.5M15.5 4.5l-1 2"/>@break
    @default<path d="M3 18.5V7M3 14h18v4.5M21 14v-2.5a3 3 0 0 0-3-3h-7V14M7 11.5a1.8 1.8 0 1 0 0-.01"/>
@endswitch
</svg>
