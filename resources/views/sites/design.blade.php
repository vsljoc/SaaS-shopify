@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'design'])

@section('title', 'Design · '.$site->store_name)
@section('main_class', 'app-main--wide app-main--editor')

@php
    // Design: design/pages/site-design.html (+ --website, --first, --error).
    $draft = $state['draft'] ?? [];
    $hasDraft = $state['draft'] !== null;
    $isLive = $state['published'] !== null;
    $isStore = $site->site_type === 'ecommerce';
    $requested = request('template');
    // A template picked on its preview page (?template=) wins over the saved draft until saved.
    $selected = old('template_key', is_string($requested) && isset($templates[$requested]) ? $requested : ($draft['template_key'] ?? array_key_first($templates)));
    $selected = isset($templates[$selected]) ? $selected : array_key_first($templates);
    $tpl = $templates[$selected];
    $val = fn (string $key, $default = '') => old($key, $draft[$key] ?? $default);
    $on = fn (string $key, bool $default = true) => (bool) old($key, $draft[$key] ?? $default);

    // Section order: what was submitted, else the saved order when it belongs to this template, else the template's.
    $savedOrder = is_array($draft['block_order'] ?? null) ? $draft['block_order'] : null;
    $sameBlocks = function (?array $a, array $b) { if (! $a) { return false; } sort($a); sort($b); return $a === $b; };
    $order = is_string(old('block_order')) && old('block_order') !== '' ? explode(',', old('block_order'))
        : (($draft['template_key'] ?? null) === $selected && $sameBlocks($savedOrder, $tpl['blocks']) ? $savedOrder : $tpl['blocks']);
    $blockLabels = ['announcement' => 'Announcement bar', 'hero' => 'Hero', 'collection' => 'Product collection', 'story' => 'About', 'contact' => 'Contact',
        'proof' => 'Introduction', 'services' => 'Services', 'projects' => 'Case studies', 'portfolio' => 'Portfolio'];
    $wireLabels = ['announcement' => 'Announcement bar', 'hero' => 'Hero: brand name, headline and introduction',
        'collection' => 'Product collection: reads “Catalogue coming soon” until a product is published', 'story' => 'About',
        'contact' => 'Contact: your email address', 'proof' => 'Introduction', 'services' => 'Services: your about text',
        'projects' => 'Case studies: “Projects coming soon” until one is published', 'portfolio' => 'Portfolio: “Projects coming soon” until one is published'];

    // Which editor section holds each field, so errors open and mark the right section.
    $sectionFields = [
        'template' => ['template_key'],
        'words' => ['brand_name', 'headline', 'intro', 'about', 'contact_email', 'announcement_text', 'footer_text'],
        'colour' => ['accent_token', 'logo', 'remove_logo'],
        'hero' => ['hero_image', 'remove_hero_image', 'hero_focus_x', 'hero_focus_y', 'hero_height', 'image_fit'],
        'cards' => ['header_style', 'show_sidebar', 'card_layout', 'card_icon'],
        'sections' => ['block_order', 'show_announcement', 'show_about', 'show_contact'],
    ];
    $sectionErrors = fn (string $section) => count(array_filter($sectionFields[$section], fn ($f) => $errors->has($f)));
    $open = fn (string $section) => $sectionErrors($section) > 0 || ($section === 'template' ? ! $hasDraft : ($section === 'words' || ! $errors->any()));
    $err = fn (string $field) => $errors->first($field);
    $described = fn (string $field, bool $hint = true) => trim(($hint ? $field.'-hint ' : '').($errors->has($field) ? $field.'-error' : ''));

    // Times for the save bar, in words for recency.
    $when = function (?string $iso): ?string {
        if (! $iso) { return null; }
        $t = \Illuminate\Support\Carbon::parse($iso)->timezone(config('app.timezone'));
        return $t->isToday() ? 'today at '.$t->format('H:i') : ($t->isYesterday() ? 'yesterday at '.$t->format('H:i') : $t->format('j M').' at '.$t->format('H:i'));
    };
    $savedAgo = $state['draft_saved_at'] ? \Illuminate\Support\Carbon::parse($state['draft_saved_at'])->diffForHumans() : null;
    $publishedWhen = $when($state['published_at']);

    $logo = $draft['logo_path'] ?? null;
    $hero = $draft['hero_image_path'] ?? null;
    $fx = (int) $val('hero_focus_x', 50);
    $fy = (int) $val('hero_focus_y', 50);
    $heroHeight = (int) $val('hero_height', 440);
    $tplAccent = $tpl['theme']['accent'];
    $accentNow = $val('accent_token', 'template');
    $accentName = $accentNow === 'template' ? 'Template colour' : ucfirst((string) $accentNow);
    $cardWord = $isStore ? 'Product' : 'Project';
    $publishError = $errors->count() === 1 && str_starts_with((string) $errors->first('template_key'), 'Save a valid');

    // [name, label, type, maxlength, required, hint, textarea rows]
    $wordFields = array_values(array_filter([
        ['brand_name', 'Brand name', 'text', 80, true, 'Shown in the header and footer. Up to 80 characters.', 0],
        ['headline', 'Homepage headline', 'text', 140, true, 'The first thing visitors read. Up to 140 characters.', 0],
        ['intro', 'Short introduction', 'textarea', 360, true, 'One or two sentences under the headline. Up to 360 characters.', 3],
        ['about', 'About your business', 'textarea', 1200, true, $isStore ? 'Fills the About section. Line breaks are kept. Up to 1,200 characters.' : 'Fills the About and Services sections. Line breaks are kept. Up to 1,200 characters.', 6],
        ['contact_email', 'Contact email', 'email', 254, true, 'Visitors write to this address from the Contact section.', 0],
        $isStore ? ['announcement_text', 'Announcement bar', 'text', 140, false, 'One line above the header, for delivery or offers. Up to 140 characters.', 0] : null,
        ['footer_text', 'Footer line', 'text', 180, false, 'Printed after your brand name in the footer. Up to 180 characters.', 0],
    ]));
    // [name, label, hint] for the show/hide switches
    $switches = array_values(array_filter([
        $isStore ? ['show_announcement', 'Announcement bar', $val('announcement_text') ? 'Shows your announcement line.' : 'With no line written, it reads your brand name and “Explore our store”.'] : null,
        ['show_about', 'About', $isStore ? 'Your About text.' : 'Hiding it keeps your About text under Services.'],
        ['show_contact', 'Contact', 'Your contact email with a write-to-us button.'],
    ]));
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Design</h1>
            <p>
                @if ($hasDraft)
                    Your homepage at {{ $site->platform_host }}. Changes stay in a private draft until you publish them.
                @else
                    Write your homepage and save a draft. You can look at it privately before anyone else can see it.
                @endif
            </p>
        </div>
    </div>

    @if ($errors->any())
        <div class="errors-summary page-flash" role="alert" tabindex="-1" id="error-summary">
            <p class="errors-summary__lead"><x-icon name="alert" /><strong>
                @if ($publishError) Nothing was published. @else Your draft was not saved. {{ $errors->count() }} {{ \Illuminate\Support\Str::plural('field', $errors->count()) }} {{ $errors->count() === 1 ? 'needs' : 'need' }} fixing. @endif
            </strong></p>
            <ul>
                @foreach ($errors->keys() as $field)
                    <li><a href="#{{ $field === 'template_key' ? 'sec-template' : $field }}">{{ $errors->first($field) }}</a></li>
                @endforeach
            </ul>
            @unless ($publishError)<p class="errors-summary__note">Pictures you chose were not uploaded. Choose them again before saving.</p>@endunless
        </div>
    @elseif (! $isLive)
        <div class="alert page-flash" role="note"><x-icon name="info" /><span>{{ $site->store_name }} has never been published. Until you publish, visitors to {{ $site->platform_host }} get a “page not found” message.</span></div>
    @endif

    <form id="publish-form" method="POST" action="{{ route('sites.publish', $site->id) }}"
          data-confirm="{{ $isLive ? 'Visitors to '.$site->platform_host.' see your last saved draft straight away. Edits you have not saved are left out.' : $site->store_name.' goes live at '.$site->platform_host.' with your last saved draft. Anyone with the address can see it.' }}"
          data-confirm-title="{{ $isStore ? 'Publish your homepage?' : 'Publish your website?' }}" data-confirm-ok-label="Publish">@csrf</form>

    <form id="design-form" method="POST" action="{{ route('sites.design.update', $site->id) }}" enctype="multipart/form-data" data-dirty-guard novalidate>
        @csrf
        @method('PUT')
        <div class="editor">
            <div class="editor__controls">
                {{-- Template --}}
                <details class="editor__section{{ $sectionErrors('template') ? ' editor__section--bad' : '' }}" id="sec-template" @if($open('template')) open @endif>
                    <summary><span>Template</span><span class="sum-note">{{ $tpl['name'] }}</span></summary>
                    <div>
                        <p class="hint" id="tpl-hint">Switching template resets the section order to that template's own order. Your words, colour and pictures stay.</p>
                        @if ($err('template_key'))<p class="error" id="template_key-error">{{ $err('template_key') }}</p>@endif
                        <div class="tpl-pick tpl-pick--compact" role="radiogroup" aria-label="Template" aria-describedby="tpl-hint">
                            @foreach ($templates as $key => $template)
                                <div class="tpl-opt">
                                    <label class="tpl-card">
                                        <input type="radio" name="template_key" value="{{ $key }}" data-blocks="{{ implode(',', $template['blocks']) }}" @checked($key === $selected) required>
                                        <span class="tpl-card__shot" style="background-image:url('{{ asset($template['thumbnail'] ?? '') }}')" aria-hidden="true"></span>
                                        <span class="tpl-card__body"><strong>{{ $template['name'] }}<span class="tpl-card__tick">In use</span></strong><span>{{ $template['description'] }}</span></span>
                                    </label>
                                    <a class="link tpl-opt__link" href="{{ route('templates.preview', ['key' => $key, 'from' => 'editor', 'site' => $site->id]) }}">See an example<span class="sr-only"> of {{ $template['name'] }}</span></a>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </details>

                {{-- Words --}}
                @php($wordErrors = $sectionErrors('words'))
                <details class="editor__section{{ $wordErrors ? ' editor__section--bad' : '' }}" id="sec-words" @if($open('words')) open @endif>
                    <summary><span>Words</span>@if($wordErrors)<span class="sum-note sum-note--bad">{{ $wordErrors }} to fix</span>@endif</summary>
                    <div>
                        @foreach ($wordFields as [$name, $label, $type, $max, $required, $hint, $rows])
                            <div class="field">
                                <label class="label" for="{{ $name }}">{{ $label }}@unless($required) <span class="opt">(optional)</span>@endunless</label>
                                @if ($err($name))<p class="error" id="{{ $name }}-error">{{ $err($name) }}</p>@endif
                                @if ($type === 'textarea')
                                    <textarea class="textarea" id="{{ $name }}" name="{{ $name }}" maxlength="{{ $max }}" rows="{{ $rows }}" @if($required) required @endif aria-describedby="{{ $described($name) }}" @if($err($name)) aria-invalid="true" @endif>{{ $val($name, $name === 'brand_name' ? $site->store_name : '') }}</textarea>
                                @else
                                    <input class="input" type="{{ $type }}" id="{{ $name }}" name="{{ $name }}" maxlength="{{ $max }}" value="{{ $val($name, $name === 'brand_name' ? $site->store_name : '') }}" @if($required) required @endif @if($type === 'email') autocomplete="email" @endif aria-describedby="{{ $described($name) }}" @if($err($name)) aria-invalid="true" @endif>
                                @endif
                                <p class="hint" id="{{ $name }}-hint">{{ $hint }}</p>
                            </div>
                        @endforeach
                    </div>
                </details>

                {{-- Colour and logo --}}
                <details class="editor__section{{ $sectionErrors('colour') ? ' editor__section--bad' : '' }}" id="sec-colour" @if($open('colour')) open @endif>
                    <summary><span>Colour and logo</span><span class="sum-note">{{ $accentName }}</span></summary>
                    <div>
                        <fieldset class="field fieldset" aria-describedby="accent-hint">
                            <legend class="label">Accent colour</legend>
                            @if ($err('accent_token'))<p class="error" id="accent_token-error">{{ $err('accent_token') }}</p>@endif
                            <div class="accent-pick">
                                <label class="swatch"><input type="radio" name="accent_token" value="template" @checked($accentNow === 'template')><span style="--c:{{ $tplAccent }}"></span><small>Template</small></label>
                                @foreach ($accents as $token => $hex)
                                    <label class="swatch"><input type="radio" name="accent_token" value="{{ $token }}" @checked($accentNow === $token)><span style="--c:{{ $hex }}"></span><small>{{ ucfirst($token) }}</small></label>
                                @endforeach
                            </div>
                            <p class="hint" id="accent-hint">Used on buttons, links and highlights. Every colour here is dark enough for white text on it.</p>
                        </fieldset>
                        <div class="field">
                            <label class="label" for="logo">Logo <span class="opt">(optional)</span></label>
                            @if ($err('logo'))<p class="error" id="logo-error">{{ $err('logo') }}</p>@endif
                            <div class="upload">
                                @if ($logo)
                                    <img class="upload__thumb upload__thumb--contain" src="{{ asset('storage/'.$logo) }}" alt="Current logo">
                                @else
                                    <span class="upload__thumb upload__thumb--empty" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="M20.5 16l-5-5-9 8.5"/></svg></span>
                                @endif
                                <div class="upload__body">
                                    <p class="upload__now">{{ $logo ? 'Current logo' : 'No logo yet. Your brand name shows as text.' }}</p>
                                    <input type="file" id="logo" name="logo" accept="image/jpeg,image/png,image/webp" aria-describedby="{{ $described('logo') }}" @if($err('logo')) aria-invalid="true" @endif>
                                </div>
                            </div>
                            <p class="hint" id="logo-hint">JPG, PNG or WebP, up to 2 MB. Transparent PNGs stay transparent. Your brand name is still read out to screen readers.</p>
                            @if ($logo)
                                <label class="check"><input type="hidden" name="remove_logo" value="0"><input type="checkbox" name="remove_logo" value="1" @checked(old('remove_logo'))>Remove the logo and show the brand name as text</label>
                            @endif
                        </div>
                    </div>
                </details>

                {{-- Hero picture --}}
                <details class="editor__section{{ $sectionErrors('hero') ? ' editor__section--bad' : '' }}" id="sec-hero" @if($open('hero')) open @endif>
                    <summary><span>Hero picture</span><span class="sum-note">{{ $hero ? $heroHeight.' px' : 'None' }}</span></summary>
                    <div>
                        <div class="field">
                            <label class="label" for="hero_image">Picture <span class="opt">(optional)</span></label>
                            @if ($err('hero_image'))<p class="error" id="hero_image-error">{{ $err('hero_image') }}</p>@endif
                            <div class="upload">
                                @if ($hero)
                                    <img class="upload__thumb" src="{{ asset('storage/'.$hero) }}" alt="Current hero picture">
                                @else
                                    <span class="upload__thumb upload__thumb--empty" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="M20.5 16l-5-5-9 8.5"/></svg></span>
                                @endif
                                <div class="upload__body">
                                    <p class="upload__now">{{ $hero ? 'Current picture' : 'No picture yet. The hero shows your headline on its own.' }}</p>
                                    <input type="file" id="hero_image" name="hero_image" accept="image/jpeg,image/png,image/webp" aria-describedby="{{ $described('hero_image') }}" @if($err('hero_image')) aria-invalid="true" @endif>
                                </div>
                            </div>
                            <p class="hint" id="hero_image-hint">JPG, PNG or WebP, up to 5 MB. Large pictures are resized to 2,000 × 1,400 px.</p>
                            @if ($hero)
                                <label class="check"><input type="hidden" name="remove_hero_image" value="0"><input type="checkbox" name="remove_hero_image" value="1" @checked(old('remove_hero_image'))>Remove the picture</label>
                            @endif
                        </div>
                        <div class="field">
                            <p class="label" id="focal-label">Focal point</p>
                            @if ($hero)
                                <div class="focal" data-focal data-focal-x="hero_focus_x" data-focal-y="hero_focus_y" aria-hidden="true"><img src="{{ asset('storage/'.$hero) }}" alt=""><span class="focal__dot" style="left:{{ $fx }}%;top:{{ $fy }}%"></span></div>
                                <p class="hint" id="focal-hint">Click the part of the picture that must stay in view when it is cropped, or use the two sliders.</p>
                            @else
                                <div class="focal focal--empty" aria-hidden="true"><span>Save a picture first, then choose the part that stays in view.</span></div>
                            @endif
                            <div class="range-pair" role="group" aria-labelledby="focal-label" @if($hero) aria-describedby="focal-hint" @endif>
                                <div class="range-row"><label for="hero_focus_x">Across</label><input type="range" id="hero_focus_x" name="hero_focus_x" min="0" max="100" value="{{ $fx }}" data-readout="fx-out" @disabled(! $hero)><output class="num" for="hero_focus_x"><span id="fx-out">{{ $fx }}</span>%</output></div>
                                <div class="range-row"><label for="hero_focus_y">Down</label><input type="range" id="hero_focus_y" name="hero_focus_y" min="0" max="100" value="{{ $fy }}" data-readout="fy-out" @disabled(! $hero)><output class="num" for="hero_focus_y"><span id="fy-out">{{ $fy }}</span>%</output></div>
                            </div>
                            @if (! $hero)
                                {{-- Disabled sliders are not submitted; keep the saved focal point. --}}
                                <input type="hidden" name="hero_focus_x" value="{{ $fx }}"><input type="hidden" name="hero_focus_y" value="{{ $fy }}">
                            @endif
                        </div>
                        <div class="field">
                            <div class="range-head"><label class="label" for="hero_height">Height</label><output class="num" for="hero_height"><span id="hh-out">{{ $heroHeight }}</span> px</output></div>
                            @if ($err('hero_height'))<p class="error" id="hero_height-error">{{ $err('hero_height') }}</p>@endif
                            <input type="range" id="hero_height" name="hero_height" min="280" max="700" step="20" value="{{ $heroHeight }}" data-readout="hh-out" aria-describedby="{{ $described('hero_height') }}">
                            <p class="hint range-ends" id="hero_height-hint"><span>280 px</span><span>700 px</span></p>
                        </div>
                        @php($fit = $val('image_fit', 'cover'))
                        <fieldset class="field fieldset" aria-describedby="image_fit-hint">
                            <legend class="label">Fit</legend>
                            <div class="seg">
                                <label><input type="radio" name="image_fit" value="cover" @checked($fit === 'cover')><span>Fill the area</span></label>
                                <label><input type="radio" name="image_fit" value="contain" @checked($fit === 'contain')><span>Show the whole picture</span></label>
                            </div>
                            <p class="hint" id="image_fit-hint">Fill crops the edges around the focal point. Also applies to {{ strtolower($cardWord) }} pictures on the homepage.</p>
                        </fieldset>
                    </div>
                </details>

                {{-- Header and cards --}}
                <details class="editor__section{{ $sectionErrors('cards') ? ' editor__section--bad' : '' }}" id="sec-cards" @if($open('cards')) open @endif>
                    <summary><span>Header and {{ strtolower($cardWord) }} cards</span></summary>
                    <div>
                        @php($headerStyle = $val('header_style', 'classic'))
                        <fieldset class="field fieldset">
                            <legend class="label">Header</legend>
                            <div class="pick pick--2">
                                <label class="pick__opt"><input type="radio" name="header_style" value="classic" @checked($headerStyle === 'classic')><svg class="pick__art" viewBox="0 0 64 40" aria-hidden="true"><rect x="1" y="1" width="62" height="38" rx="3"/><rect class="f" x="7" y="8" width="16" height="4" rx="1"/><path d="M38 10h5M46 10h5M54 10h4"/><path d="M1 18h62"/><rect class="s" x="7" y="24" width="30" height="4" rx="1"/></svg><span class="pick__name">Logo left, menu right</span></label>
                                <label class="pick__opt"><input type="radio" name="header_style" value="centered" @checked($headerStyle === 'centered')><svg class="pick__art" viewBox="0 0 64 40" aria-hidden="true"><rect x="1" y="1" width="62" height="38" rx="3"/><rect class="f" x="24" y="6" width="16" height="4" rx="1"/><path d="M20 15h5M29.5 15h5M39 15h5"/><path d="M1 21h62"/><rect class="s" x="17" y="27" width="30" height="4" rx="1"/></svg><span class="pick__name">Logo and menu centred</span></label>
                            </div>
                        </fieldset>
                        <div class="switch-row">
                            <div><label class="label" for="show_sidebar">Menu links in the header</label><p class="hint" id="show_sidebar-hint">{{ $isStore ? 'Links to About and Contact.' : 'Links to your sections.' }} Hidden, the header shows only your name.</p></div>
                            <span class="switch"><input type="hidden" name="show_sidebar" value="0"><input type="checkbox" id="show_sidebar" name="show_sidebar" value="1" @checked($on('show_sidebar')) aria-describedby="show_sidebar-hint"><span></span></span>
                        </div>
                        @php($layout = $val('card_layout', 'grid'))
                        <fieldset class="field fieldset">
                            <legend class="label">{{ $cardWord }} cards</legend>
                            <div class="pick pick--3">
                                <label class="pick__opt"><input type="radio" name="card_layout" value="grid" @checked($layout === 'grid')><svg class="pick__art" viewBox="0 0 64 40" aria-hidden="true"><rect class="s" x="4" y="5" width="16" height="13" rx="1.5"/><rect class="s" x="24" y="5" width="16" height="13" rx="1.5"/><rect class="s" x="44" y="5" width="16" height="13" rx="1.5"/><rect class="s" x="4" y="22" width="16" height="13" rx="1.5"/><rect class="s" x="24" y="22" width="16" height="13" rx="1.5"/><rect class="s" x="44" y="22" width="16" height="13" rx="1.5"/></svg><span class="pick__name">Grid</span></label>
                                <label class="pick__opt"><input type="radio" name="card_layout" value="horizontal" @checked($layout === 'horizontal')><svg class="pick__art" viewBox="0 0 64 40" aria-hidden="true"><rect class="s" x="4" y="10" width="17" height="20" rx="1.5"/><rect class="s" x="25" y="10" width="17" height="20" rx="1.5"/><rect class="s" x="46" y="10" width="17" height="20" rx="1.5"/><path d="M4 35h40" stroke-dasharray="2 3"/></svg><span class="pick__name">Scrolling row</span></label>
                                <label class="pick__opt"><input type="radio" name="card_layout" value="featured" @checked($layout === 'featured')><svg class="pick__art" viewBox="0 0 64 40" aria-hidden="true"><rect class="s" x="4" y="5" width="30" height="30" rx="1.5"/><rect class="s" x="38" y="5" width="22" height="13" rx="1.5"/><rect class="s" x="38" y="22" width="22" height="13" rx="1.5"/></svg><span class="pick__name">First one large</span></label>
                            </div>
                        </fieldset>
                        @php($cardIcon = $val('card_icon', 'arrow'))
                        <fieldset class="field fieldset">
                            <legend class="label">Card icon</legend>
                            <div class="seg">
                                <label><input type="radio" name="card_icon" value="arrow" @checked($cardIcon === 'arrow')><span>Arrow <span aria-hidden="true">→</span></span></label>
                                <label><input type="radio" name="card_icon" value="plus" @checked($cardIcon === 'plus')><span>Plus <span aria-hidden="true">+</span></span></label>
                                <label><input type="radio" name="card_icon" value="none" @checked($cardIcon === 'none')><span>None</span></label>
                            </div>
                        </fieldset>
                    </div>
                </details>

                {{-- Sections --}}
                <details class="editor__section{{ $sectionErrors('sections') ? ' editor__section--bad' : '' }}" id="sec-sections" @if($open('sections')) open @endif>
                    <summary><span>Sections</span><span class="sum-note">{{ count($order) }} in order</span></summary>
                    <div>
                        <div class="field">
                            <p class="label" id="order-label">Order on the homepage</p>
                            @if ($err('block_order'))<p class="error" id="block_order-error">{{ $err('block_order') }}</p>@endif
                            <input type="hidden" id="block_order" name="block_order" value="{{ implode(',', $order) }}">
                            <ol class="order-list" data-order-list="block_order" data-labels='@json($blockLabels)' aria-labelledby="order-label">
                                @foreach ($order as $i => $block)
                                    <li><span>{{ $blockLabels[$block] ?? $block }}</span><button type="button" aria-label="Move up: {{ $blockLabels[$block] ?? $block }}" @disabled($i === 0)>↑</button><button type="button" aria-label="Move down: {{ $blockLabels[$block] ?? $block }}" @disabled($i === count($order) - 1)>↓</button></li>
                                @endforeach
                            </ol>
                        </div>
                        <div class="switches">
                            @foreach ($switches as [$name, $label, $hint])
                                <div class="switch-row">
                                    <div><label class="label" for="{{ $name }}">{{ $label }}</label><p class="hint" id="{{ $name }}-hint">{{ $hint }}</p></div>
                                    <span class="switch"><input type="hidden" name="{{ $name }}" value="0"><input type="checkbox" id="{{ $name }}" name="{{ $name }}" value="1" @checked($on($name)) aria-describedby="{{ $name }}-hint"><span></span></span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </details>
            </div>

            <section class="editor__canvas" aria-labelledby="canvas-title">
                <div class="editor__canvas-bar">
                    <h2 class="canvas-title" id="canvas-title">Draft preview</h2>
                    @if ($hasDraft)
                        <div class="segmented" role="group" aria-label="Preview width">
                            <button type="button" data-viewport="desktop" data-target="#canvas" aria-pressed="true">Desktop</button>
                            <button type="button" data-viewport="mobile" data-target="#canvas" aria-pressed="false">Phone</button>
                        </div>
                    @endif
                </div>
                @if ($hasDraft)
                    <div class="canvas-frame" id="canvas"><iframe src="{{ route('sites.preview', $site->id) }}" title="Draft preview of the {{ $site->store_name }} homepage" loading="lazy"></iframe></div>
                    <p class="canvas-note">Shows your last saved draft, the same page that Preview opens. Save to refresh it.</p>
                @else
                    <div class="canvas-frame canvas-frame--empty" id="canvas">
                        <div class="wire">
                            <p class="wire__lead"><strong>No draft saved yet.</strong> Fill in the words and press Save draft to see your homepage here, privately. Until then, these are its sections in order.</p>
                            <ol class="wire__blocks" role="list">
                                @foreach ($order as $block)
                                    <li class="wire__b wire__b--{{ $block }}">{{ $wireLabels[$block] ?? ($blockLabels[$block] ?? $block) }}</li>
                                @endforeach
                            </ol>
                        </div>
                    </div>
                @endif
            </section>
        </div>

        <div class="savebar">
            <p class="state" id="save-state" aria-live="polite">
                @if ($errors->any() && ! $publishError)
                    <strong class="state--bad" data-save-state>Not saved</strong> · {{ $errors->count() }} {{ \Illuminate\Support\Str::plural('field', $errors->count()) }} {{ $errors->count() === 1 ? 'needs' : 'need' }} fixing
                @elseif (! $hasDraft)
                    <strong data-save-state>Nothing saved yet</strong> · Save a draft before you can publish
                @else
                    <strong data-save-state>{{ $savedAgo ? 'Draft saved '.$savedAgo : 'Draft saved' }}</strong>
                @endif
                @if ($hasDraft)
                    @if (! $isLive)
                        · Never published
                    @elseif ($state['unpublished_changes'])
                        · Changes not published yet{{ $publishedWhen ? ' · Live version from '.$publishedWhen : '' }}
                    @else
                        · {{ $publishedWhen ? 'Published '.$publishedWhen : 'Published' }}, same as the draft
                    @endif
                @endif
            </p>
            <div class="savebar__actions">
                @if ($hasDraft)
                    <a class="btn btn--ghost" href="{{ route('sites.preview', $site->id) }}" target="_blank" rel="noopener">Preview<span class="sr-only"> (opens in a new tab)</span></a>
                @endif
                <button class="btn btn--secondary" type="submit">Save draft</button>
                @if ($hasDraft)
                    <button class="btn" type="submit" form="publish-form">{{ $isLive ? 'Publish' : ($isStore ? 'Publish store' : 'Publish website') }}</button>
                @else
                    <button class="btn" type="button" disabled aria-describedby="save-state">Publish</button>
                @endif
            </div>
        </div>
    </form>
@endsection
