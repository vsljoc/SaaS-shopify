{{-- Small outline glyphs for the catalogue pages that the shared icon set does not have. $name: filter, sort, close, left, arrow. --}}
@php
    $paths = [
        'filter' => '<path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="17" r="2"/>',
        'sort' => '<path d="M7 5v14M4 16l3 3 3-3M17 19V5M14 8l3-3 3 3"/>',
        'close' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'left' => '<path d="M15 6l-6 6 6 6"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
    ];
@endphp
<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">{!! $paths[$name] ?? '' !!}</svg>
