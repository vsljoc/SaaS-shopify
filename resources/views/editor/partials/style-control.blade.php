{{-- One style control (design/notes/STYLE.md §1 and §4), from a descriptor built in resources/js/editor.js
     (styleGroups / siteRows). Expects `c` in the Alpine scope: {kind, path, label, id, err, scope, …options}.
     Values are read with sval(c) and written with sset(c, value); an unset value is the template's. --}}
<div class="ed-field">
    {{-- Choice of a few (segmented) --}}
    <template x-if="c.kind === 'seg'">
        <fieldset class="ed-fieldset" :aria-describedby="err(c.err) ? c.id + '-err' : null">
            <legend class="label" :class="{ 'sr-only': c.srLabel }" x-text="c.label"></legend>
            <p class="error" :id="c.id + '-err'" x-show="err(c.err)" x-text="err(c.err)"></p>
            <div class="seg" :id="c.id">
                <template x-for="o in c.options" :key="o.v">
                    <label><input type="radio" :name="c.id" :value="o.v" :checked="sstr(c) === o.v" x-on:change="sset(c, o.v)"><span :title="o.icon ? o.t : null"><template x-if="o.icon"><svg class="icon" aria-hidden="true"><use :href="'#i-' + o.icon"/></svg></template><span :class="{ 'sr-only': o.icon }" x-text="o.t"></span></span></label>
                </template>
            </div>
            <p class="hint" x-show="c.hint" x-text="c.hint"></p>
        </fieldset>
    </template>

    {{-- Colour: the system picker in a well, the hex code, the theme's four colours --}}
    <template x-if="c.kind === 'color'">
        <div class="field">
            <div class="ed-label-row">
                <label class="label" :for="c.id" x-text="c.label"></label>
                <template x-if="c.optional && sval(c)"><button class="ed-reset" type="button" x-on:click="sset(c, null); $nextTick(() => document.getElementById(c.id)?.focus())">Reset<span class="sr-only" x-text="' ' + c.label.toLowerCase() + ' to ' + (c.unset || 'Template').toLowerCase()"></span></button></template>
                <template x-if="c.optional && !sval(c)"><span class="ed-tag" x-text="c.unset || 'Template'"></span></template>
            </div>
            <p class="error" :id="c.id + '-err'" x-show="err(c.err)" x-text="err(c.err)"></p>
            <div class="ed-cin">
                <span class="ed-well" :class="{ 'is-none': !isHex(sval(c)) }" :style="isHex(sval(c)) ? '--c:' + sval(c) : ''"><input type="color" :value="isHex(sval(c)) ? sval(c) : (c.base || themeHex('ink'))" :aria-label="c.label + ', colour picker'" x-on:input="sset(c, $event.target.value.toLowerCase())"></span>
                <input class="input ed-hex" type="text" :id="c.id" maxlength="7" spellcheck="false" autocomplete="off" autocapitalize="off"
                       :placeholder="c.optional ? (c.unset || 'Template') : '#1a2b3c'" :value="sval(c) || ''"
                       x-on:input="hexInput(c, $event.target)" x-on:blur="hexBlur(c, $event.target)" x-on:keydown.enter.prevent="hexBlur(c, $event.target)"
                       :aria-invalid="err(c.err) ? 'true' : false" :aria-describedby="[err(c.err) ? c.id + '-err' : '', c.hint ? c.id + '-hint' : ''].filter(Boolean).join(' ') || null">
                <span class="ed-sws" role="group" :aria-label="'Theme colours for ' + c.label.toLowerCase()">
                    <template x-for="sw in themeSwatches()" :key="sw.key">
                        <button class="ed-sw" type="button" :style="'--c:' + sw.hex" :aria-pressed="sval(c) === sw.hex ? 'true' : 'false'" :title="sw.name + ' ' + sw.hex" x-on:click="sset(c, sw.hex)"><span class="sr-only" x-text="sw.name + ' colour of the theme, ' + sw.hex"></span></button>
                    </template>
                </span>
            </div>
            <template x-for="(w, wi) in (c.warn ? c.warn() : [])" :key="wi">
                <p class="ed-warn" role="status"><svg class="icon" aria-hidden="true"><use href="#i-alert"/></svg><span x-text="w"></span></p>
            </template>
            <p class="hint" :id="c.id + '-hint'" x-show="c.hint && !sval(c)" x-text="c.hint"></p>
        </div>
    </template>

    {{-- Number on a slider; unset shows "Default" (the template's), Reset puts it back --}}
    <template x-if="c.kind === 'slider'">
        <div class="field ed-sl" :class="{ 'is-default': snum(c) === null }">
            <div class="range-head">
                <label class="label" :for="c.id" x-text="c.label"></label>
                <span class="ed-sl__val">
                    <output :for="c.id" x-text="snum(c) === null ? 'Default' : c.fmt(snum(c))"></output>
                    <template x-if="c.def === undefined && sval(c) !== null"><button class="ed-reset" type="button" x-on:click="sset(c, null); $nextTick(() => document.getElementById(c.id)?.focus())">Reset<span class="sr-only" x-text="' ' + c.label.toLowerCase() + ' to the template’s'"></span></button></template>
                </span>
            </div>
            <p class="error" :id="c.id + '-err'" x-show="err(c.err)" x-text="err(c.err)"></p>
            <input type="range" :id="c.id" :min="c.min" :max="c.max" :step="c.step || 1"
                   x-effect="$el.value = snum(c) ?? c.at ?? c.min"
                   :aria-valuetext="snum(c) === null ? 'Default' : c.fmt(snum(c))"
                   x-on:input="sset(c, Number($event.target.value))"
                   :aria-describedby="[err(c.err) ? c.id + '-err' : '', c.hint ? c.id + '-hint' : ''].filter(Boolean).join(' ') || null">
            <p class="hint range-ends" aria-hidden="true"><span x-text="(c.endFmt || c.fmt)(c.min)"></span><span x-text="(c.endFmt || c.fmt)(c.max)"></span></p>
            <p class="hint" :id="c.id + '-hint'" x-show="c.hint" x-text="c.hint"></p>
        </div>
    </template>

    {{-- Choice from a list --}}
    <template x-if="c.kind === 'select'">
        <div class="field">
            <label class="label" :for="c.id" x-text="c.label"></label>
            <p class="error" :id="c.id + '-err'" x-show="err(c.err)" x-text="err(c.err)"></p>
            <select class="select" :id="c.id" x-on:change="sset(c, $event.target.value === '' ? null : (c.num ? Number($event.target.value) : $event.target.value))" :aria-invalid="err(c.err) ? 'true' : false" :aria-describedby="err(c.err) ? c.id + '-err' : null">
                <template x-for="o in c.options" :key="o.v"><option :value="o.v" x-text="o.t" :selected="sstr(c) === o.v"></option></template>
            </select>
        </div>
    </template>

    {{-- A short text (site style labels such as "Label on featured products"); empty clears it --}}
    <template x-if="c.kind === 'text'">
        <div class="field">
            <label class="label" :for="c.id" x-text="c.label"></label>
            <p class="hint" :id="c.id + '-hint'" x-show="c.hint" x-text="c.hint"></p>
            <p class="error" :id="c.id + '-err'" x-show="err(c.err)" x-text="err(c.err)"></p>
            <input class="input" type="text" :id="c.id" :maxlength="c.max || 40" :value="sstr(c)" x-on:input="sset(c, $event.target.value === '' ? null : $event.target.value)" :aria-invalid="err(c.err) ? 'true' : false" :aria-describedby="c.hint ? c.id + '-hint' : null">
        </div>
    </template>

    {{-- Font from the catalogue, grouped by kind; the chosen one in a sample line --}}
    <template x-if="c.kind === 'font'">
        <div class="field">
            <label class="label" :for="c.id" x-text="c.label"></label>
            <p class="error" :id="c.id + '-err'" x-show="err(c.err)" x-text="err(c.err)"></p>
            <select class="select" :id="c.id" x-on:change="sset(c, $event.target.value || null)" :disabled="!fonts.length" :aria-invalid="err(c.err) ? 'true' : false" :aria-describedby="err(c.err) ? c.id + '-err' : null">
                <option value="" :selected="!sval(c)">Template font</option>
                <template x-for="g in fontGroups()" :key="g.key">
                    <optgroup :label="g.name">
                        <template x-for="f in g.fonts" :key="f.key"><option :value="f.key" x-text="f.name" :selected="sval(c) === f.key"></option></template>
                    </optgroup>
                </template>
            </select>
            <template x-if="sval(c) && fontInfo(sval(c))">
                <p class="ed-fontsample" :style="'font-family:' + fontInfo(sval(c)).stack" x-init="loadFont(sval(c))" x-effect="loadFont(sval(c))" x-text="fontSample(sval(c))" aria-hidden="true"></p>
            </template>
        </div>
    </template>

    {{-- On/off (visibility: on = shown) --}}
    <template x-if="c.kind === 'toggle'">
        <div class="switch-row">
            <div>
                <label class="label" :for="c.id"><template x-if="c.icon"><svg class="icon" aria-hidden="true"><use :href="'#i-' + c.icon"/></svg></template><span x-text="c.label"></span></label>
                <p class="hint" :id="c.id + '-hint'" x-show="c.hint" x-text="c.hint"></p>
                <p class="error" :id="c.id + '-err'" x-show="err(c.err)" x-text="err(c.err)"></p>
            </div>
            <span class="switch"><input type="checkbox" :id="c.id" :checked="toggleOn(c)" x-on:change="toggleSet(c, $event.target.checked, $event.target)" :aria-describedby="c.hint ? c.id + '-hint' : null"><span></span></span>
        </div>
    </template>

    {{-- Background picture through the media picker (stores the media id) --}}
    <template x-if="c.kind === 'image'">
        <div class="field">
            <p class="label" :id="c.id + '-label'" x-text="c.label"></p>
            <p class="error" :id="c.id + '-err'" x-show="err(c.err)" x-text="err(c.err)"></p>
            <div class="ed-img" role="group" :aria-labelledby="c.id + '-label'" :aria-describedby="sval(c) == null ? c.id + '-hint' : null">
                <span class="ed-img__thumb">
                    <template x-if="imageInfo(sval(c)) && (imageInfo(sval(c)).thumb || imageInfo(sval(c)).url)"><img :src="imageInfo(sval(c)).thumb || imageInfo(sval(c)).url" alt=""></template>
                    <template x-if="!imageInfo(sval(c)) || !(imageInfo(sval(c)).thumb || imageInfo(sval(c)).url)"><svg class="icon" aria-hidden="true"><use href="#i-image"/></svg></template>
                </span>
                <div class="ed-img__meta">
                    <p class="ed-img__name" x-text="sval(c) == null ? 'No picture' : imageInfo(sval(c)).name"></p>
                    <p class="ed-img__alt" x-text="sval(c) == null ? 'Choose one from your library or upload a new one.' : altLine(sval(c))"></p>
                    <div class="ed-img__actions">
                        <button class="btn btn--secondary" type="button" :id="c.id" aria-haspopup="dialog" x-on:click="openStyleMedia(c)"><span x-text="sval(c) == null ? 'Choose picture' : 'Change'"></span><span class="sr-only"> background picture</span></button>
                        <button class="btn btn--ghost" type="button" x-show="sval(c) != null" x-on:click="sset(c, null); $nextTick(() => document.getElementById(c.id)?.focus())">Remove<span class="sr-only"> background picture</span></button>
                    </div>
                </div>
            </div>
            <p class="hint" :id="c.id + '-hint'" x-show="sval(c) == null">Until you choose one, the section keeps its own background.</p>
        </div>
    </template>

    {{-- The gradient as it will look --}}
    <template x-if="c.kind === 'grad'">
        <div class="ed-grad" :style="'--g:' + gradCss()" role="img" :aria-label="gradLabel()"></div>
    </template>

    <template x-if="c.kind === 'note'">
        <p class="hint" x-text="c.text"></p>
    </template>
</div>
