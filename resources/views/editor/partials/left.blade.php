{{-- Left panel: pages, the open page's sections (with the site-wide header, announcement and footer around
     them), site-wide menus/colour/versions. Below 990px it is the Pages and Sections sheets. --}}
<aside class="ed-left" id="ed-left" aria-label="Pages and sections">
    <section class="ed-group" data-part="pages" aria-labelledby="ed-pages-h">
        <div class="ed-group__head">
            <h2 id="ed-pages-h" tabindex="-1">Pages</h2>
            <span>
                <button class="ed-ib ed-ib--sm" type="button" aria-haspopup="dialog" x-on:click="openAddPage()" title="Add a page"><svg class="icon" aria-hidden="true"><use href="#i-plus"/></svg><span class="sr-only">Add a page</span></button>
                <button class="ed-ib ed-sheet-close" type="button" x-on:click="closeSheet()"><svg class="icon" aria-hidden="true"><use href="#i-close"/></svg><span class="sr-only">Close pages</span></button>
            </span>
        </div>
        <ul class="ed-pages" role="list">
            <template x-for="p in pages" :key="p.id">
                <li class="ed-pg" :class="{ 'is-current': p.id === pageId }">
                    <button class="ed-pg__main" type="button" x-on:click="openPage(p.id)" :aria-current="p.id === pageId ? 'page' : false" :title="p.title + ' · /' + p.slug"><span class="ed-pg__title" x-text="p.title"></span></button>
                    <span class="ed-pg__hidden" x-show="!p.visible" title="Hidden from visitors"><svg class="icon" aria-hidden="true"><use href="#i-eye-off"/></svg><span class="sr-only">Hidden from visitors</span></span>
                    <span class="badge" :class="p.status === 'changed' ? 'badge--warn' : ''" x-show="p.status !== 'live'" x-text="statusBadge(p)"></span>
                    <details class="menu ed-more">
                        <summary :aria-label="'Actions for ' + p.title"><svg class="icon" aria-hidden="true"><use href="#i-more"/></svg></summary>
                        <div class="menu__list" role="menu">
                            <button type="button" role="menuitem" x-on:click="closeMenu($el); pageSettings(p)"><svg class="icon" aria-hidden="true"><use href="#i-settings"/></svg>Page settings</button>
                            <button type="button" role="menuitem" x-on:click="closeMenu($el); duplicatePage(p)"><svg class="icon" aria-hidden="true"><use href="#i-copy"/></svg>Duplicate</button>
                            <button type="button" role="menuitem" x-on:click="closeMenu($el); pageVersions(p)"><svg class="icon" aria-hidden="true"><use href="#i-history"/></svg>Published versions</button>
                            <template x-if="p.kind !== 'home'">
                                <div><hr><button type="button" role="menuitem" class="is-bad" x-on:click="closeMenu($el); deletePage(p)"><svg class="icon" aria-hidden="true"><use href="#i-trash"/></svg>Delete page</button></div>
                            </template>
                        </div>
                    </details>
                </li>
            </template>
        </ul>
    </section>

    <section class="ed-group" data-part="sections" aria-labelledby="ed-secs-h">
        <div class="ed-group__head">
            <h2 id="ed-secs-h" tabindex="-1">Sections <span x-text="page ? 'on ' + page.title : ''"></span></h2>
            <button class="ed-ib ed-sheet-close" type="button" x-on:click="closeSheet()"><svg class="icon" aria-hidden="true"><use href="#i-close"/></svg><span class="sr-only">Close sections</span></button>
        </div>

        <ul class="ed-tree" role="list" aria-label="Above every page">
            @foreach (['announcement', 'header'] as $g)
                <template x-if="theme && theme.sections.{{ $g }}">
                    <li class="ed-sec ed-sec--global" :class="{ 'is-current': sel && sel.id === '{{ $g }}', 'has-error': sectionHasError('{{ $g }}') }">
                        <span class="ed-sec__kind" title="Shown on every page"><svg class="icon" aria-hidden="true"><use href="#i-globe"/></svg></span>
                        <button class="ed-sec__main" type="button" x-on:click="select('global', '{{ $g }}', { fromList: true })" :aria-current="sel && sel.id === '{{ $g }}' ? 'true' : false"><span class="ed-sec__name" x-text="defName('{{ $g }}')"></span><span class="ed-sec__sub" x-text="globalSub('{{ $g }}')"></span><span class="sr-only">, on every page</span></button>
                    </li>
                </template>
            @endforeach
        </ul>

        <p class="ed-empty-page" x-show="page && !sections.length" x-cloak x-text="(page ? page.title : 'This page') + ' has no sections yet. Add one to start.'"></p>
        <ol class="ed-tree" x-show="sections.length" :aria-label="'Sections on ' + (page ? page.title : 'the page')">
            <template x-for="(s, i) in sections" :key="s.id">
                <li class="ed-sec" :data-sec="s.id" draggable="true"
                    :class="{ 'is-current': sel && sel.id === s.id, 'is-hidden': s.hidden, 'has-error': sectionHasError(s.id) }"
                    x-on:dragstart="dragStart($event, i)" x-on:dragover="dragOver($event, i)" x-on:drop="drop($event, i)" x-on:dragend="dragEnd()">
                    <button class="ed-sec__grip" type="button" x-on:pointerdown="gripPress(true)" x-on:pointerup="gripPress(false)" x-on:keydown="gripKey($event, i)"
                            :aria-label="'Reorder ' + defName(s.type) + ', position ' + (i + 1) + ' of ' + sections.length + '. Press the up or down arrow to move it.'"><svg class="icon" aria-hidden="true"><use href="#i-grip"/></svg></button>
                    <button class="ed-sec__main" type="button" x-on:click="select('page', s.id, { fromList: true })" :aria-current="sel && sel.id === s.id ? 'true' : false">
                        <span class="ed-sec__name" x-text="defName(s.type)"></span>
                        <span class="ed-sec__sub" x-text="(s.hidden ? 'Hidden · ' : '') + secSub(s)"></span>
                        <span class="sr-only" x-show="sectionHasError(s.id)">, has a field to fix</span>
                    </button>
                    <span class="ed-sec__tools">
                        <button class="ed-ib ed-move ed-move--up" type="button" x-on:click="moveSection(i, -1, '.ed-move--up')" :disabled="i === 0" :aria-label="'Move ' + defName(s.type) + ' up'"><svg class="icon" aria-hidden="true"><use href="#i-up"/></svg></button>
                        <button class="ed-ib ed-move ed-move--down" type="button" x-on:click="moveSection(i, 1, '.ed-move--down')" :disabled="i === sections.length - 1" :aria-label="'Move ' + defName(s.type) + ' down'"><svg class="icon" aria-hidden="true"><use href="#i-down"/></svg></button>
                        <button class="ed-ib ed-eye" type="button" x-on:click="toggleHidden(s)" :aria-pressed="s.hidden" :title="s.hidden ? 'Hidden from visitors' : 'Hide from visitors'"><svg class="icon" aria-hidden="true"><use :href="s.hidden ? '#i-eye-off' : '#i-eye'" href="#i-eye"/></svg><span class="sr-only" x-text="'Hide ' + defName(s.type) + ' from visitors'"></span></button>
                        <details class="menu ed-more">
                            <summary :aria-label="'More actions for ' + defName(s.type)"><svg class="icon" aria-hidden="true"><use href="#i-more"/></svg></summary>
                            <div class="menu__list" role="menu">
                                <button type="button" role="menuitem" x-on:click="closeMenu($el); duplicateSection(i)"><svg class="icon" aria-hidden="true"><use href="#i-copy"/></svg>Duplicate</button>
                                <button type="button" role="menuitem" x-on:click="closeMenu($el); openLibrary(i + 1)"><svg class="icon" aria-hidden="true"><use href="#i-plus"/></svg>Add a section below</button>
                                <hr>
                                <button type="button" role="menuitem" class="is-bad" x-on:click="closeMenu($el); removeSection(i)"><svg class="icon" aria-hidden="true"><use href="#i-trash"/></svg>Remove section</button>
                            </div>
                        </details>
                    </span>
                </li>
            </template>
        </ol>

        <button class="ed-add" type="button" aria-haspopup="dialog" x-on:click="openLibrary()" :disabled="!page"><svg class="icon" aria-hidden="true"><use href="#i-plus"/></svg>Add section</button>

        <ul class="ed-tree" role="list" aria-label="Below every page">
            <template x-if="theme && theme.sections.footer">
                <li class="ed-sec ed-sec--global" :class="{ 'is-current': sel && sel.id === 'footer', 'has-error': sectionHasError('footer') }">
                    <span class="ed-sec__kind" title="Shown on every page"><svg class="icon" aria-hidden="true"><use href="#i-globe"/></svg></span>
                    <button class="ed-sec__main" type="button" x-on:click="select('global', 'footer', { fromList: true })" :aria-current="sel && sel.id === 'footer' ? 'true' : false"><span class="ed-sec__name" x-text="defName('footer')"></span><span class="ed-sec__sub" x-text="globalSub('footer')"></span><span class="sr-only">, on every page</span></button>
                </li>
            </template>
        </ul>
    </section>

    <section class="ed-group" data-part="site" aria-labelledby="ed-site-h">
        <div class="ed-group__head"><h2 id="ed-site-h">Site</h2></div>
        <ul class="ed-links" role="list">
            <li><button class="ed-link-row" type="button" x-on:click="showPanel('menus')" :aria-current="panel === 'menus' ? 'true' : false"><svg class="icon" aria-hidden="true"><use href="#i-menu"/></svg>Menus<small x-text="theme ? 'Header ' + menuCount('header') + ' · Footer ' + menuCount('footer') : ''"></small></button></li>
            <li><button class="ed-link-row" type="button" x-on:click="showPanel('theme')" :aria-current="panel === 'theme' ? 'true' : false"><svg class="icon" aria-hidden="true"><use href="#i-drop"/></svg>Theme<small x-text="theme ? templateName(theme.template_key) : ''"></small></button></li>
            <li><button class="ed-link-row" type="button" x-on:click="showPanel('site-style')" :aria-current="panel === 'site-style' ? 'true' : false"><svg class="icon" aria-hidden="true"><use href="#i-type"/></svg>Site style<small x-text="theme ? siteSummary() : ''"></small></button></li>
            @tool('design.code')
            <li><a class="ed-link-row" href="{{ route('sites.editor.custom-code', ['tenantId' => $site->id]) }}">Custom HTML, CSS &amp; JS<small>Site-wide or by page</small></a></li>
            @endtool
            <li><button class="ed-link-row" type="button" x-on:click="showPanel('revisions')" :aria-current="panel === 'revisions' ? 'true' : false"><svg class="icon" aria-hidden="true"><use href="#i-history"/></svg>Published versions</button></li>
        </ul>
    </section>

    <section class="ed-group ed-account" data-part="account" aria-label="Account">
        <ul class="ed-links" role="list">
            <li><a class="ed-link-row" href="{{ route('sites.index') }}"><svg class="icon" aria-hidden="true"><use href="#i-home"/></svg>Your sites</a></li>
            <li><a class="ed-link-row" href="{{ route('settings.edit') }}"><svg class="icon" aria-hidden="true"><use href="#i-user"/></svg>Account settings<small>{{ $user?->name }}</small></a></li>
            <li><form method="POST" action="{{ route('logout') }}">@csrf<button class="ed-link-row" type="submit"><svg class="icon" aria-hidden="true"><use href="#i-back"/></svg>Log out</button></form></li>
        </ul>
    </section>
</aside>
