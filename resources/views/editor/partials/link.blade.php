{{-- Link picker: {kind: none|page|url, page, url}, and on stores {kind: category|collection|product, id}.
     $lk = JS expression of the link object, $lid = id prefix expression, $lerr = error key expression.
     Used by link fields and menu items. --}}
<div class="ed-linkpick">
    <div class="seg">
        <label><input type="radio" :name="{{ $lid }} + '-kind'" value="none" :checked="{{ $lk }}.kind === 'none'" x-on:change="setLinkKind({{ $lk }}, 'none', {{ $lerr }})"><span>None</span></label>
        <label><input type="radio" :name="{{ $lid }} + '-kind'" value="page" :checked="{{ $lk }}.kind === 'page'" x-on:change="setLinkKind({{ $lk }}, 'page', {{ $lerr }})"><span>Page</span></label>
        <label><input type="radio" :name="{{ $lid }} + '-kind'" value="url" :checked="{{ $lk }}.kind === 'url'" x-on:change="setLinkKind({{ $lk }}, 'url', {{ $lerr }})"><span>Web address</span></label>
    </div>
    <template x-if="isStore()">
        <div class="seg" style="margin-top:4px">
            <label><input type="radio" :name="{{ $lid }} + '-kind'" value="category" :checked="{{ $lk }}.kind === 'category'" x-on:change="setLinkKind({{ $lk }}, 'category', {{ $lerr }})"><span>Category</span></label>
            <label><input type="radio" :name="{{ $lid }} + '-kind'" value="collection" :checked="{{ $lk }}.kind === 'collection'" x-on:change="setLinkKind({{ $lk }}, 'collection', {{ $lerr }})"><span>Collection</span></label>
            <label><input type="radio" :name="{{ $lid }} + '-kind'" value="product" :checked="{{ $lk }}.kind === 'product'" x-on:change="setLinkKind({{ $lk }}, 'product', {{ $lerr }})"><span>Product</span></label>
        </div>
    </template>
    <template x-if="{{ $lk }}.kind === 'page'">
        <div>
            <label class="sr-only" :for="{{ $lid }} + '-page'">Page to link to</label>
            <select class="select" :id="{{ $lid }} + '-page'" x-on:change="{{ $lk }}.page = Number($event.target.value); clearErr({{ $lerr }}); touch('link:' + {{ $lerr }}); previewStale = true">
                <template x-for="p in pages" :key="p.id"><option :value="p.id" x-text="p.title + (p.visible ? '' : ' (hidden)')" :selected="p.id === {{ $lk }}.page"></option></template>
            </select>
        </div>
    </template>
    <template x-if="{{ $lk }}.kind === 'url'">
        <div>
            <label class="sr-only" :for="{{ $lid }} + '-url'">Web address</label>
            <input class="input" type="text" inputmode="url" autocapitalize="off" spellcheck="false" maxlength="500" placeholder="/products or https://…"
                   :id="{{ $lid }} + '-url'" x-model="{{ $lk }}.url"
                   x-on:input="clearErr({{ $lerr }}); touch('link:' + {{ $lerr }}); previewStale = true"
                   :aria-invalid="linkUrlProblem({{ $lk }}) ? 'true' : false" :aria-describedby="{{ $lid }} + '-url-hint'">
            <p class="hint" :id="{{ $lid }} + '-url-hint'" :class="{ error: linkUrlProblem({{ $lk }}) }" x-text="linkUrlProblem({{ $lk }}) || 'A path such as /products, or an address starting with https://, mailto: or tel:'"></p>
        </div>
    </template>
    <template x-if="{{ $lk }}.kind === 'category'">
        <div>
            <label class="sr-only" :for="{{ $lid }} + '-category'">Category to link to</label>
            <select class="select" :id="{{ $lid }} + '-category'" x-show="categories.length" x-on:change="setLinkId({{ $lk }}, $event.target.value, {{ $lerr }})">
                <option value="" :selected="!{{ $lk }}.id">Choose a category</option>
                <template x-for="c in categories" :key="c.id"><option :value="c.id" x-text="c.label + (c.visible ? '' : ' (hidden)')" :selected="c.id === {{ $lk }}.id"></option></template>
            </select>
            <p class="hint" x-show="!categories.length">No categories yet. Add them under Categories in the site admin, then link to them here.</p>
            <p class="hint" x-show="categories.length">In the header menu, a category with sub-categories opens a large menu of them.</p>
        </div>
    </template>
    <template x-if="{{ $lk }}.kind === 'collection'">
        <div>
            <label class="sr-only" :for="{{ $lid }} + '-collection'">Collection to link to</label>
            <select class="select" :id="{{ $lid }} + '-collection'" x-show="collections.length" x-on:change="setLinkId({{ $lk }}, $event.target.value, {{ $lerr }})">
                <option value="" :selected="!{{ $lk }}.id">Choose a collection</option>
                <template x-for="c in collections" :key="c.id"><option :value="c.id" x-text="c.name + (c.status === 'published' ? '' : ' (draft)')" :selected="c.id === {{ $lk }}.id"></option></template>
            </select>
            <p class="hint" x-show="!collections.length">No collections yet. Add them under Collections in the site admin.</p>
        </div>
    </template>
    <template x-if="{{ $lk }}.kind === 'product'">
        <div x-init="if ({{ $lk }}.id) loadProducts([{{ $lk }}.id])">
            <template x-if="{{ $lk }}.id">
                <div class="ed-prod">
                    <template x-if="productInfo({{ $lk }}.id) && productInfo({{ $lk }}.id).thumb"><img class="ed-prod__thumb" :src="productInfo({{ $lk }}.id).thumb" alt=""></template>
                    <template x-if="!(productInfo({{ $lk }}.id) && productInfo({{ $lk }}.id).thumb)"><span class="ed-prod__thumb" aria-hidden="true"></span></template>
                    <span class="ed-prod__text"><span class="ed-prod__name" x-text="productInfo({{ $lk }}.id) ? productInfo({{ $lk }}.id).name : 'Product #' + {{ $lk }}.id"></span><span class="ed-prod__meta" x-text="productMeta(productInfo({{ $lk }}.id))"></span></span>
                </div>
            </template>
            <div class="ed-search" style="margin-top:6px">
                <svg class="icon" aria-hidden="true"><use href="#i-search"/></svg>
                <label class="sr-only" :for="{{ $lid }} + '-product'" x-text="{{ $lk }}.id ? 'Search for another product' : 'Search your products'"></label>
                <input class="input" type="search" :id="{{ $lid }} + '-product'" autocomplete="off" :placeholder="{{ $lk }}.id ? 'Search for another product' : 'Search your products'" :aria-controls="{{ $lid }} + '-product-results'"
                       :value="lsearch.key === {{ $lid }} ? lsearch.q : ''"
                       x-on:focus="if (lsearch.key !== {{ $lid }}) { lsearch.q = ''; lsearch.results = []; searchLinkProducts({{ $lid }}); }"
                       x-on:input="lsearch.q = $event.target.value; searchLinkProducts({{ $lid }})">
            </div>
            <template x-if="lsearch.key === {{ $lid }}">
                <div aria-live="polite">
                    <p class="ed-results__note" x-show="lsearch.loading">Searching…</p>
                    <p class="ed-results__note" x-show="!lsearch.loading && lsearch.error" x-text="lsearch.error"></p>
                    <p class="ed-results__note" x-show="!lsearch.loading && !lsearch.error && !lsearch.results.length" x-text="lsearch.q ? 'No products match “' + lsearch.q + '”.' : 'No products yet.'"></p>
                    <ul class="ed-results" :id="{{ $lid }} + '-product-results'" role="list" aria-label="Matching products" x-show="lsearch.results.length">
                        <template x-for="pid in lsearch.results" :key="pid">
                            <li><button class="ed-result" type="button" :aria-pressed="{{ $lk }}.id === pid" x-on:click="setLinkId({{ $lk }}, pid, {{ $lerr }}); lsearch.key = null">
                                <template x-if="productInfo(pid) && productInfo(pid).thumb"><img class="ed-prod__thumb" :src="productInfo(pid).thumb" alt=""></template>
                                <template x-if="!(productInfo(pid) && productInfo(pid).thumb)"><span class="ed-prod__thumb" aria-hidden="true"></span></template>
                                <span class="ed-prod__text"><span class="ed-prod__name" x-text="productInfo(pid) ? productInfo(pid).name : 'Product #' + pid"></span><span class="ed-prod__meta" x-text="productMeta(productInfo(pid))"></span></span>
                                <span class="ed-result__tick"><svg class="icon" aria-hidden="true"><use :href="{{ $lk }}.id === pid ? '#i-check' : '#i-plus'" href="#i-plus"/></svg></span>
                            </button></li>
                        </template>
                    </ul>
                </div>
            </template>
            <p class="hint">A product that is not published links nowhere on the live site.</p>
        </div>
    </template>
</div>
