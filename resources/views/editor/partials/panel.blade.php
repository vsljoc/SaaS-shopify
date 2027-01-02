{{-- Settings panel: the selected section's settings generated from its definition (with repeatable items),
     or page settings, colour and SEO, menus, published versions. Below 990px it is the Settings sheet. --}}
<aside class="ed-right" id="ed-panel" aria-labelledby="ed-right-h" tabindex="-1">
    <div class="ed-right__head">
        <div class="ed-right__title">
            <h2 id="ed-right-h" tabindex="-1" x-ref="panelTitle" x-text="panelTitle()">Page settings</h2>
            <p x-text="panelSub()"></p>
        </div>
        <template x-if="panel === 'section' && current && sel.scope === 'page'">
            <details class="menu ed-more">
                <summary :aria-label="'More actions for ' + defName(current.type)"><svg class="icon" aria-hidden="true"><use href="#i-more"/></svg></summary>
                <div class="menu__list" role="menu">
                    <button type="button" role="menuitem" x-on:click="closeMenu($el); duplicateSection(currentIndex)"><svg class="icon" aria-hidden="true"><use href="#i-copy"/></svg>Duplicate</button>
                    <button type="button" role="menuitem" x-on:click="closeMenu($el); openLibrary(currentIndex + 1)"><svg class="icon" aria-hidden="true"><use href="#i-plus"/></svg>Add a section below</button>
                    <hr>
                    <button type="button" role="menuitem" class="is-bad" x-on:click="closeMenu($el); removeSection(currentIndex)"><svg class="icon" aria-hidden="true"><use href="#i-trash"/></svg>Remove section</button>
                </div>
            </details>
        </template>
        <button class="ed-ib ed-right__close" type="button" x-on:click="closePanel()"><svg class="icon" aria-hidden="true"><use href="#i-close"/></svg><span class="sr-only">Close settings</span></button>
    </div>

    {{-- Content / Style tabs for a section (arrow keys move between them) --}}
    <template x-if="panel === 'section' && current && currentDef">
        <div class="ed-tabs" role="tablist" :aria-label="defName(current.type) + ' settings'" x-on:keydown="tabKey($event)">
            <button class="ed-tab" type="button" role="tab" id="ed-tab-content" :aria-selected="ptab !== 'style' ? 'true' : 'false'" :aria-controls="ptab !== 'style' ? 'ed-tp-content' : null" :tabindex="ptab !== 'style' ? 0 : -1" x-on:click="setTab('content')">
                Content<template x-if="contentErrors()"><span class="ed-tab__dot is-bad" aria-hidden="true"></span></template><span class="sr-only" x-text="contentErrors() ? ', needs fixing' : ''"></span>
            </button>
            <button class="ed-tab" type="button" role="tab" id="ed-tab-style" :aria-selected="ptab === 'style' ? 'true' : 'false'" :aria-controls="ptab === 'style' ? 'ed-tp-style' : null" :tabindex="ptab === 'style' ? 0 : -1" x-on:click="setTab('style')">
                Style<template x-if="styleErrors() || hasStyle(current)"><span class="ed-tab__dot" :class="{ 'is-bad': styleErrors() }" aria-hidden="true"></span></template><span class="sr-only" x-text="styleErrors() ? ', needs fixing' : hasStyle(current) ? ', changed' : ''"></span>
            </button>
        </div>
    </template>

    <div class="ed-right__body">
        {{-- A section (page section or site-wide header, announcement, footer) --}}
        <template x-if="panel === 'section' && current">
            <div>
                <template x-if="currentDef && ptab === 'style'">
                    <div role="tabpanel" id="ed-tp-style" aria-labelledby="ed-tab-style">
                        @include('editor.partials.style')
                    </div>
                </template>
                <div x-show="!currentDef || ptab !== 'style'" :role="currentDef ? 'tabpanel' : null" id="ed-tp-content" :aria-labelledby="currentDef ? 'ed-tab-content' : null">
                <template x-if="!currentDef">
                    <p class="alert alert--warn">This kind of section is not available any more. Remove it; it is left out when you save.</p>
                </template>
                <p class="ed-intro" x-show="hasInline(current)">Click a heading or a line of text in the preview to type over it.</p>
                <p class="error" x-show="err(curKey + ':section')" x-text="err(curKey + ':section')" style="margin-bottom:12px"></p>
                <div class="ed-fields">
                    <template x-for="row in rows(current)" :key="row.id">
                        @include('editor.partials.field')
                    </template>
                </div>

                <template x-for="bt in blockGroups(currentDef)" :key="bt.key">
                    <div class="ed-sub">
                        <div class="ed-items__head"><h3 x-text="bt.heading"></h3><span x-text="bt.mixed ? current.blocks.length : blockCount(current, bt.key) + ' of ' + bt.max"></span></div>
                        <p class="error" x-show="err(curKey + ':blocks')" x-text="err(curKey + ':blocks')" style="margin-bottom:8px"></p>
                        <ol class="ed-items" :aria-label="bt.heading">
                            <template x-for="(b, bi) in current.blocks" :key="b.id">
                                <li x-show="bt.mixed || b.type === bt.key" :data-item="b.id">
                                    <div class="ed-item" :class="{ 'has-error': hasErrorPrefix(curKey + ':blocks.' + bi + '.') }">
                                        <div class="ed-item__head">
                                            <button class="ed-item__toggle" type="button" :aria-expanded="openItem === b.id" :aria-controls="'it-' + b.id" x-on:click="openItem = openItem === b.id ? null : b.id">
                                                <span class="ed-item__name"><span x-text="blockLabel(current, b, bi)"></span> <small x-show="blockSub(current, b)" x-text="'· ' + blockSub(current, b)"></small></span>
                                            </button>
                                            <button class="ed-ib" type="button" x-on:click="moveBlock(bi, -1)" :disabled="bi === 0" :aria-label="'Move ' + blockLabel(current, b, bi) + ' up'"><svg class="icon" aria-hidden="true"><use href="#i-up"/></svg></button>
                                            <button class="ed-ib" type="button" x-on:click="moveBlock(bi, 1)" :disabled="bi === current.blocks.length - 1" :aria-label="'Move ' + blockLabel(current, b, bi) + ' down'"><svg class="icon" aria-hidden="true"><use href="#i-down"/></svg></button>
                                            <button class="ed-ib ed-ib--bad" type="button" x-on:click="removeBlock(bi)" :aria-label="'Remove ' + blockLabel(current, b, bi)"><svg class="icon" aria-hidden="true"><use href="#i-trash"/></svg></button>
                                        </div>
                                        <template x-if="openItem === b.id">
                                            <div class="ed-item__body ed-fields" :id="'it-' + b.id">
                                                <template x-for="row in rows(current, bi)" :key="row.id">
                                                    @include('editor.partials.field')
                                                </template>
                                            </div>
                                        </template>
                                    </div>
                                </li>
                            </template>
                        </ol>
                        <template x-if="bt.mixed">
                            <div class="ed-add-kinds" role="group" aria-label="Add one">
                                <p class="hint">Click one to add it at the end:</p>
                                <template x-for="t in bt.types" :key="t.key">
                                    <button class="ed-add-item" type="button" x-on:click="addBlock(t.key)" :disabled="blockCount(current, t.key) >= t.max" :aria-label="'Add ' + t.name.toLowerCase()" :title="blockCount(current, t.key) >= t.max ? 'Holds up to ' + t.max : null">
                                        <svg class="icon" aria-hidden="true"><use href="#i-plus"/></svg><span x-text="t.name"></span>
                                    </button>
                                </template>
                            </div>
                        </template>
                        <template x-if="!bt.mixed">
                            <button class="ed-add-item" type="button" x-on:click="addBlock(bt.key)" :disabled="blockCount(current, bt.key) >= bt.max">
                                <svg class="icon" aria-hidden="true"><use href="#i-plus"/></svg>
                                <span x-text="blockCount(current, bt.key) >= bt.max ? 'Holds up to ' + bt.max + ' ' + plural(bt.name).toLowerCase() : 'Add ' + bt.name.toLowerCase()"></span>
                            </button>
                        </template>
                    </div>
                </template>
                </div>
            </div>
        </template>

        {{-- Page settings: title, address, visibility, SEO (saved with the page) --}}
        <template x-if="panel === 'page' && page">
            <div>
                <p class="errors-summary" role="alert" x-show="err('page:sections')" x-text="err('page:sections')" style="margin-bottom:16px"></p>
                <div class="ed-fields">
                    <div class="field">
                        <div class="ed-label-row"><label class="label" for="pg-title">Page title</label><span class="ed-count" x-text="page.title.length + ' / 120'" aria-hidden="true"></span></div>
                        <p class="error" id="pg-title-err" x-show="err('page:title')" x-text="err('page:title')"></p>
                        <input class="input" type="text" id="pg-title" maxlength="120" required x-model="page.title" x-on:input="pageInput('title')" :aria-invalid="err('page:title') ? 'true' : false" :aria-describedby="err('page:title') ? 'pg-title-err' : null">
                    </div>
                    <div class="field">
                        <label class="label" for="pg-slug" x-show="!isHome">Address</label>
                        <p class="label" x-show="isHome">Address</p>
                        <p class="error" id="pg-slug-err" x-show="err('page:slug') || slugProblem(page.slug)" x-text="err('page:slug') || slugProblem(page.slug)"></p>
                        <template x-if="isHome"><p class="address-line"><strong x-text="site.host"></strong> · the home page always lives at the main address.</p></template>
                        <template x-if="!isHome">
                            <div class="input-affix"><span class="affix" aria-hidden="true">/</span><input class="input" type="text" id="pg-slug" maxlength="80" autocapitalize="off" spellcheck="false" :value="page.slug" x-on:input="slugInput($event)" x-on:blur="slugBlur()" :aria-invalid="err('page:slug') || slugProblem(page.slug) ? 'true' : false" aria-describedby="pg-slug-err pg-slug-hint"></div>
                        </template>
                        <p class="hint" id="pg-slug-hint" x-show="!isHome" x-text="site.host + '/' + page.slug + ' · lower-case letters, numbers and dashes'"></p>
                    </div>
                    <div class="switch-row">
                        <div><label class="label" for="pg-visible">Visitors can open this page</label><p class="hint" id="pg-visible-hint" x-text="isHome ? 'The home page always shows once the site is published.' : 'Hidden pages answer “page not found”, even after you publish.'"></p><p class="error" x-show="err('page:visible')" x-text="err('page:visible')"></p></div>
                        <span class="switch"><input type="checkbox" id="pg-visible" :checked="page.visible" :disabled="isHome" x-on:change="page.visible = $event.target.checked; pageInput('visible')" aria-describedby="pg-visible-hint"><span></span></span>
                    </div>
                </div>
                <div class="ed-sub ed-fields">
                    <h3>Search engines</h3>
                    <div class="field">
                        <div class="ed-label-row"><label class="label" for="pg-seo-title">SEO title</label><span class="ed-count" x-text="page.seo_title.length + ' / 70'" aria-hidden="true"></span></div>
                        <p class="error" id="pg-seo-title-err" x-show="err('page:seo_title')" x-text="err('page:seo_title')"></p>
                        <input class="input" type="text" id="pg-seo-title" maxlength="70" x-model="page.seo_title" x-on:input="pageInput('seo_title')" :placeholder="page.title" aria-describedby="pg-seo-title-hint pg-seo-title-err" :aria-invalid="err('page:seo_title') ? 'true' : false">
                        <p class="hint" id="pg-seo-title-hint">Shown in search results and browser tabs. Empty uses the page title.</p>
                    </div>
                    <div class="field">
                        <div class="ed-label-row"><label class="label" for="pg-seo-description">SEO description</label><span class="ed-count" x-text="page.seo_description.length + ' / 160'" aria-hidden="true"></span></div>
                        <p class="error" id="pg-seo-description-err" x-show="err('page:seo_description')" x-text="err('page:seo_description')"></p>
                        <textarea class="textarea" id="pg-seo-description" rows="3" maxlength="160" x-model="page.seo_description" x-on:input="pageInput('seo_description')" aria-describedby="pg-seo-description-hint pg-seo-description-err" :aria-invalid="err('page:seo_description') ? 'true' : false"></textarea>
                        <p class="hint" id="pg-seo-description-hint">One or two sentences for search results. Empty uses the site description.</p>
                    </div>
                </div>
            </div>
        </template>

        {{-- Theme document: template, accent colour, site-wide search text --}}
        <template x-if="panel === 'theme' && theme">
            <div>
                <template x-if="templates.length > 1">
                    <fieldset class="ed-fieldset" aria-describedby="th-template-hint">
                        <legend class="label">Template</legend>
                        <p class="error" x-show="err('theme:template_key')" x-text="err('theme:template_key')"></p>
                        <div class="tpl-pick tpl-pick--compact">
                            <template x-for="t in templates" :key="t.key">
                                <label class="tpl-card" x-on:click.prevent="chooseTemplate(t)" x-on:keydown.enter.prevent="chooseTemplate(t)" x-on:keydown.space.prevent="chooseTemplate(t)"><input type="radio" name="th-template" :value="t.key" :checked="theme.template_key === t.key" x-on:change.prevent="chooseTemplate(t)"><span class="tpl-card__shot" :style="t.thumbnail ? 'background-image:url(' + JSON.stringify(t.thumbnail) + ')' : ''" aria-hidden="true"></span><span class="tpl-card__body"><strong><span x-text="t.name"></span><span class="tpl-card__tick">In use</span></strong><span x-text="t.description"></span></span></label>
                            </template>
                        </div>
                        <p class="hint" id="th-template-hint">Choose a template to put its pages and sections on your site, add its pages, or use only its look. You can undo it.</p>
                        <template x-if="templateUndo">
                            <div class="ed-tpl-undo">
                                <p><svg class="icon" aria-hidden="true"><use href="#i-history"/></svg><span x-text="(templateUndo.template || 'A template') + (templateUndo.mode === 'add' ? ' pages were added' : ' was applied') + (templateUndo.at ? ' ' + when(templateUndo.at) : '') + '.'"></span></p>
                                <button class="btn btn--secondary btn--sm" type="button" x-on:click="undoTemplate()">Undo it</button>
                            </div>
                        </template>
                    </fieldset>
                </template>
                <fieldset class="ed-fieldset" :class="{ 'ed-sub': templates.length > 1 }" aria-describedby="th-accent-hint">
                    <legend class="label">Accent colour</legend>
                    <p class="error" x-show="err('theme:accent_token')" x-text="err('theme:accent_token')"></p>
                    <template x-if="theme.style && theme.style.palette">
                        <p class="ed-warn"><svg class="icon" aria-hidden="true"><use href="#i-info"/></svg><span>Your own colours in Site style replace this accent. <button class="ed-reset" type="button" style="margin:0;color:inherit" x-on:click="showPanel('site-style')">Open Site style</button></span></p>
                    </template>
                    <div class="accent-pick">
                        <template x-for="t in accentTokens()" :key="t">
                            <label class="swatch"><input type="radio" name="th-accent" :value="t" :checked="theme.accent_token === t" x-on:change="theme.accent_token = t; themeInput('theme:accent_token')"><span :style="'--c:' + accentHex(t)"></span><small x-text="accentName(t)"></small></label>
                        </template>
                    </div>
                    <p class="hint" id="th-accent-hint">Buttons, links and highlights on every page. Every colour here is dark enough for white text on it.</p>
                </fieldset>
                <div class="ed-sub ed-fields">
                    <h3>Search engines</h3>
                    <div class="field">
                        <div class="ed-label-row"><label class="label" for="th-seo-title">Site title</label><span class="ed-count" x-text="theme.seo.title.length + ' / 70'" aria-hidden="true"></span></div>
                        <p class="error" id="th-seo-title-err" x-show="err('theme:seo.title')" x-text="err('theme:seo.title')"></p>
                        <input class="input" type="text" id="th-seo-title" maxlength="70" x-model="theme.seo.title" x-on:input="themeInput('theme:seo.title')" aria-describedby="th-seo-title-hint th-seo-title-err" :aria-invalid="err('theme:seo.title') ? 'true' : false">
                        <p class="hint" id="th-seo-title-hint">Used when a page has no SEO title of its own.</p>
                    </div>
                    <div class="field">
                        <div class="ed-label-row"><label class="label" for="th-seo-description">Site description</label><span class="ed-count" x-text="theme.seo.description.length + ' / 160'" aria-hidden="true"></span></div>
                        <p class="error" id="th-seo-description-err" x-show="err('theme:seo.description')" x-text="err('theme:seo.description')"></p>
                        <textarea class="textarea" id="th-seo-description" rows="3" maxlength="160" x-model="theme.seo.description" x-on:input="themeInput('theme:seo.description')" aria-describedby="th-seo-description-err" :aria-invalid="err('theme:seo.description') ? 'true' : false"></textarea>
                    </div>
                </div>
            </div>
        </template>

        {{-- Site style (theme.style, STYLE.md §4): own colours, fonts, text size, corners, buttons --}}
        <template x-if="panel === 'site-style' && theme">
            <div class="ed-site">
                <p class="error" x-show="err('theme:style')" x-text="err('theme:style')" style="margin-bottom:12px"></p>
                <div class="ed-sub">
                    <h3>Colours</h3>
                    <div class="ed-site__fields">
                        <template x-for="c in siteRows('colours')" :key="c.id">
                            @include('editor.partials.style-control')
                        </template>
                    </div>
                    <template x-if="!(theme.style && theme.style.palette)">
                        <p class="hint" style="margin-top:4px" x-text="'Using ' + templateName(theme.template_key) + '’s colours with the ' + accentName(theme.accent_token) + ' accent.'"></p>
                    </template>
                    <template x-if="siteWarnings().length">
                        <div style="margin-top:14px">
                            <template x-for="(w, wi) in siteWarnings()" :key="wi"><p class="ed-warn" role="status"><svg class="icon" aria-hidden="true"><use href="#i-alert"/></svg><span x-text="w"></span></p></template>
                        </div>
                    </template>
                </div>
                <div class="ed-sub">
                    <h3>Fonts</h3>
                    <div class="ed-site__fields">
                        <template x-for="c in siteRows('fonts')" :key="c.id">
                            @include('editor.partials.style-control')
                        </template>
                    </div>
                </div>
                <div class="ed-sub">
                    <h3>Size and shape</h3>
                    <div class="ed-site__fields">
                        <template x-for="c in siteRows('shape')" :key="c.id">
                            @include('editor.partials.style-control')
                        </template>
                    </div>
                </div>
                <div class="ed-style__foot">
                    <button class="btn btn--secondary" type="button" x-on:click="resetSiteStyle()" :disabled="!siteStyled()"><svg class="icon" aria-hidden="true"><use href="#i-undo"/></svg>Reset site style</button>
                    <p class="hint">Back to the template’s colours, fonts and shapes. Undo brings yours back.</p>
                </div>
            </div>
        </template>

        {{-- Menus (theme document): header with one level under each link, footer flat --}}
        <template x-if="panel === 'menus' && theme">
            <div>
                <div class="seg" role="radiogroup" aria-label="Menu to edit">
                    <label><input type="radio" name="menu-which" value="header" :checked="menusTab === 'header'" x-on:change="menusTab = 'header'; openItem = null"><span x-text="'Header · ' + menuCount('header')"></span></label>
                    <label><input type="radio" name="menu-which" value="footer" :checked="menusTab === 'footer'" x-on:change="menusTab = 'footer'; openItem = null"><span x-text="'Footer · ' + menuCount('footer')"></span></label>
                </div>
                <p class="error" x-show="err('menus:' + menusTab)" x-text="err('menus:' + menusTab)" style="margin-top:12px"></p>
                <p class="hint" x-show="!theme.menus[menusTab].length" style="margin-top:14px" x-text="menusTab === 'header' ? 'No links in the header yet.' : 'No links in the footer yet.'"></p>
                <ol class="ed-items" style="margin-top:14px" x-show="theme.menus[menusTab].length" :aria-label="menusTab === 'header' ? 'Header links' : 'Footer links'">
                    <template x-for="(item, mi) in theme.menus[menusTab]" :key="item.id">
                        <li>@include('editor.partials.menu-item', ['list' => 'theme.menus[menusTab]', 'item' => 'item', 'i' => 'mi', 'path' => "menusTab + '.' + mi", 'open' => 'openItem', 'nested' => true])</li>
                    </template>
                </ol>
                <button class="ed-add-item" type="button" x-on:click="addMenuItem(menusTab)" :disabled="menuCount(menusTab) >= 40"><svg class="icon" aria-hidden="true"><use href="#i-plus"/></svg>Add menu link</button>
                <p class="hint" style="margin-top:12px">Up to 40 links in each menu. Header links can hold one level of links under them.</p>
            </div>
        </template>

        {{-- Published versions of a page or of the theme --}}
        <template x-if="panel === 'revisions'">
            <div>
                <div class="field">
                    <label class="label" for="rv-doc">Versions of</label>
                    <select class="select" id="rv-doc" x-on:change="loadRevisions($event.target.value === 'theme' ? 'theme' : Number($event.target.value))">
                        <template x-for="p in pages" :key="p.id"><option :value="p.id" x-text="p.title" :selected="revs.doc === p.id"></option></template>
                        <option value="theme" :selected="revs.doc === 'theme'">Header, footer, menus and colour</option>
                    </select>
                </div>
                <p class="hint" style="margin-top:14px" x-show="revs.loading" role="status">Loading versions…</p>
                <p class="alert alert--bad" style="margin-top:14px" x-show="revs.error" x-text="revs.error"></p>
                <p class="hint" style="margin-top:14px" x-show="!revs.loading && !revs.error && !revs.list.length">Not published yet. Each time you publish, the version that goes live is kept here.</p>
                <ol class="ed-revs" style="margin-top:10px" x-show="revs.list.length">
                    <template x-for="(r, ri) in revs.list" :key="r.id">
                        <li class="ed-rev">
                            <span class="ed-rev__text"><span class="ed-rev__when" x-text="when(r.published_at) || 'Unknown date'"></span><span class="ed-rev__by" x-text="revBy(r) + (ri === 0 ? ' · live now' : '')"></span></span>
                            <button class="btn btn--secondary" type="button" :class="{ 'is-pending': revs.busy === r.id }" x-on:click="restoreRevision(r)">Restore<span class="sr-only" x-text="' the version of ' + when(r.published_at)"></span></button>
                        </li>
                    </template>
                </ol>
                <p class="hint" style="margin-top:14px">Restoring copies that version into your draft. Visitors keep seeing the live version until you publish. The newest 30 versions are kept.</p>
            </div>
        </template>
    </div>

    <template x-if="panel === 'section' && current && sel.scope === 'page'">
        <div class="ed-right__foot">
            <button class="btn btn--secondary" type="button" x-on:click="toggleHidden(current)"><svg class="icon" aria-hidden="true"><use :href="current.hidden ? '#i-eye' : '#i-eye-off'" href="#i-eye-off"/></svg><span x-text="current.hidden ? 'Show' : 'Hide'"></span></button>
            <button class="btn btn--secondary" type="button" x-on:click="duplicateSection(currentIndex)"><svg class="icon" aria-hidden="true"><use href="#i-copy"/></svg>Duplicate</button>
            <button class="btn btn--danger" type="button" x-on:click="removeSection(currentIndex)"><svg class="icon" aria-hidden="true"><use href="#i-trash"/></svg>Remove<span class="sr-only" x-text="' ' + defName(current.type)"></span></button>
        </div>
    </template>
    <template x-if="panel === 'page' && page">
        <div class="ed-right__foot">
            <button class="btn btn--secondary" type="button" x-on:click="duplicatePage(pageEntry())"><svg class="icon" aria-hidden="true"><use href="#i-copy"/></svg>Duplicate page</button>
            <button class="btn btn--danger" type="button" x-show="!isHome" x-on:click="deletePage(pageEntry())"><svg class="icon" aria-hidden="true"><use href="#i-trash"/></svg>Delete page</button>
        </div>
    </template>
</aside>
