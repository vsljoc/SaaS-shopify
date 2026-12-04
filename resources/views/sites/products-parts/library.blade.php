{{-- The media library dialog for picture fields and the product gallery (JSON API: sites.media.*). --}}
<dialog class="dialog cat-lib" id="media-library" aria-labelledby="library-title" data-library
        data-list-url="{{ route('sites.media.index', $site->id) }}" data-upload-url="{{ route('sites.media.store', $site->id) }}">
    <div class="cat-lib__head">
        <div><h2 id="library-title" data-library-title>Add pictures</h2><p>Your media library. A picture uploaded here can be used anywhere on your site.</p></div>
        <button type="button" class="cat-ib" data-library-close aria-label="Close the media library"><x-icon name="close" /></button>
    </div>
    <div class="cat-lib__body">
        <ul class="cat-lib__grid" data-library-grid role="list"></ul>
        <p class="cat-lib__status" data-library-status role="status" aria-live="polite"></p>
        <button type="button" class="btn btn--secondary btn--sm cat-lib__more" data-library-more hidden>Show more pictures</button>
    </div>
    <div class="dialog__foot">
        <span class="cat-lib__count" data-library-count>Choose one or more pictures</span>
        <label class="btn btn--secondary cat-upload"><x-icon name="upload" />Upload<input type="file" accept="image/jpeg,image/png,image/webp" multiple data-library-upload aria-label="Upload pictures to the library"></label>
        <button type="button" class="btn btn--ghost" data-library-close>Cancel</button>
        <button type="button" class="btn" data-library-ok disabled>Add pictures</button>
    </div>
</dialog>
