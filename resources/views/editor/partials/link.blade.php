{{-- Link picker: {kind: none|page|url, page, url}. $lk = JS expression of the link object, $lid = id prefix
     expression, $lerr = error key expression. Used by link fields and menu items. --}}
<div class="ed-linkpick">
    <div class="seg">
        <label><input type="radio" :name="{{ $lid }} + '-kind'" value="none" :checked="{{ $lk }}.kind === 'none'" x-on:change="setLinkKind({{ $lk }}, 'none', {{ $lerr }})"><span>None</span></label>
        <label><input type="radio" :name="{{ $lid }} + '-kind'" value="page" :checked="{{ $lk }}.kind === 'page'" x-on:change="setLinkKind({{ $lk }}, 'page', {{ $lerr }})"><span>Page</span></label>
        <label><input type="radio" :name="{{ $lid }} + '-kind'" value="url" :checked="{{ $lk }}.kind === 'url'" x-on:change="setLinkKind({{ $lk }}, 'url', {{ $lerr }})"><span>Web address</span></label>
    </div>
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
</div>
