{{-- Editor top bar: way back, page picker, save state, preview width, undo/redo, Preview, Save draft, Publish, account. --}}
<header class="ed-top">
    <a class="ed-back" href="{{ $adminUrl }}" x-on:click="leave($event)">
        <svg class="icon" aria-hidden="true"><use href="#i-back"/></svg>
        <span class="site-mark" style="background:{{ $markBg }};color:{{ $markInk }}" aria-hidden="true">{{ $siteMark }}</span>
        <span class="ed-back__text"><span class="ed-back__name">{{ $site->store_name }}</span><span class="ed-back__sub">Back to site admin</span></span>
        <span class="sr-only"> (leave the editor)</span>
    </a>
    <h1 class="sr-only" x-text="(page ? 'Editing ' + page.title : 'Editor') + ' · ' + site.name">Editor · {{ $site->store_name }}</h1>

    <div class="ed-pagepick">
        <label class="sr-only" for="ed-page">Page you are editing</label>
        <select class="select" id="ed-page" x-ref="pagePick" x-on:change="openPage($event.target.value)" :disabled="loadingPage">
            <template x-for="p in pages" :key="p.id"><option :value="p.id" x-text="p.title" :selected="p.id === pageId"></option></template>
        </select>
    </div>

    <p class="ed-state" :data-state="stateKind" x-cloak>
        <template x-if="stateKind !== 'error'"><span><span class="ed-state__long" x-text="stateLong"></span><span class="ed-state__short" x-text="stateShort"></span></span></template>
        <template x-if="stateKind === 'error'"><span><span class="ed-state__long">Not saved · <button type="button" x-on:click="showFirstError()" x-text="errorCount ? errorCount + (errorCount === 1 ? ' field needs' : ' fields need') + ' fixing' : lastError"></button></span><span class="ed-state__short"><button type="button" x-on:click="showFirstError()">Not saved</button></span></span></template>
    </p>

    <div class="ed-top__devices">
        <div class="ed-devices" role="group" aria-label="Preview width">
            <button class="ed-ib" type="button" :aria-pressed="device === 'desktop'" aria-pressed="true" x-on:click="setDevice('desktop')" title="Desktop, 1280 px wide"><svg class="icon" aria-hidden="true"><use href="#i-desktop"/></svg><span class="sr-only">Desktop</span></button>
            <button class="ed-ib" type="button" :aria-pressed="device === 'tablet'" aria-pressed="false" x-on:click="setDevice('tablet')" title="Tablet, 768 px wide"><svg class="icon" aria-hidden="true"><use href="#i-tablet"/></svg><span class="sr-only">Tablet</span></button>
            <button class="ed-ib" type="button" :aria-pressed="device === 'phone'" aria-pressed="false" x-on:click="setDevice('phone')" title="Phone, 390 px wide"><svg class="icon" aria-hidden="true"><use href="#i-phone"/></svg><span class="sr-only">Phone</span></button>
            <span class="ed-devices__zoom" x-text="zoom + '%'" title="The page is scaled to fit"></span>
        </div>
    </div>

    <div class="ed-top__right">
        @include('partials.ai-balance')
        <div class="ed-top__history">
            <button class="ed-ib" type="button" x-on:click="undo()" :disabled="!canUndo" disabled title="Undo (Ctrl+Z)"><svg class="icon" aria-hidden="true"><use href="#i-undo"/></svg><span class="sr-only">Undo</span></button>
            <button class="ed-ib" type="button" x-on:click="redo()" :disabled="!canRedo" disabled title="Redo (Ctrl+Shift+Z)"><svg class="icon" aria-hidden="true"><use href="#i-redo"/></svg><span class="sr-only">Redo</span></button>
        </div>
        <a class="btn btn--ghost ed-top__preview" :href="previewHref()" href="{{ url('/sites/'.$site->id.'/preview') }}" target="_blank" rel="noopener" title="Opens your last saved draft"><svg class="icon" aria-hidden="true"><use href="#i-external"/></svg><span class="ed-preview__text">Preview</span><span class="sr-only"> the saved draft (opens in a new tab)</span></a>
        <button class="btn btn--secondary ed-save" type="button" :class="{ 'is-pending': saving, 'is-dirty': dirty }" :aria-busy="saving ? 'true' : false" x-on:click="save()" title="Save draft (Ctrl+S)"><span class="ed-save__long">Save draft</span><span class="ed-save__short">Save</span></button>
        <button class="btn ed-publish" type="button" aria-haspopup="dialog" x-on:click="openPublish()">Publish<span class="count" x-show="publishList.length" x-cloak x-text="publishList.length" :aria-label="publishList.length + (publishList.length === 1 ? ' change' : ' changes') + ' to publish'"></span></button>
        <details class="menu account-menu">
            <summary class="account-btn" aria-label="Account menu"><span class="avatar">{{ $initials }}</span></summary>
            <div class="menu__list" role="menu">
                <p class="hint" style="padding:6px 10px 4px">{{ $user?->name }}</p>
                <a role="menuitem" href="{{ route('sites.index') }}">Your sites</a>
                <a role="menuitem" href="{{ route('settings.edit') }}">Account settings</a>
                <hr>
                <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" role="menuitem">Log out</button></form>
            </div>
        </details>
    </div>
</header>
