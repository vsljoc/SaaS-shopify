@extends('layouts.app')

@section('title', 'Design and publish')

@push('css')
<style>
.builder-grid{display:grid;gap:28px;grid-template-columns:minmax(0,1fr) 22rem;align-items:start}
.builder-section{background:#fff;border:1px solid #e1e7e0;border-radius:16px;padding:26px}
.builder-section + .builder-section{margin-top:22px}
.builder-section h2{font-size:18px;font-weight:750;margin:0}
.builder-hint{color:#52665c;font-size:14px;margin:6px 0 0}
.field{display:block;margin-top:18px}
.field > span:first-child{display:block;font-weight:650}
.field-hint{display:block;font-size:13px;color:#52665c;margin-top:2px}
.field input[type=text],.field input[type=email],.field input:not([type]),.field textarea,.field select{width:100%;border:1px solid #aabbb0;border-radius:9px;background:#fff;padding:11px 13px;min-height:46px;margin-top:8px}
.field textarea{min-height:auto}
.field input:focus,.field textarea:focus,.field select:focus{border-color:#145b42;outline:2px solid #a2c8b5}
.toggle{display:flex;align-items:center;gap:12px;margin-top:18px;font-weight:600}
.toggle input{width:20px;height:20px}
.template-grid{display:grid;gap:14px;grid-template-columns:1fr 1fr;margin-top:18px}
.template-card{cursor:pointer;border:2px solid #cdd8d2;border-radius:14px;padding:14px;transition:border-color .15s,box-shadow .15s;display:block}
.template-card:has(:checked){border-color:#145b42;box-shadow:0 0 0 3px #d7ebe0}
.template-card input{position:absolute;opacity:0}
.template-card strong{display:block;margin-top:12px;font-size:15px}
.template-card small{display:block;color:#52665c;margin-top:2px}
.swatch-row{display:flex;flex-wrap:wrap;gap:10px;margin-top:10px}
.swatch{position:relative;cursor:pointer}
.swatch input{position:absolute;opacity:0}
.swatch span{display:grid;place-items:center;width:46px;height:46px;border-radius:50%;border:2px solid #fff;box-shadow:0 0 0 1px #c3d0c8;color:#fff;font-size:13px}
.swatch:has(:checked) span{box-shadow:0 0 0 3px #145b42}
.swatch:has(:checked) span::after{content:'✓'}
.focus-stage{position:relative;margin-top:12px;border-radius:12px;overflow:hidden;background:#e7ebe5;aspect-ratio:16/7;max-height:220px}
.focus-stage img{width:100%;height:100%;object-fit:cover;display:block}
.focus-stage .placeholder{display:grid;place-items:center;height:100%;color:#52665c;font-size:14px}
.focus-dot{position:absolute;width:26px;height:26px;border-radius:50%;border:3px solid #fff;background:rgba(20,91,66,.55);box-shadow:0 1px 6px rgba(0,0,0,.4);transform:translate(-50%,-50%);pointer-events:none}
.range-row{display:flex;align-items:center;gap:12px;margin-top:12px}
.range-row label{font-weight:600;min-width:80px}
.range-row input[type=range]{flex:1}
.section-item{display:flex;align-items:center;gap:10px;border:1px solid #d7dfdc;border-radius:11px;padding:11px 13px;background:#fbfdfb}
.section-item .section-name{flex:1;font-weight:600;text-transform:capitalize}
.section-item button{border:1px solid #aabbb0;background:#fff;border-radius:8px;width:38px;height:38px;font-size:16px}
.section-item button:disabled{opacity:.4;cursor:not-allowed}
.preview-frame{margin-top:16px;border-radius:12px;border:1px solid #d7dfdc;background:#e7ebe5;padding:8px;overflow:auto}
.preview-frame iframe{display:block;width:100%;height:520px;margin:auto;background:#fff;border:0;transition:width .2s ease;max-width:100%}
.status-chip{border-radius:999px;padding:7px 15px;font-size:13px;font-weight:700}
.status-chip.on{background:#d7ebe0;color:#0d4833}
.status-chip.off{background:#fdeccb;color:#8a5a12}
@media(max-width:960px){.builder-grid{grid-template-columns:1fr}.template-grid{grid-template-columns:1fr}}
</style>
@endpush

@section('content')
<div class="studio-shell">
    <nav class="studio-nav">
        <a class="studio-logo" href="{{ route('dashboard') }}">Studio</a>
        <div class="studio-links">
            <a href="{{ route('dashboard') }}">← My sites</a>
            <a href="{{ route('sites.team', ['tenantId' => $site->id]) }}">Team</a>
            @if ($site->site_type === 'ecommerce')
                <a href="{{ route('sites.products', ['tenantId' => $site->id]) }}">Products</a>
            @else
                <a href="{{ route('sites.projects', ['tenantId' => $site->id]) }}">Projects</a>
            @endif
        </div>
    </nav>

    <header class="flex flex-wrap items-start justify-between gap-4 pb-6">
        <div>
            <p class="studio-step">Site design</p>
            <h1 class="mt-2 text-3xl font-bold tracking-tight">{{ $site->store_name }}</h1>
            <p class="studio-muted mt-2 max-w-xl">Choose a template, write your homepage, fine-tune the look, then publish it for visitors.</p>
        </div>
        <span class="status-chip {{ isset($state['published']) ? 'on' : 'off' }}">{{ isset($state['published']) ? 'Published' : 'Not published' }}</span>
    </header>

    @if (session('status')) <p role="status" class="mb-6 rounded-xl bg-[#d7ebe0] p-4 font-medium text-[#0d4833]">{{ session('status') }}</p> @endif
    @if ($errors->any())
        <div role="alert" class="mb-6 rounded-xl bg-[#fbe4e4] p-4 text-[#8a1f1f]">
            <p class="font-semibold">Please fix these fields:</p>
            <ul class="mt-2 list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="builder-grid">
        <form id="design-form" method="POST" enctype="multipart/form-data" action="{{ route('sites.design.update', ['tenantId' => $site->id]) }}">
            @csrf @method('PUT')

            <fieldset class="builder-section">
                <legend class="contents"><h2>Template</h2></legend>
                <p class="builder-hint">Pick a direction. Save your draft, then open the full preview before publishing.</p>
                <div class="template-grid">
                    @foreach ($templates as $key => $template)
                        <label class="template-card">
                            <input type="radio" name="template_key" value="{{ $key }}" data-blocks="{{ implode(',', $template['blocks']) }}" required {{ old('template_key', $state['draft']['template_key'] ?? (is_string(request('template')) && array_key_exists(request('template'), $templates) ? request('template') : array_key_first($templates))) === $key ? 'checked' : '' }}>
                            <span aria-hidden="true" style="display:block;background:{{ $template['theme']['canvas'] }};color:{{ $template['theme']['ink'] }};padding:15px;border-radius:9px;min-height:120px">
                                <span style="display:block;font-size:10px;font-weight:700;border-bottom:1px solid currentColor;padding-bottom:9px">{{ strtoupper($site->store_name) }}</span>
                                <span style="display:block;font:700 21px/1.05 {{ $template['theme']['display'] }},serif;max-width:170px;margin-top:18px">Make your mark.</span>
                                <span style="display:inline-block;background:{{ $template['theme']['accent'] }};color:#fff;font-size:9px;padding:5px 9px;margin-top:10px;border-radius:3px">EXPLORE →</span>
                            </span>
                            <strong>{{ $template['name'] }}</strong>
                            <small>{{ $template['description'] }}</small>
                            <a class="mt-2 inline-block text-sm font-semibold text-[#145b42] underline" href="{{ route('templates.preview', ['key' => $key]) }}" target="_blank" rel="noopener">See full example ↗</a>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset class="builder-section">
                <legend class="contents"><h2>Homepage content</h2></legend>
                <label class="field"><span>Brand name</span><span class="field-hint">Your business name.</span>
                    <input name="brand_name" maxlength="80" required value="{{ old('brand_name', $state['draft']['brand_name'] ?? $site->store_name) }}"></label>
                <label class="field"><span>Homepage headline</span><span class="field-hint">What visitors should know first.</span>
                    <input name="headline" maxlength="140" required value="{{ old('headline', $state['draft']['headline'] ?? '') }}"></label>
                <label class="field"><span>Short introduction</span>
                    <textarea name="intro" maxlength="360" rows="3" required>{{ old('intro', $state['draft']['intro'] ?? '') }}</textarea></label>
                <label class="field"><span>About your business</span>
                    <textarea name="about" maxlength="1200" rows="5" required>{{ old('about', $state['draft']['about'] ?? '') }}</textarea></label>
                <label class="field"><span>Contact email</span><span class="field-hint">Visitors use this address to reach you.</span>
                    <input name="contact_email" type="email" maxlength="254" required value="{{ old('contact_email', $state['draft']['contact_email'] ?? '') }}"></label>
            </fieldset>

            <fieldset class="builder-section">
                <legend class="contents"><h2>Colour &amp; branding</h2></legend>
                <p class="builder-hint">Accent colour for buttons and highlights. All presets are contrast-tested for white text.</p>
                @php($accent = old('accent_token', $state['draft']['accent_token'] ?? 'template'))
                <div class="swatch-row">
                    <label class="swatch"><input type="radio" name="accent_token" value="template" {{ $accent === 'template' ? 'checked' : '' }}><span style="background:#52665c" title="Template default">·</span></label>
                    @foreach (\App\Site\TemplateRegistry::ACCENTS as $token => $hex)
                        <label class="swatch"><input type="radio" name="accent_token" value="{{ $token }}" {{ $accent === $token ? 'checked' : '' }}><span style="background:{{ $hex }}" title="{{ ucfirst($token) }}"></span></label>
                    @endforeach
                </div>
                <label class="field"><span>Logo image</span><span class="field-hint">Optional JPG, PNG, or WebP. Your brand name stays as accessible text.</span>
                    @if($state['draft']['logo_path'] ?? null)<img class="mt-3 h-16 w-auto object-contain" src="{{ asset('storage/'.$state['draft']['logo_path']) }}" alt="Current logo">@endif
                    <input type="file" name="logo" accept="image/jpeg,image/png,image/webp"></label>
                <label class="field"><span>Header layout</span>
                    <select name="header_style">@foreach(['classic'=>'Logo left, menu right','centered'=>'Centered logo and menu'] as $key=>$label)<option value="{{ $key }}" @selected(old('header_style', $state['draft']['header_style'] ?? 'classic') === $key)>{{ $label }}</option>@endforeach</select></label>
                <label class="field"><span>Announcement bar text</span>
                    <input type="text" name="announcement_text" maxlength="140" value="{{ old('announcement_text', $state['draft']['announcement_text'] ?? '') }}" placeholder="A short message above your storefront"></label>
                <label class="toggle"><input type="hidden" name="show_announcement" value="0"><input type="checkbox" name="show_announcement" value="1" @checked(old('show_announcement', $state['draft']['show_announcement'] ?? true))> Show announcement bar</label>
                <label class="toggle"><input type="hidden" name="show_sidebar" value="0"><input type="checkbox" name="show_sidebar" value="1" @checked(old('show_sidebar', $state['draft']['show_sidebar'] ?? true))> Show navigation menu in header</label>
            </fieldset>

            <fieldset class="builder-section">
                <legend class="contents"><h2>Hero image</h2></legend>
                <p class="builder-hint">Optional large image for your homepage introduction. Uploads are resized and optimised automatically.</p>
                @php($hasHero = (bool) ($state['draft']['hero_image_path'] ?? null))
                @php($fx = (int) old('hero_focus_x', $state['draft']['hero_focus_x'] ?? 50))
                @php($fy = (int) old('hero_focus_y', $state['draft']['hero_focus_y'] ?? 50))
                <label class="field"><span>Upload hero image</span>
                    <input type="file" name="hero_image" accept="image/jpeg,image/png,image/webp"></label>
                <p class="field mt-4" style="font-weight:650">Focal point</p>
                <p class="field-hint">Click the image or drag the sliders to choose which part stays in view when the image is cropped.</p>
                <div id="focus-stage" class="focus-stage" role="application" aria-label="Hero image focal point picker">
                    @if($hasHero)<img id="focus-image" src="{{ asset('storage/'.$state['draft']['hero_image_path']) }}" alt="Hero image focal preview">@else<div class="placeholder">Upload and save a hero image to position its focal point.</div>@endif
                    <span id="focus-dot" class="focus-dot" style="left:{{ $fx }}%;top:{{ $fy }}%;{{ $hasHero ? '' : 'display:none' }}"></span>
                </div>
                <div class="range-row"><label for="hero_focus_x">Horizontal</label><input id="hero_focus_x" type="range" name="hero_focus_x" min="0" max="100" value="{{ $fx }}"></div>
                <div class="range-row"><label for="hero_focus_y">Vertical</label><input id="hero_focus_y" type="range" name="hero_focus_y" min="0" max="100" value="{{ $fy }}"></div>
                <div class="range-row"><label for="hero_height">Height</label><input id="hero_height" type="range" name="hero_height" min="280" max="700" step="20" value="{{ old('hero_height', $state['draft']['hero_height'] ?? 440) }}"><output id="hero-height-value">{{ old('hero_height', $state['draft']['hero_height'] ?? 440) }}</output>px</div>
                <label class="field"><span>Image sizing</span>
                    <select name="image_fit"><option value="cover" @selected(old('image_fit', $state['draft']['image_fit'] ?? 'cover') === 'cover')>Fill area (crop edges to focal point)</option><option value="contain" @selected(old('image_fit', $state['draft']['image_fit'] ?? 'cover') === 'contain')>Show whole image</option></select></label>
            </fieldset>

            <fieldset class="builder-section">
                <legend class="contents"><h2>{{ $site->site_type === 'ecommerce' ? 'Product cards' : 'Project cards' }}</h2></legend>
                <label class="field"><span>Card arrangement</span>
                    <select name="card_layout">@foreach(['grid'=>'Grid','horizontal'=>'Horizontal scrolling row','featured'=>'Large featured card first'] as $key=>$label)<option value="{{ $key }}" @selected(old('card_layout', $state['draft']['card_layout'] ?? 'grid') === $key)>{{ $label }}</option>@endforeach</select></label>
                <label class="field"><span>Card action icon</span>
                    <select name="card_icon">@foreach(['arrow'=>'Arrow →','plus'=>'Plus +','none'=>'No icon'] as $key=>$label)<option value="{{ $key }}" @selected(old('card_icon', $state['draft']['card_icon'] ?? 'arrow') === $key)>{{ $label }}</option>@endforeach</select></label>
            </fieldset>

            <fieldset class="builder-section">
                <legend class="contents"><h2>Sections</h2></legend>
                <p class="builder-hint">Move sections to set the order visitors see them, and toggle optional ones.</p>
                <input type="hidden" name="block_order" id="block-order" value="{{ old('block_order', implode(',', $state['draft']['block_order'] ?? ($templates[$state['draft']['template_key'] ?? array_key_first($templates)]['blocks'] ?? []))) }}">
                <ol id="section-list" class="mt-3 space-y-2"></ol>
                <label class="toggle"><input type="hidden" name="show_about" value="0"><input type="checkbox" name="show_about" value="1" {{ old('show_about', $state['draft']['show_about'] ?? true) ? 'checked' : '' }}> Show the About section</label>
                <label class="toggle"><input type="hidden" name="show_contact" value="0"><input type="checkbox" name="show_contact" value="1" @checked(old('show_contact', $state['draft']['show_contact'] ?? true))> Show the Contact section</label>
                <label class="field"><span>Footer text</span>
                    <input type="text" name="footer_text" maxlength="180" value="{{ old('footer_text', $state['draft']['footer_text'] ?? '') }}" placeholder="A short closing line"></label>
            </fieldset>

            <button class="studio-button mt-6" type="submit">Save draft</button>
        </form>

        <aside class="space-y-5">
            <div class="builder-section">
                <h2>Live draft preview</h2>
                <p class="builder-hint">Save changes to refresh this preview. Visitors see the published version until you publish again.</p>
                @if(isset($state['draft']))
                    <div class="mt-4 flex gap-2" role="group" aria-label="Preview size">
                        <button class="studio-button" type="button" data-preview-width="100%">Desktop</button>
                        <button class="studio-button secondary" type="button" data-preview-width="375px">Mobile</button>
                    </div>
                    <div class="preview-frame"><iframe id="site-preview" title="Draft site preview" src="{{ route('sites.preview', ['tenantId' => $site->id]) }}"></iframe></div>
                    <a class="mt-3 inline-block text-sm font-semibold text-[#145b42] underline" href="{{ route('sites.preview', ['tenantId' => $site->id]) }}" target="_blank" rel="noopener">Open full preview ↗</a>
                @else
                    <p class="builder-hint mt-3">Save your first draft to see it here.</p>
                @endif
            </div>

            <div class="builder-section">
                <h2>Review &amp; publish</h2>
                <p class="builder-hint">Draft changes stay private until you publish. Publishing replaces the current homepage with the reviewed draft.</p>
                @if (isset($state['draft']))
                    <form class="mt-4" method="POST" action="{{ route('sites.publish', ['tenantId' => $site->id]) }}">@csrf
                        <button class="studio-button" type="submit">Publish homepage</button>
                    </form>
                @else
                    <p class="builder-hint mt-3">Save a draft to unlock publishing.</p>
                @endif
            </div>

            <div class="builder-section">
                <h2>Site address</h2>
                <p class="mt-2 break-all text-sm text-[#52665c]">{{ $site->platform_host }}</p>
                @if (isset($state['published']))
                    <a class="mt-3 inline-block font-semibold text-[#145b42] underline" href="{{ request()->getScheme() }}://{{ $site->platform_host }}{{ request()->getPort() && ! in_array(request()->getPort(), [80, 443]) ? ':'.request()->getPort() : '' }}/" target="_blank" rel="noopener">Open live site ↗</a>
                @endif
            </div>
        </aside>
    </div>
</div>
@push('js')<script>
// Preview width toggle
document.querySelectorAll('[data-preview-width]').forEach(button => button.addEventListener('click', () => {
    const frame = document.getElementById('site-preview'); if (!frame) return;
    frame.style.width = button.dataset.previewWidth;
    document.querySelectorAll('[data-preview-width]').forEach(item => item.classList.toggle('secondary', item !== button));
}));

// Hero height readout
const heightInput = document.getElementById('hero_height');
if (heightInput) heightInput.addEventListener('input', () => { document.getElementById('hero-height-value').textContent = heightInput.value; });

// Focal point picker
const stage = document.getElementById('focus-stage');
const dot = document.getElementById('focus-dot');
const fx = document.getElementById('hero_focus_x');
const fy = document.getElementById('hero_focus_y');
function renderDot() { if (!dot) return; dot.style.left = fx.value + '%'; dot.style.top = fy.value + '%'; if (document.getElementById('focus-image')) dot.style.display = 'block'; }
if (fx && fy) { fx.addEventListener('input', renderDot); fy.addEventListener('input', renderDot); }
if (stage && fx && fy) stage.addEventListener('click', event => {
    if (!document.getElementById('focus-image')) return;
    const rect = stage.getBoundingClientRect();
    fx.value = Math.round(Math.max(0, Math.min(100, (event.clientX - rect.left) / rect.width * 100)));
    fy.value = Math.round(Math.max(0, Math.min(100, (event.clientY - rect.top) / rect.height * 100)));
    renderDot();
});
renderDot();

// Section ordering
const orderInput = document.getElementById('block-order');
const list = document.getElementById('section-list');
function renderSections() {
    if (!list || !orderInput) return;
    list.replaceChildren();
    orderInput.value.split(',').filter(Boolean).forEach((block, index, all) => {
        const item = document.createElement('li'); item.className = 'section-item';
        const name = document.createElement('span'); name.className = 'section-name';
        name.textContent = block.replaceAll('_', ' '); item.append(name);
        for (const [label, delta] of [['Move up', -1], ['Move down', 1]]) {
            const button = document.createElement('button'); button.type = 'button';
            button.textContent = delta < 0 ? '↑' : '↓';
            button.setAttribute('aria-label', label + ' ' + block);
            button.disabled = index + delta < 0 || index + delta >= all.length;
            button.addEventListener('click', () => { const next = [...all]; [next[index], next[index + delta]] = [next[index + delta], next[index]]; orderInput.value = next.join(','); renderSections(); });
            item.append(button);
        }
        list.append(item);
    });
}
document.querySelectorAll('input[name="template_key"]').forEach(radio => radio.addEventListener('change', () => { orderInput.value = radio.dataset.blocks; renderSections(); }));
const selectedTemplate = document.querySelector('input[name="template_key"]:checked');
if (selectedTemplate && orderInput && orderInput.value.split(',').sort().join(',') !== selectedTemplate.dataset.blocks.split(',').sort().join(',')) orderInput.value = selectedTemplate.dataset.blocks;
renderSections();
</script>@endpush
@endsection
