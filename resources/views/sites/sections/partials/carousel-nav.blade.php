{{-- Previous / next buttons for a [data-sf-carousel] strip ($track: the strip's id). storefront.js shows and runs them. --}}
<div class="sf-carousel__nav" hidden>
    <button class="sf-round" type="button" data-sf-step="-1" aria-controls="{{ $track }}" aria-label="Previous"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
    <button class="sf-round" type="button" data-sf-step="1" aria-controls="{{ $track }}" aria-label="Next"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
</div>
