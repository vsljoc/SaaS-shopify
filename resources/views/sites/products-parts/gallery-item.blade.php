{{-- One picture in the product gallery. $i (index or '#'), $image (media_id, alt, thumb) or null for the template. --}}
<li class="cat-pic" data-media-id="{{ $image['media_id'] ?? '' }}">
    <div class="cat-pic__img"><img src="{{ $image['thumb'] ?? '' }}" alt="" width="240" height="240" @if($image) loading="lazy" @endif><span class="cat-pic__main">Main picture</span></div>
    <input type="hidden" data-name="images[#][media_id]" name="images[{{ $i }}][media_id]" value="{{ $image['media_id'] ?? '' }}">
    <label class="sr-only" @if(is_int($i)) for="pic-alt-{{ $i }}" @endif>Describe picture {{ is_int($i) ? $i + 1 : '' }}</label>
    <input class="input" type="text" @if(is_int($i)) id="pic-alt-{{ $i }}" @endif data-name="images[#][alt]" name="images[{{ $i }}][alt]" value="{{ $image['alt'] ?? '' }}" maxlength="200" placeholder="Describe the picture" autocomplete="off">
    <div class="cat-pic__bar">
        <span><button class="cat-ib" type="button" data-move="-1" aria-label="Move earlier" title="Move earlier"><x-catalogue-icon name="left" /></button><button class="cat-ib" type="button" data-move="1" aria-label="Move later" title="Move later"><x-catalogue-icon name="right" /></button></span>
        <button class="cat-ib cat-ib--bad" type="button" data-remove aria-label="Remove from this product" title="Remove"><x-icon name="trash" /></button>
    </div>
</li>
