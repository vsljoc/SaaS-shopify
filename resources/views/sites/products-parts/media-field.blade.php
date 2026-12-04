{{--
    One picture from the media library: hidden media id, preview, Choose/Remove (script) and a file
    input fallback without script. $field (media id input), $file (file input), $label, $labelId,
    $value (?int), $media (id => summary), $wide (bool), $emptyText, $error (?string).
--}}
@php
    $item = $value ? ($media[$value] ?? null) : null;
    $wide = $wide ?? false;
@endphp
<div class="cat-media{{ $wide ? ' cat-media--wide' : '' }}" data-media-field data-empty-text="{{ $emptyText }}">
    @if ($item)
        <img class="cat-media__img" src="{{ $item['thumb'] ?? $item['url'] }}" alt="" width="160" height="160">
    @else
        <span class="cat-media__img cat-media__img--empty" aria-hidden="true"><x-catalogue-icon name="image" /></span>
    @endif
    <div class="cat-media__body">
        <input type="hidden" name="{{ $field }}" value="{{ $item ? $value : '' }}">
        <p class="cat-media__name">{{ $item ? ($item['name'] ?: ($item['alt'] ?: 'Picture '.$value)) : $emptyText }}</p>
        <div class="cat-media__actions">
            <button class="btn btn--secondary btn--sm" type="button" data-media-choose aria-describedby="{{ $labelId }}">{{ $item ? 'Change picture' : 'Choose picture' }}</button>
            <button class="btn btn--ghost btn--sm" type="button" data-media-clear @unless($item) hidden @endunless>Remove</button>
        </div>
        <input type="file" name="{{ $file }}" accept="image/jpeg,image/png,image/webp" data-media-file aria-labelledby="{{ $labelId }}" @if(!empty($error)) aria-invalid="true" @endif>
    </div>
</div>
