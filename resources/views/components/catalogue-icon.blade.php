@props(['name', 'class' => 'icon'])
@php
    // Catalogue admin icons, drawn like the shared <x-icon> set (24px grid, 1.7 stroke).
    $paths = [
        'categories' => '<rect x="3.5" y="4" width="7" height="5" rx="1.2"/><rect x="13.5" y="10" width="7" height="4.5" rx="1.2"/><rect x="13.5" y="16" width="7" height="4.5" rx="1.2"/><path d="M7 9v9.2h6.5M7 12.2h6.5"/>',
        'collections' => '<rect x="4" y="8.5" width="16" height="11.5" rx="2"/><path d="M6.5 5.5h11M9 2.8h6"/>',
        'up' => '<path d="M6 15l6-6 6 6"/>',
        'down' => '<path d="M6 9l6 6 6-6"/>',
        'left' => '<path d="M15 6l-6 6 6 6"/>',
        'right' => '<path d="M9 6l6 6-6 6"/>',
        'edit' => '<path d="M4 20l4-1 11-11-3-3L5 16z"/><path d="M14 6l3 3"/>',
        'image' => '<rect x="3.5" y="4.5" width="17" height="15" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="M20.5 16l-5-5-9 8.5"/>',
        'library' => '<rect x="3.5" y="6.5" width="13" height="13" rx="2"/><path d="M7.5 3.5h11a2 2 0 0 1 2 2v11"/><path d="M16.5 16l-3.5-3.5-6 6"/>',
    ];
@endphp
<svg {{ $attributes->merge(['class' => $class]) }} viewBox="0 0 24 24" aria-hidden="true" focusable="false">{!! $paths[$name] ?? '' !!}</svg>
