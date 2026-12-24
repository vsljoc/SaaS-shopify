{{--
    Visual page editor, full screen. Design: design/pages/editor.html (+ --phone, --media, --library, --publish).

    Needs: $site (App\Models\Tenant) and $boot: the editor state as an array or a JSON string, the same
    shape as GET /sites/{id}/editor/state (design/notes/BUILDER.md §4): site, pages, theme (draft),
    definitions, accents, urls; optional theme_status, template (manifest with theme colours), presets
    (a new section per type, Registry::make), page + sections + media for the first page.
    Behaviour: resources/js/editor.js (Alpine, loaded only here). The preview runs
    resources/js/editor-frame.js, loaded by the storefront layout when ?editing=1.
--}}
@php
    $bootData = is_string($boot ?? null) ? json_decode($boot, true) : ($boot ?? []);
    $bootData = is_array($bootData) ? $bootData : [];
    $user = auth()->user();
    $initials = collect(explode(' ', trim($user?->name ?? '')))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') ?: '?';
    $siteMark = mb_strtoupper(mb_substr($site->store_name ?? '?', 0, 1));
    // Same quiet colour pair per site as the admin shell (layouts/admin.blade.php).
    $markPairs = [['#d9ece6', '#075b50'], ['#e3eaf2', '#194c71'], ['#f1e6d6', '#7a4f00'], ['#efe3e8', '#623044'], ['#dff0ef', '#0f6b6b'], ['#ebe8f3', '#493e77']];
    [$markBg, $markInk] = $markPairs[abs(crc32((string) $site->id)) % count($markPairs)];
    $isStore = $site->site_type === 'ecommerce';
    $adminUrl = $isStore && Route::has('admin.orders.index') ? route('admin.orders.index', $site->id)
        : (Route::has('sites.projects') && ! $isStore ? route('sites.projects', $site->id) : route('dashboard'));
    $bootJson = json_encode($bootData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '{}';
    // A template's workspace site (design/notes/TEMPLATES.md §3): null | {name, url, version_label}.
    $workspaceTemplate = $workspaceTemplate ?? null;
@endphp
@section('title', 'Editor · '.$site->store_name)
@push('head')
    <meta name="robots" content="noindex,nofollow">
    @vite('resources/js/editor.js')
@endpush
<!doctype html>
<html lang="en">
<head>
@include('partials.head')
</head>
<body @class(['ed-body', 'ed-body--tpl' => $workspaceTemplate])>
<a class="skip-link" href="#ed-panel">Skip to the settings</a>
@include('editor.partials.icons')
<noscript><div class="alert alert--warn" style="margin:16px"><span>The editor needs JavaScript. Turn it on in your browser, then reload this page.</span></div></noscript>
<script type="application/json" id="editor-boot">{!! $bootJson !!}</script>

@if ($workspaceTemplate)
    {{-- This site is a template's workspace: say so, and point to where it is released. --}}
    <aside class="ed-tpl" aria-label="Template workspace">
        <p class="ed-tpl__text"><span class="ed-tpl__what">Template<span class="ed-tpl__wide"> workspace</span></span><span class="ed-tpl__sep" aria-hidden="true">·</span><span class="ed-tpl__name">{{ $workspaceTemplate['name'] ?? '' }}</span>@if (filled($workspaceTemplate['version_label'] ?? null))<span class="ed-tpl__sep ed-tpl__opt" aria-hidden="true">·</span><span class="ed-tpl__opt">{{ $workspaceTemplate['version_label'] }}</span>@endif</p>
        <a class="ed-tpl__link" href="{{ $workspaceTemplate['url'] }}"><span class="ed-tpl__long">Release from the template page</span><span class="ed-tpl__short" aria-hidden="true">Template page</span><x-icon name="arrow-right" /></a>
    </aside>
@endif

<div class="ed" id="editor" x-data="editor"
     :data-sheet="sheet" :data-panel="panelOpen ? 'open' : ''"
     data-base="{{ url('/sites/'.$site->id) }}"
     data-name="{{ $site->store_name }}"
     data-host="{{ $site->platform_host }}"
     data-live="{{ $site->publicUrl() }}"
     data-admin="{{ $adminUrl }}"
     data-kind="{{ $site->site_type }}">

    @include('editor.partials.top', ['adminUrl' => $adminUrl, 'siteMark' => $siteMark, 'markBg' => $markBg, 'markInk' => $markInk, 'initials' => $initials, 'user' => $user])

    @include('editor.partials.left', ['user' => $user])

    <div class="ed-work">
        @include('editor.partials.canvas')
        @include('editor.partials.panel')
    </div>

    <aside class="ed-helper" aria-label="Editor helper">
        <button class="ed-helper__toggle" type="button" x-on:click="helper.open = !helper.open" :aria-expanded="helper.open" aria-controls="ed-helper-panel">Help me design</button>
        <div class="ed-helper__panel" id="ed-helper-panel" x-show="helper.open" x-cloak>
            <div class="ed-helper__head"><h2>Editor helper</h2><button type="button" class="ed-ib" x-on:click="helper.open = false" aria-label="Close helper">×</button></div>
            <p class="ed-helper__reply" role="status" x-text="helper.reply"></p>
            <form x-on:submit.prevent="planHeaderLink()">
                <label for="helper-message">Describe the change</label>
                <textarea class="input" id="helper-message" x-model="helper.message" x-on:input="helper.aiSuggested = false; helper.proposed = false" maxlength="500" placeholder="Add Blogs to the header and link it to my Blogs page" required></textarea>
                <p class="hint">Your request text is sent to the platform's configured AI providers (OpenAI or Anthropic), including fallback. The editor does not send your site's page list or page content. Successful suggestions use workspace AI credits; failed requests release their reservation.</p>
                <label for="helper-label">Header link name</label>
                <input class="input" id="helper-label" x-model="helper.label" x-on:input="helper.proposed = false" maxlength="40" placeholder="Blogs">
                <label for="helper-page">Page it opens</label>
                <select class="select" id="helper-page" x-model="helper.pageId" x-on:change="helper.proposed = false">
                    <option value="">Choose a page</option>
                    <template x-for="page in pages" :key="page.id"><option :value="String(page.id)" x-text="page.title"></option></template>
                </select>
                <button class="btn btn--secondary" type="submit" :disabled="helper.busy" x-text="helper.busy ? 'Thinking…' : (helper.aiSuggested ? 'Review change' : 'Ask AI')"></button>
            </form>
            <button class="btn" type="button" x-show="helper.proposed" x-on:click="applyHeaderLink()" :disabled="helper.busy" x-text="helper.busy ? 'Saving…' : 'Apply to this site’s draft'"></button>
            <p class="hint">Changes affect this site only. Publish separately to make them live.</p>
        </div>
    </aside>

    <div class="ed-scrim" x-show="sheet" x-cloak x-on:click="closeSheet()" aria-hidden="true"></div>

    <nav class="ed-bottom" aria-label="Editor panels">
        <button type="button" data-sheet-btn="pages" aria-controls="ed-left" :aria-expanded="sheet === 'pages'" aria-expanded="false" x-on:click="toggleSheet('pages')"><svg class="icon" aria-hidden="true"><use href="#i-page"/></svg>Pages</button>
        <button type="button" data-sheet-btn="sections" aria-controls="ed-left" :aria-expanded="sheet === 'sections'" aria-expanded="false" x-on:click="toggleSheet('sections')"><svg class="icon" aria-hidden="true"><use href="#i-layers"/></svg>Sections</button>
        <button type="button" data-sheet-btn="settings" aria-controls="ed-panel" :aria-expanded="sheet === 'settings'" aria-expanded="false" x-on:click="toggleSheet('settings')"><svg class="icon" aria-hidden="true"><use href="#i-sliders"/></svg><span class="ed-bottom__sel">Settings</span><span class="sr-only" x-text="current ? ' for ' + defName(current.type) : ''"></span><span class="dot" x-show="errorCount" x-cloak aria-hidden="true"></span></button>
    </nav>

    <p class="sr-only" aria-live="polite" x-text="announce"></p>

    <div class="alert ed-toast" :class="toast && toast.kind === 'bad' ? 'alert--bad' : 'alert--ok'" x-show="toast" x-cloak>
        <svg class="icon" aria-hidden="true"><use :href="toast && toast.kind === 'bad' ? '#i-alert' : '#i-check'" href="#i-check"/></svg>
        <span><span x-text="toast ? toast.text : ''"></span> <template x-if="toast && toast.link"><a :href="toast.link.href" target="_blank" rel="noopener" x-text="toast.link.text"></a></template></span>
        <button class="ed-ib ed-ib--sm" type="button" x-on:click="toast = null"><svg class="icon" aria-hidden="true"><use href="#i-close"/></svg><span class="sr-only">Dismiss</span></button>
    </div>

    @include('editor.partials.dialogs')
</div>
</body>
</html>
