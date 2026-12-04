{{--
    One picture for a section: the resolved image from $ctx->image(), or a designed placeholder.
    $img (array|null), $alt (fallback alt text when the image has none), $sizes, $eager, $style,
    $ph (placeholder letter or word), $field (the $ctx->edit() attribute of the image field; it goes
    on the picture or, when empty, on the placeholder, so the editor opens the media picker).
--}}
@if ($img)
<img src="{{ $img['url'] }}"@if (($img['srcset'] ?? '') !== '') srcset="{{ $img['srcset'] }}" sizes="{{ $sizes ?? '100vw' }}"@endif alt="{{ filled($img['alt'] ?? '') ? $img['alt'] : ($alt ?? '') }}" width="{{ $img['width'] ?? 800 }}" height="{{ $img['height'] ?? 800 }}"@if ($eager ?? false) fetchpriority="high"@else loading="lazy"@endif decoding="async"@if (! empty($style)) style="{{ $style }}"@endif{!! $field ?? '' !!}>
@else
<span class="sf-ph" aria-hidden="true"{!! $field ?? '' !!}>{{ $ph ?? '' }}</span>
@endif
