{{-- One generated setting, from a field definition (App\Site\Sections\Field::toArray).
     Expects `row` in the Alpine scope: {f: definition, obj: the settings object, path: frame path, err: error key, id}. --}}
<div class="ed-field">
    {{-- Text and long text: plain, counted against the field's max --}}
    <template x-if="row.f.type === 'text' || row.f.type === 'textarea'">
        <div class="field">
            <div class="ed-label-row">
                <label class="label" :for="row.id"><span x-text="row.f.label"></span></label>
                <span class="ed-count" x-show="row.f.max" :class="{ 'is-over': len(row) > row.f.max }" x-text="len(row) + ' / ' + row.f.max" aria-hidden="true"></span>
            </div>
            <p class="error" :id="row.id + '-err'" x-show="err(row.err)" x-text="err(row.err)"></p>
            <template x-if="row.f.type === 'text'">
                <input class="input" type="text" :id="row.id" :maxlength="row.f.max" :required="!!row.f.required" x-model="row.obj[row.f.key]" x-on:input="fieldInput(row)" :aria-invalid="err(row.err) ? 'true' : false" :aria-describedby="described(row)">
            </template>
            <template x-if="row.f.type === 'textarea'">
                <textarea class="textarea" rows="3" :id="row.id" :maxlength="row.f.max" :required="!!row.f.required" x-model="row.obj[row.f.key]" x-on:input="fieldInput(row)" :aria-invalid="err(row.err) ? 'true' : false" :aria-describedby="described(row)"></textarea>
            </template>
            <p class="hint" :id="row.id + '-hint'" x-show="row.f.help" x-text="row.f.help"></p>
        </div>
    </template>

    {{-- Rich text: a small toolbar over an editable area; the server sanitises the HTML --}}
    <template x-if="row.f.type === 'richtext'">
        <div class="field">
            <p class="label" :id="row.id + '-label'" x-text="row.f.label"></p>
            <p class="error" :id="row.id + '-err'" x-show="err(row.err)" x-text="err(row.err)"></p>
            <div class="ed-rte" :class="{ 'is-invalid': err(row.err) }">
                {{-- Toolbar (STYLE.md §5): one tab stop, arrow keys move along it. Buttons keep the text selection (mousedown.prevent). --}}
                <div class="ed-rte__tools">
                <div class="ed-rte__bar" role="toolbar" :aria-label="'Formatting for ' + row.f.label" :aria-controls="row.id"
                     x-init="$el.querySelectorAll('button').forEach((b, i) => { b.tabIndex = i ? -1 : 0; })" x-on:keydown="rteBarKey($event)" x-on:focusin="rteBarFocus($event)">
                    <span class="ed-rte__grp">
                        <button type="button" x-on:mousedown.prevent x-on:click="rteCmd('b', areaOf($el))" :aria-pressed="rteFor === row.id && rte.bold ? 'true' : 'false'" title="Bold (Ctrl+B)"><span aria-hidden="true">B</span><span class="sr-only">Bold</span></button>
                        <button type="button" x-on:mousedown.prevent x-on:click="rteCmd('i', areaOf($el))" :aria-pressed="rteFor === row.id && rte.italic ? 'true' : 'false'" title="Italic (Ctrl+I)"><i aria-hidden="true">I</i><span class="sr-only">Italic</span></button>
                        <button type="button" x-on:mousedown.prevent x-on:click="rteCmd('u', areaOf($el))" :aria-pressed="rteFor === row.id && rte.underline ? 'true' : 'false'" title="Underline (Ctrl+U)"><u aria-hidden="true">U</u><span class="sr-only">Underline</span></button>
                        <button type="button" x-on:mousedown.prevent x-on:click="rteCmd('s', areaOf($el))" :aria-pressed="rteFor === row.id && rte.strike ? 'true' : 'false'" title="Strikethrough"><s aria-hidden="true">S</s><span class="sr-only">Strikethrough</span></button>
                        <button type="button" x-on:mousedown.prevent x-on:click="rteLink(row, areaOf($el))" :aria-expanded="linkBar.open === row.id ? 'true' : 'false'" title="Link (Ctrl+K)"><svg class="icon" aria-hidden="true"><use href="#i-link"/></svg><span class="sr-only">Link</span></button>
                    </span>
                    <span class="ed-rte__grp">
                        <button type="button" x-on:mousedown.prevent x-on:click="rteCmd('h2', areaOf($el))" :aria-pressed="rteFor === row.id && rte.h2 ? 'true' : 'false'" title="Heading 2"><span class="ed-rte__txt" aria-hidden="true">H2</span><span class="sr-only">Heading 2</span></button>
                        <button type="button" x-on:mousedown.prevent x-on:click="rteCmd('h3', areaOf($el))" :aria-pressed="rteFor === row.id && rte.h3 ? 'true' : 'false'" title="Heading 3"><span class="ed-rte__txt" aria-hidden="true">H3</span><span class="sr-only">Heading 3</span></button>
                        <button type="button" x-on:mousedown.prevent x-on:click="rteCmd('quote', areaOf($el))" :aria-pressed="rteFor === row.id && rte.quote ? 'true' : 'false'" title="Quote"><svg class="icon" aria-hidden="true"><use href="#i-quote"/></svg><span class="sr-only">Quote</span></button>
                    </span>
                    <span class="ed-rte__grp">
                        <button type="button" x-on:mousedown.prevent x-on:click="rteCmd('ul', areaOf($el))" :aria-pressed="rteFor === row.id && rte.ul ? 'true' : 'false'" title="Bulleted list"><svg class="icon" aria-hidden="true"><use href="#i-ul"/></svg><span class="sr-only">Bulleted list</span></button>
                        <button type="button" x-on:mousedown.prevent x-on:click="rteCmd('ol', areaOf($el))" :aria-pressed="rteFor === row.id && rte.ol ? 'true' : 'false'" title="Numbered list"><svg class="icon" aria-hidden="true"><use href="#i-ol"/></svg><span class="sr-only">Numbered list</span></button>
                    </span>
                    <span class="ed-rte__grp">
                        <button type="button" x-on:mousedown.prevent x-on:click="rteCmd('left', areaOf($el))" :aria-pressed="rteFor === row.id && rte.align === 'left' ? 'true' : 'false'" title="Align left"><svg class="icon" aria-hidden="true"><use href="#i-align-left"/></svg><span class="sr-only">Align left</span></button>
                        <button type="button" x-on:mousedown.prevent x-on:click="rteCmd('center', areaOf($el))" :aria-pressed="rteFor === row.id && rte.align === 'center' ? 'true' : 'false'" title="Align centre"><svg class="icon" aria-hidden="true"><use href="#i-align-center"/></svg><span class="sr-only">Align centre</span></button>
                        <button type="button" x-on:mousedown.prevent x-on:click="rteCmd('right', areaOf($el))" :aria-pressed="rteFor === row.id && rte.align === 'right' ? 'true' : 'false'" title="Align right"><svg class="icon" aria-hidden="true"><use href="#i-align-right"/></svg><span class="sr-only">Align right</span></button>
                    </span>
                    <span class="ed-rte__grp">
                        <button type="button" :data-pop-btn="row.id + '-color'" x-on:mousedown.prevent x-on:click="rtePopOpen('color', row, areaOf($el))" aria-haspopup="dialog" :aria-expanded="rpop.open === row.id && rpop.kind === 'color' ? 'true' : 'false'" title="Text colour"><span class="ed-rte__stack" aria-hidden="true"><svg class="icon"><use href="#i-letter"/></svg><span class="ed-rte__swatch" :style="rteFor === row.id && rte.color ? '--c:' + rte.color : ''"></span></span><span class="sr-only">Text colour</span></button>
                        <button type="button" :data-pop-btn="row.id + '-hilite'" x-on:mousedown.prevent x-on:click="rtePopOpen('hilite', row, areaOf($el))" aria-haspopup="dialog" :aria-expanded="rpop.open === row.id && rpop.kind === 'hilite' ? 'true' : 'false'" title="Highlight"><span class="ed-rte__stack" aria-hidden="true"><svg class="icon"><use href="#i-marker"/></svg><span class="ed-rte__swatch" :style="'--c:' + (rteFor === row.id && rte.hilite ? rte.hilite : '#fcefd2')"></span></span><span class="sr-only">Highlight</span></button>
                        <button type="button" :data-pop-btn="row.id + '-size'" x-on:mousedown.prevent x-on:click="rtePopOpen('size', row, areaOf($el))" aria-haspopup="dialog" :aria-expanded="rpop.open === row.id && rpop.kind === 'size' ? 'true' : 'false'" title="Text size"><svg class="icon" aria-hidden="true"><use href="#i-size"/></svg><span class="sr-only">Text size</span></button>
                        <button type="button" x-on:mousedown.prevent x-on:click="rteCmd('clear', areaOf($el))" title="Clear formatting"><svg class="icon" aria-hidden="true"><use href="#i-clear"/></svg><span class="sr-only">Clear formatting</span></button>
                    </span>
                </div>
                {{-- Colour and highlight: the theme's colours (and soft tints), or a custom hex --}}
                <template x-if="rpop.open === row.id && (rpop.kind === 'color' || rpop.kind === 'hilite')">
                    <div class="ed-pop" role="dialog" :aria-labelledby="row.id + '-pop-h'" x-on:keydown.escape.prevent.stop="rpopClose(true)">
                        <p class="ed-pop__h" :id="row.id + '-pop-h'" x-text="rpop.kind === 'hilite' ? 'Highlight' : 'Text colour'"></p>
                        <div class="ed-pop__sws">
                            <button class="ed-sw ed-sw--none" type="button" data-pop-first x-on:click="rteColor(areaOf($el), null)" :title="rpop.kind === 'hilite' ? 'No highlight' : 'Default colour'"><span class="sr-only" x-text="rpop.kind === 'hilite' ? 'No highlight' : 'Default colour'"></span></button>
                            <template x-for="sw in rteSwatches(rpop.kind)" :key="sw.key">
                                <button class="ed-sw" type="button" :style="'--c:' + sw.hex" :aria-pressed="(rpop.kind === 'hilite' ? rte.hilite : rte.color) === sw.hex ? 'true' : 'false'" :title="sw.name + ' ' + sw.hex" x-on:click="rteColor(areaOf($el), sw.hex)"><span class="sr-only" x-text="sw.name + ', ' + sw.hex"></span></button>
                            </template>
                        </div>
                        <div class="ed-pop__custom">
                            <span class="ed-well" :class="{ 'is-none': !isHex(rpop.hex) }" :style="isHex(rpop.hex) ? '--c:' + rpop.hex : ''"><input type="color" :value="isHex(rpop.hex) ? rpop.hex : '#075b50'" aria-label="Custom colour, picker" x-on:input="rpop.hex = $event.target.value.toLowerCase()"></span>
                            <label class="sr-only" :for="row.id + '-pop-hex'">Custom colour</label>
                            <input class="input" type="text" :id="row.id + '-pop-hex'" maxlength="7" spellcheck="false" autocomplete="off" placeholder="#1a2b3c" :value="rpop.hex" x-on:input="rteHexInput($event.target.value)" x-on:keydown.enter.prevent="rteColor(areaOf($el), rpop.hex)" :aria-invalid="rpop.error ? 'true' : false" :aria-describedby="rpop.error ? row.id + '-pop-err' : null">
                            <button class="btn btn--sm" type="button" x-on:click="rteColor(areaOf($el), rpop.hex)">Apply</button>
                        </div>
                        <p class="error" :id="row.id + '-pop-err'" x-show="rpop.error" x-text="rpop.error"></p>
                    </div>
                </template>
                {{-- Size: four steps; Normal is the template's --}}
                <template x-if="rpop.open === row.id && rpop.kind === 'size'">
                    <div class="ed-pop ed-pop--sizes" role="dialog" aria-label="Text size" x-on:keydown.escape.prevent.stop="rpopClose(true)">
                        <ul class="ed-pop__sizes" role="list">
                            <template x-for="(o, oi) in [{ k: 'small', t: 'Small', px: 12.25, n: '0.875×' }, { k: 'normal', t: 'Normal', px: 14, n: 'Template' }, { k: 'large', t: 'Large', px: 17.5, n: '1.25×' }, { k: 'huge', t: 'Huge', px: 24.5, n: '1.75×' }]" :key="o.k">
                                <li><button type="button" :data-pop-first="oi === 0 ? '' : null" :aria-pressed="rte.size === o.k ? 'true' : 'false'" x-on:click="rteSize(areaOf($el), o.k)"><span :style="'font-size:' + o.px + 'px'" x-text="o.t"></span><small x-text="o.n"></small></button></li>
                            </template>
                        </ul>
                    </div>
                </template>
                </div>
                <template x-if="linkBar.open === row.id">
                    <div class="ed-rte__link">
                        <label class="sr-only" :for="row.id + '-link'">Link address</label>
                        <input class="input" type="text" inputmode="url" :id="row.id + '-link'" x-model="linkBar.url" placeholder="https://… or /about" maxlength="500"
                               x-on:keydown.enter.prevent="rteApplyLink(areaOf($el))" x-on:keydown.escape.prevent.stop="linkBar.open = null"
                               :aria-invalid="linkBar.error ? 'true' : false" :aria-describedby="linkBar.error ? row.id + '-link-err' : null">
                        <button class="btn btn--sm" type="button" x-on:click="rteApplyLink(areaOf($el))">Apply</button>
                        <button class="btn btn--ghost btn--sm" type="button" x-on:click="rteApplyLink(areaOf($el), true)">Remove</button>
                    </div>
                </template>
                <p class="error" style="padding:4px 8px" :id="row.id + '-link-err'" x-show="linkBar.open === row.id && linkBar.error" x-text="linkBar.error"></p>
                <div class="ed-rte__area" :id="row.id" contenteditable="true" role="textbox" aria-multiline="true" data-placeholder="Write here…"
                     :aria-labelledby="row.id + '-label'" :aria-describedby="described(row)" :aria-invalid="err(row.err) ? 'true' : false"
                     x-effect="if (document.activeElement !== $el) $el.innerHTML = row.obj[row.f.key] || ''"
                     x-on:focus="rteFor = row.id; rteFocus($el)" x-on:input="rteInput(row, $el)" x-on:paste="rtePaste($event)"
                     x-on:keydown="rteKey($event, row, $el)"></div>
            </div>
            <p class="hint" :id="row.id + '-hint'" x-show="row.f.help" x-text="row.f.help"></p>
        </div>
    </template>

    {{-- Picture: media id, a template sample ("demo:name") or none --}}
    <template x-if="row.f.type === 'image'">
        <div class="field">
            <p class="label" :id="row.id + '-label'" x-text="row.f.label"></p>
            <p class="error" :id="row.id + '-err'" x-show="err(row.err)" x-text="err(row.err)"></p>
            <div class="ed-img" role="group" :aria-labelledby="row.id + '-label'" :aria-describedby="described(row)">
                <span class="ed-img__thumb">
                    <template x-if="imageInfo(row.obj[row.f.key]) && (imageInfo(row.obj[row.f.key]).thumb || imageInfo(row.obj[row.f.key]).url)"><img :src="imageInfo(row.obj[row.f.key]).thumb || imageInfo(row.obj[row.f.key]).url" alt=""></template>
                    <template x-if="!imageInfo(row.obj[row.f.key]) || !(imageInfo(row.obj[row.f.key]).thumb || imageInfo(row.obj[row.f.key]).url)"><svg class="icon" aria-hidden="true"><use href="#i-image"/></svg></template>
                </span>
                <div class="ed-img__meta">
                    <p class="ed-img__name" x-text="row.obj[row.f.key] == null ? 'No picture' : imageInfo(row.obj[row.f.key]).name"></p>
                    <p class="ed-img__alt" :class="{ 'is-missing': altMissing(row.obj[row.f.key]) }" x-text="altLine(row.obj[row.f.key])"></p>
                    <div class="ed-img__actions">
                        <button class="btn btn--secondary" type="button" :id="row.id" aria-haspopup="dialog" x-on:click="openMedia(row)"><span x-text="row.obj[row.f.key] == null ? 'Choose picture' : 'Change'"></span><span class="sr-only" x-text="' ' + row.f.label.toLowerCase()"></span></button>
                        <button class="btn btn--ghost" type="button" x-show="row.obj[row.f.key] != null" x-on:click="setValue(row, null); $nextTick(() => document.getElementById(row.id)?.focus())">Remove<span class="sr-only" x-text="' ' + row.f.label.toLowerCase()"></span></button>
                    </div>
                </div>
            </div>
            <p class="hint" :id="row.id + '-hint'" x-show="row.f.help" x-text="row.f.help"></p>
        </div>
    </template>

    {{-- Link: none, one of the site's pages, or a web address --}}
    <template x-if="row.f.type === 'link'">
        <fieldset class="ed-fieldset" :aria-describedby="described(row)">
            <legend class="label" x-text="row.f.label"></legend>
            <p class="error" :id="row.id + '-err'" x-show="err(row.err)" x-text="err(row.err)"></p>
            @include('editor.partials.link', ['lk' => 'row.obj[row.f.key]', 'lid' => 'row.id', 'lerr' => 'row.err'])
            <p class="hint" :id="row.id + '-hint'" x-show="row.f.help" x-text="row.f.help"></p>
        </fieldset>
    </template>

    {{-- Choice from a list --}}
    <template x-if="row.f.type === 'select'">
        <div class="field">
            <label class="label" :for="row.id" x-text="row.f.label"></label>
            <p class="error" :id="row.id + '-err'" x-show="err(row.err)" x-text="err(row.err)"></p>
            <select class="select" :id="row.id" x-on:change="row.obj[row.f.key] = $event.target.value; fieldInput(row)" :aria-invalid="err(row.err) ? 'true' : false" :aria-describedby="described(row)">
                <template x-for="o in options(row.f)" :key="o.key"><option :value="o.key" x-text="o.label" :selected="o.key === row.obj[row.f.key]"></option></template>
            </select>
            <p class="hint" :id="row.id + '-hint'" x-show="row.f.help" x-text="row.f.help"></p>
        </div>
    </template>

    {{-- On/off --}}
    <template x-if="row.f.type === 'toggle'">
        <div class="switch-row">
            <div>
                <label class="label" :for="row.id" x-text="row.f.label"></label>
                <p class="hint" :id="row.id + '-hint'" x-show="row.f.help" x-text="row.f.help"></p>
                <p class="error" :id="row.id + '-err'" x-show="err(row.err)" x-text="err(row.err)"></p>
            </div>
            <span class="switch"><input type="checkbox" :id="row.id" :checked="!!row.obj[row.f.key]" x-on:change="row.obj[row.f.key] = $event.target.checked; fieldInput(row)" :aria-describedby="described(row)"><span></span></span>
        </div>
    </template>

    {{-- Number in a range, with its value read out --}}
    <template x-if="row.f.type === 'range'">
        <div class="field">
            <div class="range-head"><label class="label" :for="row.id" x-text="row.f.label"></label><output :for="row.id" x-text="row.obj[row.f.key]"></output></div>
            <p class="error" :id="row.id + '-err'" x-show="err(row.err)" x-text="err(row.err)"></p>
            <input type="range" :id="row.id" :min="row.f.min" :max="row.f.max" :step="row.f.step || 1" :value="row.obj[row.f.key]" x-init="$el.value = row.obj[row.f.key]"
                   x-on:input="row.obj[row.f.key] = Number($event.target.value); fieldInput(row)" :aria-describedby="described(row)">
            <p class="hint range-ends" aria-hidden="true"><span x-text="row.f.min"></span><span x-text="row.f.max"></span></p>
            <p class="hint" :id="row.id + '-hint'" x-show="row.f.help" x-text="row.f.help"></p>
        </div>
    </template>

    {{-- Colour preset from the site's palette ("" keeps the template's own colour) --}}
    <template x-if="row.f.type === 'color'">
        <fieldset class="ed-fieldset" :aria-describedby="described(row)">
            <legend class="label" x-text="row.f.label"></legend>
            <p class="error" :id="row.id + '-err'" x-show="err(row.err)" x-text="err(row.err)"></p>
            <div class="ed-colors">
                <template x-for="o in options(row.f)" :key="o.key">
                    <label class="ed-color" :class="{ 'ed-color--none': o.key === '' }" :style="o.key ? '--c:' + swatch(o.key) : ''"><input type="radio" :name="row.id" :value="o.key" :checked="row.obj[row.f.key] === o.key" x-on:change="setValue(row, o.key)"><span x-text="o.label"></span></label>
                </template>
            </div>
            <p class="hint" :id="row.id + '-hint'" x-show="row.f.help" x-text="row.f.help"></p>
        </fieldset>
    </template>

    {{-- Products: chosen in order, added from a search of the store's products --}}
    <template x-if="row.f.type === 'products'">
        <div class="field">
            <div class="ed-label-row"><p class="label" :id="row.id + '-label'" x-text="row.f.label"></p><span class="ed-count" x-text="row.obj[row.f.key].length + ' of ' + (row.f.max || 12)"></span></div>
            <p class="error" :id="row.id + '-err'" x-show="err(row.err)" x-text="err(row.err)"></p>
            <p class="hint" x-show="!row.obj[row.f.key].length">None chosen yet. Search below to add products.</p>
            <ol class="ed-prods" :aria-labelledby="row.id + '-label'" x-show="row.obj[row.f.key].length">
                <template x-for="(pid, pi) in row.obj[row.f.key]" :key="pid">
                    <li class="ed-prod">
                        <template x-if="productInfo(pid) && productInfo(pid).thumb"><img class="ed-prod__thumb" :src="productInfo(pid).thumb" alt=""></template>
                        <template x-if="!(productInfo(pid) && productInfo(pid).thumb)"><span class="ed-prod__thumb" aria-hidden="true"></span></template>
                        <span class="ed-prod__text"><span class="ed-prod__name" x-text="productInfo(pid) ? productInfo(pid).name : 'Product #' + pid"></span><span class="ed-prod__meta" x-text="productMeta(productInfo(pid))"></span></span>
                        <button class="ed-ib" type="button" x-on:click="moveProduct(row, pi, -1)" :disabled="pi === 0" :aria-label="'Move ' + (productInfo(pid) ? productInfo(pid).name : 'product') + ' up'"><svg class="icon" aria-hidden="true"><use href="#i-up"/></svg></button>
                        <button class="ed-ib" type="button" x-on:click="moveProduct(row, pi, 1)" :disabled="pi === row.obj[row.f.key].length - 1" :aria-label="'Move ' + (productInfo(pid) ? productInfo(pid).name : 'product') + ' down'"><svg class="icon" aria-hidden="true"><use href="#i-down"/></svg></button>
                        <button class="ed-ib ed-ib--bad" type="button" x-on:click="toggleProduct(row, pid)" :aria-label="'Remove ' + (productInfo(pid) ? productInfo(pid).name : 'product')"><svg class="icon" aria-hidden="true"><use href="#i-close"/></svg></button>
                    </li>
                </template>
            </ol>
            <div class="ed-search" style="margin-top:6px">
                <svg class="icon" aria-hidden="true"><use href="#i-search"/></svg>
                <label class="sr-only" :for="row.id">Search your products to add</label>
                <input class="input" type="search" :id="row.id" placeholder="Search your products to add" autocomplete="off" :aria-controls="row.id + '-results'"
                       :value="psearch.key === row.id ? psearch.q : ''"
                       x-on:focus="if (psearch.key !== row.id) { psearch.q = ''; psearch.results = []; searchProducts(row); }"
                       x-on:input="psearch.q = $event.target.value; searchProducts(row)">
            </div>
            <template x-if="psearch.key === row.id">
                <div aria-live="polite">
                    <p class="ed-results__note" x-show="psearch.loading">Searching…</p>
                    <p class="ed-results__note" x-show="!psearch.loading && psearch.error" x-text="psearch.error"></p>
                    <p class="ed-results__note" x-show="!psearch.loading && !psearch.error && !psearch.results.length" x-text="psearch.q ? 'No products match “' + psearch.q + '”.' : 'No products yet. Add them under Products in the site admin.'"></p>
                    <ul class="ed-results" :id="row.id + '-results'" role="list" aria-label="Matching products" x-show="psearch.results.length">
                        <template x-for="pid in psearch.results" :key="pid">
                            <li><button class="ed-result" type="button" :aria-pressed="row.obj[row.f.key].includes(pid)" x-on:click="toggleProduct(row, pid)">
                                <template x-if="productInfo(pid) && productInfo(pid).thumb"><img class="ed-prod__thumb" :src="productInfo(pid).thumb" alt=""></template>
                                <template x-if="!(productInfo(pid) && productInfo(pid).thumb)"><span class="ed-prod__thumb" aria-hidden="true"></span></template>
                                <span class="ed-prod__text"><span class="ed-prod__name" x-text="productInfo(pid) ? productInfo(pid).name : 'Product #' + pid"></span><span class="ed-prod__meta" x-text="productMeta(productInfo(pid))"></span></span>
                                <span class="ed-result__tick"><svg class="icon" aria-hidden="true"><use :href="row.obj[row.f.key].includes(pid) ? '#i-check' : '#i-plus'" href="#i-plus"/></svg></span>
                            </button></li>
                        </template>
                    </ul>
                </div>
            </template>
            <p class="hint" :id="row.id + '-hint'" x-text="row.f.help || 'Products show in this order. Drafts are left out on the live site.'"></p>
        </div>
    </template>

    {{-- One of the site's pages --}}
    <template x-if="row.f.type === 'page'">
        <div class="field">
            <label class="label" :for="row.id" x-text="row.f.label"></label>
            <p class="error" :id="row.id + '-err'" x-show="err(row.err)" x-text="err(row.err)"></p>
            <select class="select" :id="row.id" x-on:change="setValue(row, $event.target.value === '' ? null : Number($event.target.value))" :aria-describedby="described(row)">
                <option value="" :selected="row.obj[row.f.key] == null">No page</option>
                <template x-for="p in pages" :key="p.id"><option :value="p.id" x-text="p.title" :selected="p.id === row.obj[row.f.key]"></option></template>
            </select>
            <p class="hint" :id="row.id + '-hint'" x-show="row.f.help" x-text="row.f.help"></p>
        </div>
    </template>

    {{-- One of the store's categories (hidden ones are marked; they show nothing on the live site) --}}
    <template x-if="row.f.type === 'category'">
        <div class="field">
            <label class="label" :for="row.id" x-text="row.f.label"></label>
            <p class="error" :id="row.id + '-err'" x-show="err(row.err)" x-text="err(row.err)"></p>
            <select class="select" :id="row.id" x-on:change="setValue(row, $event.target.value === '' ? null : Number($event.target.value))" :aria-describedby="described(row)" :disabled="!categories.length">
                <option value="" :selected="row.obj[row.f.key] == null" x-text="categories.length ? 'No category' : 'No categories yet'"></option>
                <template x-for="c in categories" :key="c.id"><option :value="c.id" x-text="c.label + (c.visible ? '' : ' (hidden)')" :selected="c.id === row.obj[row.f.key]"></option></template>
            </select>
            <p class="hint" :id="row.id + '-hint'" x-text="categories.length ? (row.f.help || '') : 'Add categories under Categories in the site admin.'" x-show="row.f.help || !categories.length"></p>
        </div>
    </template>

    {{-- Several categories in order (tabs, tiles) --}}
    <template x-if="row.f.type === 'categories'">
        <div class="field">
            <div class="ed-label-row"><p class="label" :id="row.id + '-label'" x-text="row.f.label"></p><span class="ed-count" x-text="row.obj[row.f.key].length + ' of ' + (row.f.max || 12)"></span></div>
            <p class="error" :id="row.id + '-err'" x-show="err(row.err)" x-text="err(row.err)"></p>
            <ol class="ed-prods" :aria-labelledby="row.id + '-label'" x-show="row.obj[row.f.key].length">
                <template x-for="(cid, ci) in row.obj[row.f.key]" :key="cid">
                    <li class="ed-prod">
                        <span class="ed-prod__text"><span class="ed-prod__name" x-text="categoryLabel(cid) || 'A deleted category'"></span><span class="ed-prod__meta" x-text="categoryVisible(cid) ? '' : 'Hidden from shoppers'"></span></span>
                        <button class="ed-ib" type="button" x-on:click="moveListValue(row, ci, -1)" :disabled="ci === 0" :aria-label="'Move ' + (categoryLabel(cid) || 'category') + ' up'"><svg class="icon" aria-hidden="true"><use href="#i-up"/></svg></button>
                        <button class="ed-ib" type="button" x-on:click="moveListValue(row, ci, 1)" :disabled="ci === row.obj[row.f.key].length - 1" :aria-label="'Move ' + (categoryLabel(cid) || 'category') + ' down'"><svg class="icon" aria-hidden="true"><use href="#i-down"/></svg></button>
                        <button class="ed-ib ed-ib--bad" type="button" x-on:click="removeListValue(row, ci)" :aria-label="'Remove ' + (categoryLabel(cid) || 'category')"><svg class="icon" aria-hidden="true"><use href="#i-close"/></svg></button>
                    </li>
                </template>
            </ol>
            <label class="sr-only" :for="row.id">Add a category</label>
            <select class="select" :id="row.id" x-on:change="addListValue(row, $event.target.value); $event.target.value = ''" :disabled="!categories.length || row.obj[row.f.key].length >= (row.f.max || 12)" :aria-describedby="described(row)">
                <option value="" x-text="categories.length ? 'Add a category…' : 'No categories yet'"></option>
                <template x-for="c in categories.filter((x) => !row.obj[row.f.key].includes(x.id))" :key="c.id"><option :value="c.id" x-text="c.label + (c.visible ? '' : ' (hidden)')"></option></template>
            </select>
            <p class="hint" :id="row.id + '-hint'" x-text="row.f.help || 'Shown in this order. Hidden categories are left out on the live site.'"></p>
        </div>
    </template>

    {{-- One booking page of the calendar; empty shows all that are connected to the site --}}
    <template x-if="row.f.type === 'booking_page'">
        <div class="field">
            <label class="label" :for="row.id" x-text="row.f.label"></label>
            <p class="error" :id="row.id + '-err'" x-show="err(row.err)" x-text="err(row.err)"></p>
            <select class="select" :id="row.id" x-on:change="setValue(row, $event.target.value === '' ? null : Number($event.target.value))" :aria-describedby="described(row)">
                <option value="" :selected="row.obj[row.f.key] == null">All booking pages of this site</option>
                <template x-for="p in bookingPages" :key="p.id"><option :value="p.id" x-text="p.title + (p.active ? '' : ' (off)')" :selected="p.id === row.obj[row.f.key]"></option></template>
            </select>
            <p class="hint" :id="row.id + '-hint'" x-text="bookingPages.length ? 'Which ones belong to this site is set under Booking & chat in the site admin.' : 'Create a booking page under Calendar first.'"></p>
        </div>
    </template>

    {{-- One of the store's collections (drafts are marked; they show nothing on the live site) --}}
    <template x-if="row.f.type === 'collection'">
        <div class="field">
            <label class="label" :for="row.id" x-text="row.f.label"></label>
            <p class="error" :id="row.id + '-err'" x-show="err(row.err)" x-text="err(row.err)"></p>
            <select class="select" :id="row.id" x-on:change="setValue(row, $event.target.value === '' ? null : Number($event.target.value))" :aria-describedby="described(row)" :disabled="!collections.length">
                <option value="" :selected="row.obj[row.f.key] == null" x-text="collections.length ? 'No collection' : 'No collections yet'"></option>
                <template x-for="c in collections" :key="c.id"><option :value="c.id" x-text="c.name + (c.status === 'published' ? '' : ' (draft)')" :selected="c.id === row.obj[row.f.key]"></option></template>
            </select>
            <p class="hint" :id="row.id + '-hint'" x-text="collections.length ? (row.f.help || '') : 'Add collections under Collections in the site admin.'" x-show="row.f.help || !collections.length"></p>
        </div>
    </template>

    <template x-if="!knownType(row.f.type)">
        <p class="hint" x-text="row.f.label + ': this setting cannot be changed in the editor yet.'"></p>
    </template>
</div>
