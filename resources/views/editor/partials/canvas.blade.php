{{-- Live preview: the real draft page in an iframe (?editing=1), scaled to fit at Desktop/Tablet/Phone widths. --}}
<main class="ed-canvas" id="ed-canvas" :aria-label="page ? 'Live preview of ' + page.title : 'Live preview'" aria-label="Live preview">
    <div class="ed-stage" x-ref="stage">
        <div class="ed-device" :class="{ 'is-scaled': fit.scaled, 'is-loading': frameLoading }" :style="deviceStyle()">
            <iframe x-ref="frame" x-on:load="frameLoaded()" :title="page ? page.title + ', editable preview' : 'Editable preview'" title="Editable preview"></iframe>
        </div>
        <p class="ed-loading" x-show="loadingPage" x-cloak role="status">Opening the page…</p>
    </div>
    <div class="ed-stale" x-show="previewStale && !saving" x-cloak>
        <span>The preview shows your last save. Save to see this change.</span>
        <button class="btn" type="button" x-on:click="save()">Save draft</button>
    </div>
</main>
