{{-- One menu link. $list = JS expression of its array, $item = loop variable, $i = index variable,
     $path = error path expression ("header.2" / "header.2.children.0"), $open = open-state variable,
     $nested = whether it can hold links under it (header menu, top level only). --}}
<div class="ed-item" :class="{ 'has-error': hasErrorPrefix('menus:' + {{ $path }}) }">
    <div class="ed-item__head">
        <button class="ed-item__toggle" type="button" :aria-expanded="{{ $open }} === {{ $item }}.id" :aria-controls="'mi-' + {{ $item }}.id" x-on:click="{{ $open }} = {{ $open }} === {{ $item }}.id ? null : {{ $item }}.id">
            <span class="ed-item__name"><span x-text="{{ $item }}.label || 'Untitled link'"></span> <small x-text="'· ' + linkText({{ $item }}.link)"></small></span>
        </button>
        <button class="ed-ib" type="button" x-on:click="moveMenuItem({{ $list }}, {{ $i }}, -1)" :disabled="{{ $i }} === 0" :aria-label="'Move ' + ({{ $item }}.label || 'link') + ' up'"><svg class="icon" aria-hidden="true"><use href="#i-up"/></svg></button>
        <button class="ed-ib" type="button" x-on:click="moveMenuItem({{ $list }}, {{ $i }}, 1)" :disabled="{{ $i }} === {{ $list }}.length - 1" :aria-label="'Move ' + ({{ $item }}.label || 'link') + ' down'"><svg class="icon" aria-hidden="true"><use href="#i-down"/></svg></button>
        <button class="ed-ib ed-ib--bad" type="button" x-on:click="removeMenuItem({{ $list }}, {{ $i }})" :aria-label="'Remove ' + ({{ $item }}.label || 'link')"><svg class="icon" aria-hidden="true"><use href="#i-trash"/></svg></button>
    </div>
    <template x-if="{{ $open }} === {{ $item }}.id">
        <div class="ed-item__body ed-fields" :id="'mi-' + {{ $item }}.id">
            <div class="field">
                <div class="ed-label-row"><label class="label" :for="'mi-' + {{ $item }}.id + '-label'">Label</label><span class="ed-count" x-text="{{ $item }}.label.length + ' / 60'" aria-hidden="true"></span></div>
                <p class="error" :id="'mi-' + {{ $item }}.id + '-err'" x-show="err('menus:' + {{ $path }} + '.label')" x-text="err('menus:' + {{ $path }} + '.label')"></p>
                <input class="input" type="text" maxlength="60" :id="'mi-' + {{ $item }}.id + '-label'" x-model="{{ $item }}.label"
                       x-on:input="themeInput('menus:' + {{ $path }} + '.label')"
                       :aria-invalid="err('menus:' + {{ $path }} + '.label') ? 'true' : false" :aria-describedby="err('menus:' + {{ $path }} + '.label') ? 'mi-' + {{ $item }}.id + '-err' : null">
            </div>
            <fieldset class="ed-fieldset">
                <legend class="label">Link</legend>
                <p class="error" x-show="err('menus:' + {{ $path }} + '.link')" x-text="err('menus:' + {{ $path }} + '.link')"></p>
                @include('editor.partials.link', ['lk' => $item.'.link', 'lid' => "'mi-' + ".$item.'.id', 'lerr' => "'menus:' + ".$path." + '.link'"])
            </fieldset>
            @if ($nested)
                <template x-if="menusTab === 'header'">
                    <div>
                        <ol class="ed-items" x-show="{{ $item }}.children.length" :aria-label="'Links under ' + ({{ $item }}.label || 'this link')">
                            <template x-for="(child, ci) in {{ $item }}.children" :key="child.id">
                                <li>@include('editor.partials.menu-item', ['list' => $item.'.children', 'item' => 'child', 'i' => 'ci', 'path' => $path." + '.children.' + ci", 'open' => 'openChild', 'nested' => false])</li>
                            </template>
                        </ol>
                        <button class="ed-add-item" type="button" x-on:click="addMenuItem(menusTab, {{ $item }})" :disabled="menuCount(menusTab) >= 40"><svg class="icon" aria-hidden="true"><use href="#i-plus"/></svg><span x-text="'Add a link under ' + ({{ $item }}.label || 'this link')"></span></button>
                    </div>
                </template>
            @endif
        </div>
    </template>
</div>
