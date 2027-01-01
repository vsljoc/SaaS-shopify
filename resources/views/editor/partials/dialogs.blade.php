{{-- Modal dialogs (native <dialog>, opened with showModal so focus stays inside; focus returns to the opener on close). --}}

{{-- Section library: every section type this kind of site can use, grouped, with a one-line description --}}
<dialog class="dialog ed-dialog ed-dialog--wide" x-ref="dlg_library" aria-labelledby="lib-h" aria-describedby="lib-where" x-on:close="dialogClosed('library')">
    <div class="ed-dialog__inner">
        <div class="ed-dialog__head">
            <div style="flex:1;min-width:0"><h2 id="lib-h">Add a section</h2><p id="lib-where" x-text="libAfterText()"></p></div>
            <button class="ed-ib" type="button" x-on:click="closeDialog('library')"><svg class="icon" aria-hidden="true"><use href="#i-close"/></svg><span class="sr-only">Close</span></button>
        </div>
        <div class="ed-lib">
            <nav class="ed-lib__nav" aria-label="Section groups">
                <a href="#lib-top" :aria-current="lib.group === 'all' ? 'true' : false" x-on:click.prevent="lib.group = 'all'; $refs.libMain.scrollTop = 0">All<small x-text="libCount"></small></a>
                <template x-for="g in libGroups" :key="g.key">
                    <a :href="'#lib-' + g.key" :aria-current="lib.group === g.key ? 'true' : false" x-on:click.prevent="lib.group = g.key; document.getElementById('lib-' + g.key)?.scrollIntoView({ block: 'start' })"><span x-text="g.name"></span><small x-text="g.items.length"></small></a>
                </template>
            </nav>
            <div class="ed-lib__main" x-ref="libMain" id="lib-top">
                <div class="ed-search ed-lib__search">
                    <svg class="icon" aria-hidden="true"><use href="#i-search"/></svg>
                    <label class="sr-only" for="lib-q">Search sections</label>
                    <input class="input" id="lib-q" type="search" x-ref="libSearch" x-model="lib.q" placeholder="Search sections, for example “questions”" autocomplete="off">
                </div>
                <p class="ed-lib__empty" x-show="!libCount" x-text="lib.q ? 'No section matches “' + lib.q + '”.' : 'No sections are available for this site yet.'"></p>
                <template x-for="g in libGroups" :key="g.key">
                    <section class="ed-lib__group" :id="'lib-' + g.key" :aria-labelledby="'lib-' + g.key + '-h'">
                        <h3 :id="'lib-' + g.key + '-h'" x-text="g.name"></h3>
                        <ul class="ed-lib__list" role="list">
                            <template x-for="d in g.items" :key="d.key">
                                <li><button class="ed-lib-card" type="button" x-on:click="addSection(d.key)">
                                    <span class="ed-lib-card__art" aria-hidden="true"><svg viewBox="0 0 84 54" x-html="art(d)"></svg></span>
                                    <span><strong x-text="d.name"></strong><span x-text="d.description"></span></span>
                                </button></li>
                            </template>
                        </ul>
                    </section>
                </template>
            </div>
        </div>
    </div>
</dialog>

{{-- Media picker: the site's pictures, upload with progress, alt text, delete (409 when in use) --}}
<dialog class="dialog ed-dialog ed-dialog--wide" x-ref="dlg_media" aria-labelledby="media-h" x-on:close="dialogClosed('media')">
    <div class="ed-dialog__inner">
        <div class="ed-dialog__head">
            <div style="flex:1;min-width:0"><h2 id="media-h">Choose a picture</h2><p x-text="md.label ? 'For ' + md.label : 'Your pictures'"></p></div>
            <button class="ed-ib" type="button" x-on:click="closeDialog('media')"><svg class="icon" aria-hidden="true"><use href="#i-close"/></svg><span class="sr-only">Close</span></button>
        </div>
        <div class="ed-media">
            <div class="ed-media__main ed-drop" :class="{ 'is-over': md.over }"
                 x-on:dragover.prevent="md.over = true" x-on:dragleave="if (!$el.contains($event.relatedTarget)) md.over = false"
                 x-on:drop.prevent="md.over = false; mdFiles($event.dataTransfer.files)">
                <div class="ed-media__bar">
                    <button class="btn btn--secondary" type="button" x-ref="mediaUpload" x-on:click="$refs.mediaFile.click()" aria-describedby="media-limits"><svg class="icon" aria-hidden="true"><use href="#i-upload"/></svg>Upload pictures</button>
                    <input class="sr-only" type="file" x-ref="mediaFile" accept="image/jpeg,image/png,image/webp" multiple tabindex="-1" aria-hidden="true" x-on:change="mdFiles($event.target.files); $event.target.value = ''">
                    <p class="hint" id="media-limits">JPG, PNG or WebP, up to 8 MB each. Drop files here too. Large pictures are resized for every screen.</p>
                </div>
                <p class="alert alert--bad" role="alert" x-show="md.error" x-text="md.error" style="margin-bottom:12px"></p>
                <ul class="ed-grid" role="list" aria-label="Your pictures, newest first">
                    <template x-for="u in md.uploads" :key="u.key">
                        <li>
                            <div class="ed-tile ed-tile--up" :class="{ 'ed-tile--bad': u.error }" :role="u.error ? 'alert' : 'status'">
                                <template x-if="u.preview && !u.error"><img :src="u.preview" alt=""></template>
                                <span x-text="u.error || u.name"></span>
                                <template x-if="!u.error"><div class="meter__track" role="progressbar" :aria-label="'Uploading ' + u.name" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="u.progress"><div class="meter__fill" :style="'width:' + u.progress + '%'"></div></div></template>
                                <template x-if="!u.error"><span style="font-weight:500;color:var(--muted)" x-text="u.progress + '% of ' + formatBytes(u.size)"></span></template>
                                <template x-if="u.error"><button class="btn btn--ghost btn--sm" type="button" x-on:click="mdDismiss(u)">Dismiss</button></template>
                            </div>
                        </li>
                    </template>
                    <template x-for="m in md.items" :key="m.id">
                        <li>
                            <button class="ed-tile" type="button" :aria-pressed="md.sel === m.id" x-on:click="mdPick(m)" x-on:dblclick="mdPick(m); mdUse()">
                                <img :src="m.thumb || m.url" alt="" loading="lazy">
                                <template x-if="!m.alt"><span class="ed-tile__noalt" aria-hidden="true">No alt text</span></template>
                                <span class="sr-only" x-text="(m.alt || 'Picture without alt text') + ', ' + mdFacts(m)"></span>
                            </button>
                        </li>
                    </template>
                </ul>
                <div class="ed-media__none" x-show="!md.loading && !md.items.length && !md.uploads.length && !md.error"><strong>No pictures yet.</strong><span>Upload your first picture, or drop it here.</span></div>
                <p class="hint" style="margin-top:12px" x-show="md.loading" role="status">Loading pictures…</p>
                <div class="ed-media__more" x-show="md.next && !md.loading"><button class="btn btn--secondary btn--sm" type="button" x-on:click="loadMedia()">Show more pictures</button></div>
            </div>
            <aside class="ed-media__aside" :class="{ 'is-open': mdSelected }" aria-labelledby="media-sel-h">
                <h3 class="sr-only" id="media-sel-h">Selected picture</h3>
                <template x-if="!mdSelected">
                    <div class="ed-media__none"><strong>No picture selected</strong><span>Choose one to see its size, edit its alt text or delete it.</span></div>
                </template>
                <template x-if="mdSelected">
                    <div>
                        <div class="ed-media__preview"><img :src="mdSelected.url || mdSelected.thumb" alt=""></div>
                        <p class="ed-media__facts" x-text="mdFacts(mdSelected)"></p>
                        <div class="field">
                            <div class="ed-label-row"><label class="label" for="media-alt">Alt text</label><span class="ed-count" x-text="md.alt.length + ' / 200'" aria-hidden="true"></span></div>
                            <textarea class="textarea" id="media-alt" rows="3" maxlength="200" x-model="md.alt" x-on:input="md.altSaved = false" aria-describedby="media-alt-hint"></textarea>
                            <p class="hint" id="media-alt-hint">Say what the picture shows for people who cannot see it. Saved for every place the picture is used.</p>
                            <div><button class="btn btn--secondary btn--sm" type="button" :class="{ 'is-pending': md.altBusy }" :disabled="md.alt.trim() === (mdSelected.alt || '')" x-on:click="mdSaveAlt()" x-text="md.altSaved ? 'Alt text saved' : 'Save alt text'"></button></div>
                        </div>
                        <template x-if="md.usedOn">
                            <div class="alert alert--bad" role="alert"><svg class="icon" aria-hidden="true"><use href="#i-alert"/></svg><div><strong>This picture is in use, so it was not deleted.</strong> <span x-text="md.usedOn.length ? 'It shows on:' : 'It is still used on your site.'"></span><ul x-show="md.usedOn.length"><template x-for="t in md.usedOn"><li x-text="t"></li></template></ul>Choose another picture there first.</div></div>
                        </template>
                        <button class="btn btn--danger btn--sm ed-media__del" type="button" :class="{ 'is-pending': md.delBusy }" x-on:click="mdDelete()"><svg class="icon" aria-hidden="true"><use href="#i-trash"/></svg>Delete picture</button>
                    </div>
                </template>
            </aside>
        </div>
        <div class="dialog__foot">
            <p class="grow" x-text="md.sel ? '1 picture selected' : 'No picture selected'"></p>
            <button class="btn btn--secondary" type="button" x-on:click="closeDialog('media')">Cancel</button>
            <button class="btn" type="button" :disabled="!md.sel" x-on:click="mdUse()">Use this picture</button>
        </div>
    </div>
</dialog>

{{-- Publish: what goes live --}}
<dialog class="dialog ed-dialog" x-ref="dlg_publish" aria-labelledby="pub-h" aria-describedby="pub-sub" x-on:close="dialogClosed('publish')">
    <div class="ed-dialog__inner">
        <div class="ed-dialog__head">
            <div style="flex:1;min-width:0">
                <h2 id="pub-h" x-text="publishList.length ? 'Publish ' + publishList.length + (publishList.length === 1 ? ' change?' : ' changes?') : 'Everything is live'"></h2>
                <p id="pub-sub" x-text="publishList.length ? 'Visitors to ' + site.host + ' see them straight away.' : 'Your drafts match ' + site.host + '.'"></p>
            </div>
            <button class="ed-ib" type="button" x-on:click="closeDialog('publish')"><svg class="icon" aria-hidden="true"><use href="#i-close"/></svg><span class="sr-only">Close</span></button>
        </div>
        <div class="ed-dialog__body">
            <template x-if="!publishList.length"><p class="hint">There is nothing new to publish. Edit a page and save it, then publish here.</p></template>
            <ul class="ed-changes" role="list" x-show="publishList.length">
                <template x-for="c in publishList" :key="c.key">
                    <li class="ed-change"><span class="ed-change__text"><strong x-text="c.title"></strong><span x-text="c.text"></span></span><span class="badge" :class="c.badge === 'Changed' ? 'badge--warn' : ''" x-text="c.badge"></span></li>
                </template>
            </ul>
            <div class="ed-publish-note" x-show="publishList.length">
                <p x-show="dirty"><svg class="icon" aria-hidden="true"><use href="#i-info"/></svg><span>Your unsaved edits are saved first.</span></p>
                <p x-show="unchangedPages.length"><svg class="icon" aria-hidden="true"><use href="#i-check"/></svg><span x-text="listWords(unchangedPages) + (unchangedPages.length === 1 ? ' has no changes and stays as it is.' : ' have no changes and stay as they are.')"></span></p>
                <p><svg class="icon" aria-hidden="true"><use href="#i-history"/></svg><span>The live versions are kept, so you can restore any of them later.</span></p>
            </div>
            <p class="alert alert--bad" role="alert" x-show="pub.error" x-text="pub.error" style="margin-top:14px"></p>
        </div>
        <div class="dialog__foot">
            <button class="btn btn--secondary" type="button" x-show="publishList.length" x-on:click="closeDialog('publish')">Cancel</button>
            <button class="btn" type="button" x-show="publishList.length" :class="{ 'is-pending': pub.busy }" :aria-busy="pub.busy ? 'true' : false" x-on:click="publish()" x-text="'Publish ' + publishList.length + (publishList.length === 1 ? ' change' : ' changes')"></button>
            <button class="btn" type="button" x-show="!publishList.length" x-on:click="closeDialog('publish')">Close</button>
        </div>
    </div>
</dialog>

{{-- Apply a template (SiteTemplateApplyService): its whole site, its pages, or only its look --}}
<dialog class="dialog ed-dialog" x-ref="dlg_template" aria-labelledby="tpl-h" aria-describedby="tpl-sub" x-on:close="dialogClosed('template')">
    <form class="ed-dialog__inner" method="dialog" novalidate x-on:submit.prevent="applyTemplate()">
        <div class="ed-dialog__head">
            <div style="flex:1;min-width:0">
                <h2 id="tpl-h" x-text="'Use ' + tpl.name + '?'"></h2>
                <p id="tpl-sub">Choose how much of the template to bring in. Only your drafts change: visitors see it after you publish.</p>
            </div>
            <button class="ed-ib" type="button" x-on:click="closeDialog('template')"><svg class="icon" aria-hidden="true"><use href="#i-close"/></svg><span class="sr-only">Close</span></button>
        </div>
        <div class="ed-dialog__body">
            <fieldset class="ed-tpl-modes">
                <legend class="sr-only">How to use the template</legend>
                <label class="ed-tpl-mode"><input type="radio" name="tpl-mode" value="replace" x-model="tpl.mode"><span><strong>Make the whole site like this template</strong><small>Its pages, sections, header, footer, menus and style become your drafts. Pages with the same address are replaced; your other pages stay. Products, projects and messages are not touched.</small></span></label>
                <label class="ed-tpl-mode"><input type="radio" name="tpl-mode" value="add" x-model="tpl.mode"><span><strong>Only add its pages</strong><small>The template’s pages (all but its home page) are added as new draft pages. Everything you have stays as it is.</small></span></label>
                <label class="ed-tpl-mode"><input type="radio" name="tpl-mode" value="look" x-model="tpl.mode"><span><strong>Only use its look</strong><small>Fonts, colours and layout change. Your pages and sections stay as they are.</small></span></label>
            </fieldset>
            <div class="ed-publish-note">
                <p x-show="tpl.mode !== 'look'"><svg class="icon" aria-hidden="true"><use href="#i-history"/></svg><span>You can undo it from Theme until you apply another template.</span></p>
                <p x-show="dirty && tpl.mode !== 'look'"><svg class="icon" aria-hidden="true"><use href="#i-info"/></svg><span>Your unsaved edits are saved first.</span></p>
            </div>
            <p class="alert alert--bad" role="alert" x-show="tpl.error" x-text="tpl.error" style="margin-top:14px"></p>
        </div>
        <div class="dialog__foot">
            <button class="btn btn--secondary" type="button" x-on:click="closeDialog('template')">Cancel</button>
            <button class="btn" type="submit" :class="{ 'is-pending': tpl.busy }" :aria-busy="tpl.busy ? 'true' : false" :disabled="tpl.busy" x-text="tpl.mode === 'replace' ? 'Use ' + tpl.name : (tpl.mode === 'add' ? 'Add its pages' : 'Use its look')"></button>
        </div>
    </form>
</dialog>

{{-- Add a page (blank or a copy) --}}
<dialog class="dialog ed-dialog" x-ref="dlg_addPage" aria-labelledby="add-h" x-on:close="dialogClosed('addPage')">
    <form class="ed-dialog__inner" method="dialog" novalidate x-on:submit.prevent="submitAddPage()">
        <div class="ed-dialog__head">
            <h2 id="add-h">Add a page</h2>
            <button class="ed-ib" type="button" x-on:click="closeDialog('addPage')"><svg class="icon" aria-hidden="true"><use href="#i-close"/></svg><span class="sr-only">Close</span></button>
        </div>
        <div class="ed-dialog__body">
            <div class="field">
                <label class="label" for="ap-title">Page title</label>
                <p class="error" id="ap-title-err" x-show="addPg.errors.title" x-text="addPg.errors.title"></p>
                <input class="input" type="text" id="ap-title" x-ref="addTitle" maxlength="120" required x-model="addPg.title" x-on:input="addTitleInput()" :aria-invalid="addPg.errors.title ? 'true' : false" :aria-describedby="addPg.errors.title ? 'ap-title-err' : null">
            </div>
            <div class="field">
                <label class="label" for="ap-slug">Address <span class="opt">(optional)</span></label>
                <p class="error" id="ap-slug-err" x-show="addPg.errors.slug" x-text="addPg.errors.slug"></p>
                <div class="input-affix"><span class="affix" aria-hidden="true">/</span><input class="input" type="text" id="ap-slug" maxlength="80" autocapitalize="off" spellcheck="false" :value="addPg.slug" x-on:input="addPg.slugTouched = true; addPg.slug = $event.target.value.toLowerCase().replace(/[^a-z0-9-]+/g, '-').replace(/-{2,}/g, '-'); $event.target.value = addPg.slug" :aria-invalid="addPg.errors.slug ? 'true' : false" aria-describedby="ap-slug-hint ap-slug-err"></div>
                <p class="hint" id="ap-slug-hint" x-text="site.host + '/' + (addPg.slug || 'made-from-the-title')"></p>
            </div>
            <fieldset class="ed-fieldset">
                <legend class="label">Start from</legend>
                <label class="choice choice--radio"><input type="radio" name="ap-from" value="blank" :checked="addPg.from === 'blank'" x-on:change="addPg.from = 'blank'"><span class="choice__title">A blank page</span><span class="choice__text">Header and footer only. Add sections next.</span></label>
                <label class="choice choice--radio"><input type="radio" name="ap-from" value="copy" :checked="addPg.from === 'copy'" x-on:change="addPg.from = 'copy'"><span class="choice__title">A copy of another page</span><span class="choice__text">Every section with its words and pictures.</span></label>
                <template x-if="addPg.from === 'copy'">
                    <div class="field"><label class="label" for="ap-copy">Page to copy</label>
                        <select class="select" id="ap-copy" x-on:change="addPg.copyOf = Number($event.target.value)">
                            <template x-for="p in pages" :key="p.id"><option :value="p.id" x-text="p.title" :selected="p.id === addPg.copyOf"></option></template>
                        </select>
                    </div>
                </template>
                <template x-if="bookingPages.length">
                    <label class="choice choice--radio"><input type="radio" name="ap-from" value="booking" :checked="addPg.from === 'booking'" x-on:change="addPg.from = 'booking'; chooseBooking(addPg.booking)"><span class="choice__title">A booking page from your calendar</span><span class="choice__text">Visitors pick a free time right on this page.</span></label>
                </template>
                <template x-if="addPg.from === 'booking'">
                    <div class="field"><label class="label" for="ap-booking">Booking page to show</label>
                        <select class="select" id="ap-booking" x-on:change="chooseBooking($event.target.value)">
                            <template x-for="p in bookingPages" :key="p.id"><option :value="p.id" x-text="p.title + (p.active ? '' : ' (off)')" :selected="p.id === addPg.booking"></option></template>
                        </select>
                    </div>
                </template>
            </fieldset>
        </div>
        <div class="dialog__foot">
            <button class="btn btn--secondary" type="button" x-on:click="closeDialog('addPage')">Cancel</button>
            <button class="btn" type="submit" :class="{ 'is-pending': addPg.busy }" :aria-busy="addPg.busy ? 'true' : false">Add page</button>
        </div>
    </form>
</dialog>

{{-- Confirm (remove, delete, restore, leave) --}}
<dialog class="dialog" x-ref="dlg_confirm" aria-labelledby="ed-confirm-h" aria-describedby="ed-confirm-text" x-on:close="dialogClosed('confirm')">
    <form method="dialog">
        <div class="dialog__body">
            <h2 id="ed-confirm-h" x-text="dlg.title"></h2>
            <p id="ed-confirm-text" x-text="dlg.text"></p>
        </div>
        <div class="dialog__foot">
            <button class="btn btn--secondary" value="cancel" x-ref="confirmCancel" x-text="dlg.cancel"></button>
            <button class="btn btn--secondary" value="alt" x-show="dlg.alt" x-text="dlg.alt"></button>
            <button class="btn" :class="{ 'btn--danger': dlg.danger }" value="ok" x-text="dlg.ok"></button>
        </div>
    </form>
</dialog>
