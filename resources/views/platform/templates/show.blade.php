{{--
    Platform console: one site template. Designs: design/pages/platform-template.html (released custom
    template), --blocked (draft site not published), --builtin (no draft site). Contract: design/notes/TEMPLATES.md §4.
    Needs:
      $template  the list card (id, key, name, description, kind, style, style_name, status, status_label, version,
                 version_label, released_at, thumbnail_url, sites_count, workspace_status, url, preview_url, builtin)
                 + palette {canvas, ink, accent, surface} (in effect), palette_custom, based_on_name, sort_order.
                 Optional thumbnail_custom (bool): whether a picture was uploaded; guessed from the URL when absent.
      $workspace null | {id, status, host, url, editor_url, has_published, published_at}
      $release   {next_version, can_release, blocked_reason}
      $versions  list<{version, note, released_by, released_at, current, restore_url}>
      $styles    list<{key, name, description, thumbnail_url, colors: {canvas, ink, accent, surface}}>
--}}
@extends('layouts.admin', ['console' => true, 'nav' => 'templates'])
@section('title', $template['name'])

@php
    $isStore = ($template['kind'] ?? null) === 'ecommerce';
    $kindName = $isStore ? 'Online store' : 'Website';
    $kindPlural = $isStore ? 'online stores' : 'websites';
    $version = (int) ($template['version'] ?? 0);
    $nextVersion = (int) ($release['next_version'] ?? $version + 1);
    $canRelease = (bool) ($release['can_release'] ?? false);
    $sites = (int) ($template['sites_count'] ?? 0);
    $sitesMade = $sites === 1 ? 'the site made from it' : 'the '.number_format($sites).' sites made from it';
    $status = $template['status'] ?? 'draft';
    $badge = match ($status) { 'published' => 'badge badge--ok', 'hidden' => 'badge badge--warn', default => 'badge' };
    $versions = collect($versions ?? []);
    $styles = collect($styles ?? []);

    $workspaceStatus = $workspace['status'] ?? null;
    $workspaceActive = $workspace !== null && $workspaceStatus === 'active';
    $domain = (string) config('tenancy.platform_domain');
    $when = fn ($date): ?string => $date ? $date->format('j M Y, g:i a') : null;

    // Palette: the colours in effect, or what was just submitted.
    $roles = ['canvas' => 'Background', 'ink' => 'Text', 'accent' => 'Accent', 'surface' => 'Cards'];
    $hex = fn ($value, string $fallback = '#ffffff'): string => is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtolower($value) : $fallback;
    $customPalette = (bool) old('custom_palette', ($template['palette_custom'] ?? false) ? '1' : '0');
    $palette = [];
    foreach ($roles as $role => $label) {
        $palette[$role] = $hex(old('palette.'.$role, $template['palette'][$role] ?? null));
    }
    $luminance = function (string $color): float {
        $n = hexdec(substr($color, 1));
        $channels = array_map(function (int $v): float {
            $v /= 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, [($n >> 16) & 255, ($n >> 8) & 255, $n & 255]);

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    };
    $ratio = function (string $a, string $b) use ($luminance): float {
        [$x, $y] = [$luminance($a), $luminance($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    };
    $checks = [
        ['Text on background', $ratio($palette['ink'], $palette['canvas'])],
        ['Text on cards', $ratio($palette['ink'], $palette['surface'])],
        ['White text on accent', $ratio('#ffffff', $palette['accent'])],
    ];

    // An uploaded picture is served from storage; the style's own picture from images/templates.
    $hasUpload = (bool) ($template['thumbnail_custom'] ?? ! str_contains((string) $template['thumbnail_url'], '/images/templates/'));
    $styleName = $template['style_name'] ?? 'style';

    // Error summary: every form on this page posts back here.
    $fieldFor = function (string $field): array {
        if (preg_match('/^palette\.(canvas|ink|accent|surface)$/', $field, $m)) {
            return ['palette-'.$m[1], ['canvas' => 'Background colour', 'ink' => 'Text colour', 'accent' => 'Accent colour', 'surface' => 'Card colour'][$m[1]]];
        }

        return match ($field) {
            'note' => ['note', 'Release note'],
            'release' => ['release-h', 'Release'],
            'visible' => ['gallery-h', 'Gallery'],
            'workspace' => ['release-h', 'Draft site'],
            'name' => ['name', 'Name'],
            'description' => ['description', 'Description'],
            'sort_order' => ['sort_order', 'Order in the gallery'],
            'style' => ['style', 'Style'],
            'custom_palette', 'palette' => ['custom_palette', 'Custom palette'],
            'thumbnail' => ['thumbnail', 'Picture'],
            'remove_thumbnail' => ['remove_thumbnail', 'Remove the picture'],
            default => [null, null],
        };
    };
    $detailFields = ['name', 'description', 'sort_order', 'style', 'custom_palette', 'palette', 'thumbnail', 'remove_thumbnail'];
    $detailErrors = collect($errors->keys())->contains(fn ($key) => in_array(explode('.', $key)[0], $detailFields, true));
    $describedBy = fn (string $field, string $hint): string => trim(($errors->has($field) ? str_replace('.', '-', $field).'-err ' : '').$hint);
@endphp

@section('content')
    <div class="page-head">
        <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('platform.templates.index') }}">Templates</a><span aria-hidden="true">/</span><span aria-current="page">{{ $template['name'] }}</span></nav>
        <div>
            <div class="tc-title">
                <h1>{{ $template['name'] }}</h1>
                <span class="{{ $badge }}">{{ $template['status_label'] }}</span>
                @if ($template['builtin'] || $version >= 1)<span class="tc-ver">{{ $template['version_label'] }}</span>@endif
            </div>
            @if (filled($template['description'] ?? null))
                <p class="tc-lead">{{ $template['description'] }}</p>
            @endif
            <ul class="tc-facts" role="list">
                <li>{{ $kindName }}</li>
                <li>{{ $categories->firstWhere('id', $template['template_category_id'])?->name ?? 'Uncategorized' }}</li>
                <li>{{ $styleName }} style</li>
                <li>Key {{ $template['key'] }}</li>
                @if (filled($template['based_on_name'] ?? null))<li>Started from {{ $template['based_on_name'] }}</li>@endif
                @if ($sites > 0)
                    <li><b class="num">{{ number_format($sites) }}</b> {{ $sites === 1 ? 'site' : 'sites' }} started from it</li>
                @else
                    <li>No sites yet</li>
                @endif
            </ul>
        </div>
        @if ($workspaceActive || ($template['preview_url'] ?? null))
            <div class="page-head__actions tc-actions">
                @if ($workspaceActive)
                    <a class="btn btn--secondary" href="{{ $workspace['editor_url'] }}"><x-icon name="design" />Open in editor</a>
                    <a class="btn btn--secondary" href="{{ $workspace['url'] }}" target="_blank" rel="noopener"><x-icon name="external" />View draft site<span class="sr-only"> (opens in a new tab)</span></a>
                @endif
                @if ($template['preview_url'] ?? null)
                    <a class="btn btn--secondary" href="{{ $template['preview_url'] }}" target="_blank" rel="noopener"><x-icon name="eye" />Preview<span class="sr-only"> (opens in a new tab)</span></a>
                @endif
            </div>
        @endif
    </div>

    @if ($errors->any())
        <div class="errors-summary" role="alert" tabindex="-1" id="errors" style="margin-bottom:24px">
            <p>Fix {{ count($errors->keys()) === 1 ? 'this field' : count($errors->keys()).' fields' }} below.</p>
            <ul>
                @foreach ($errors->keys() as $field)
                    @php
                        [$target, $label] = $fieldFor($field);
                    @endphp
                    <li>@if ($target)<a href="#{{ $target }}">{{ $label }}</a>: @endif{{ $errors->first($field) }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <x-pages :of="['release' => 'Release', 'gallery' => 'Gallery', 'versions' => 'Versions', 'details' => 'Name, look and picture']" />
    <div class="settings tc-settings">
        {{-- Release: from the workspace's published state, or create the workspace first --}}
        <section data-page="release" class="settings__row" aria-labelledby="release-h">
            <div class="settings__label">
                <h2 id="release-h" tabindex="-1">Release</h2>
                <p>A release copies the draft site's published pages, header, footer, menus, theme and pictures into a new version. New sites start from the latest version; sites already made keep their pages.</p>
            </div>
            <div class="settings__panel tc-release">
                @if ($workspace === null)
                    <form class="tc-cta" method="POST" action="{{ route('platform.templates.workspace', ['template' => $template['key']]) }}">
                        @csrf
                        <p>
                            @if ($template['builtin'])
                                <strong>{{ $template['name'] }} ships with {{ config('platform.name') }} and has no draft site yet.</strong>
                            @else
                                <strong>This template has no draft site yet.</strong>
                            @endif
                            To change it, create a draft site: a site at tpl-{{ $template['key'] }}.{{ $domain }} that starts as a copy of its current pages, header, footer, menus and pictures. Edit and publish it in the editor, then release version {{ $nextVersion }} here.
                        </p>
                        @error('workspace')<p class="error">{{ $message }}</p>@enderror
                        <button class="btn" type="submit">Create draft site</button>
                    </form>
                @else
                    <p class="tc-source">
                        @if ($workspaceStatus === 'provisioning')
                            <span class="badge badge--info">Setting up</span><span>The draft site {{ $workspace['host'] }} is being set up. This takes about a minute; reload to check.</span>
                        @elseif ($workspaceStatus === 'provisioning_failed')
                            <span class="badge badge--bad">Setup failed</span><span>The draft site {{ $workspace['host'] }} could not be set up.</span><a href="{{ route('sites.provisioning', $workspace['id']) }}">See what happened</a>
                        @elseif ($workspace['has_published'] ?? false)
                            <span class="badge badge--ok">Published</span>
                            <span>@if ($when($workspace['published_at'] ?? null))Draft site last published {{ $when($workspace['published_at']) }}@else Draft site published @endif</span>
                            <a href="{{ $workspace['url'] }}" target="_blank" rel="noopener">{{ $workspace['host'] }}<span class="sr-only"> (opens in a new tab)</span></a>
                        @else
                            <span class="badge badge--warn">Not published</span><span>Nothing published in the draft site yet</span>
                            <a href="{{ $workspace['url'] }}" target="_blank" rel="noopener">{{ $workspace['host'] }}<span class="sr-only"> (opens in a new tab)</span></a>
                        @endif
                    </p>
                    @if ($workspaceStatus === 'provisioning_failed')
                        <form class="tc-cta" method="POST" action="{{ route('platform.templates.workspace', ['template' => $template['key']]) }}">
                            @csrf
                            <p>{{ $release['blocked_reason'] ?? 'The draft site could not be set up.' }} Nothing can be released until the template has a draft site; creating it again sets up a new site from the template's current version.</p>
                            @error('workspace')<p class="error">{{ $message }}</p>@enderror
                            <button class="btn" type="submit">Create the draft site again</button>
                        </form>
                    @else
                    <form method="POST" action="{{ route('platform.templates.release', ['template' => $template['key']]) }}" novalidate data-confirm="New {{ $kindPlural }} start from what is published in the draft site now{{ $status === 'published' ? '' : ', once you show the template in the gallery' }}. Sites already made keep their pages.{{ $version >= 1 ? ' You can go back to version '.$version.' later.' : '' }}" data-confirm-title="Release version {{ $nextVersion }}?" data-confirm-ok-label="Release">
                        @csrf
                        @error('release')<p class="error" id="release-err" style="margin-bottom:12px">{{ $message }}</p>@enderror
                        @unless ($canRelease)
                            <div @class(['alert', 'alert--bad' => $workspaceStatus === 'provisioning_failed', 'alert--warn' => ! in_array($workspaceStatus, ['provisioning', 'provisioning_failed'], true)]) id="release-blocked">
                                <x-icon :name="$workspaceStatus === 'provisioning' ? 'info' : 'alert'" /><span>{{ $release['blocked_reason'] ?? 'This template cannot be released right now.' }}</span>
                            </div>
                        @endunless
                        <fieldset @disabled(! $canRelease)>
                            <div class="field">
                                <label class="label" for="note">Release note <span class="opt">(optional)</span></label>
                                <input class="input" id="note" name="note" maxlength="200" autocomplete="off" value="{{ old('note') }}" placeholder="What changed, for example a new banner on the home page" aria-describedby="{{ $describedBy('note', 'note-hint') }}" @error('note') aria-invalid="true" @enderror>
                                @error('note')<p class="error" id="note-err">{{ $message }}</p>@enderror
                                <p class="hint" id="note-hint">Up to 200 characters. Shown in the versions below.</p>
                            </div>
                            <div class="form-actions">
                                <button class="btn" type="submit" @disabled(! $canRelease) @unless ($canRelease) aria-describedby="release-blocked" @endunless>Release version {{ $nextVersion }}</button>
                                @if ($canRelease)<p class="hint">Changes saved in the editor but not published are left out.</p>@endif
                            </div>
                        </fieldset>
                    </form>
                    @endif
                @endif
            </div>
        </section>

        {{-- Gallery visibility --}}
        <section data-page="gallery" class="settings__row" aria-labelledby="gallery-h">
            <div class="settings__label">
                <h2 id="gallery-h" tabindex="-1">Gallery</h2>
                <p>Templates in the gallery are offered to new {{ $kindPlural }}: in the setup picker, the editor's template switcher and the template previews.</p>
            </div>
            <div class="settings__panel">
                <div class="tc-visible">
                    <div class="tc-visible__text">
                        <span><span class="{{ $badge }}">{{ $template['status_label'] }}</span></span>
                        <p>
                            @if ($version < 1)
                                Release version 1 first. Only a released template can be shown in the gallery.
                            @elseif ($status === 'published')
                                New {{ $kindPlural }} can start from {{ $template['builtin'] && $version === 1 ? 'it' : 'version '.$version }}.
                                @if ($sites > 0) Hiding it keeps {{ $sitesMade }} working. @else Hiding it only stops new sites from picking it. @endif
                            @else
                                Not offered to new {{ $kindPlural }}.
                                @if ($sites > 0) {{ ucfirst($sitesMade) }} {{ $sites === 1 ? 'keeps' : 'keep' }} working. @endif
                                Show it to offer {{ $template['builtin'] && $version === 1 ? 'it' : 'version '.$version }} to new sites.
                            @endif
                        </p>
                    </div>
                    @if ($template['only_in_gallery'] ?? false)
                        <p class="hint">It is the only template for new {{ $kindPlural }}, so it can’t be hidden. Show another one first.</p>
                    @elseif ($version >= 1)
                        <form method="POST" action="{{ route('platform.templates.visibility', ['template' => $template['key']]) }}" @if ($status === 'published') data-confirm="New {{ $kindPlural }} can’t choose it any more.{{ $sites > 0 ? ' '.ucfirst($sitesMade).' '.($sites === 1 ? 'keeps' : 'keep').' working.' : '' }} You can show it again at any time." data-confirm-title="Hide {{ $template['name'] }}?" data-confirm-ok-label="Hide" @endif>
                            @csrf
                            <input type="hidden" name="visible" value="{{ $status === 'published' ? 0 : 1 }}">
                            <button class="btn btn--secondary" type="submit">{{ $status === 'published' ? 'Hide from gallery' : 'Show in gallery' }}</button>
                        </form>
                    @endif
                </div>
                @error('visible')<p class="error" style="margin-top:10px">{{ $message }}</p>@enderror
            </div>
        </section>

        {{-- Versions, newest first as given --}}
        <section data-page="versions" class="settings__row" aria-labelledby="versions-h">
            <div class="settings__label">
                <h2 id="versions-h">Versions</h2>
                <p>Every release is kept. Restoring an older version releases it again as {{ $versions->isEmpty() ? "a new version" : "version ".$nextVersion }}, so nothing is overwritten.</p>
            </div>
            <div class="settings__panel">
                @if ($versions->isEmpty())
                    <p class="tc-empty">
                        @if ($template['builtin'] && $version <= 1)
                            <strong>No releases from the editor yet</strong>Version 1 is the built-in design. The first release from a draft site becomes version {{ $nextVersion }}.
                        @else
                            <strong>No versions yet</strong>Version {{ $nextVersion }} appears here after the next release.
                        @endif
                    </p>
                @else
                    <table class="table tc-versions">
                        <caption class="sr-only">Released versions of {{ $template['name'] }}</caption>
                        <thead><tr><th scope="col">Version</th><th scope="col">Released</th><th scope="col">By</th><th scope="col">Note</th><th scope="col"><span class="sr-only">Action</span></th></tr></thead>
                        <tbody>
                            @foreach ($versions as $item)
                                <tr>
                                    <td class="v-ver">Version {{ $item['version'] }}@if ($item['current'] ?? false)<span class="badge badge--ok badge--plain">Current</span>@endif</td>
                                    <td class="v-when">@if ($item['released_at'] ?? null){{ $item['released_at']->format('j M Y') }}<span>{{ $item['released_at']->format('g:i a') }}</span>@else<span class="tc-none">—</span>@endif</td>
                                    <td class="v-by">@if (filled($item['released_by'] ?? null)){{ $item['released_by'] }}@else<span class="tc-none">—</span>@endif</td>
                                    <td class="v-note">@if (filled($item['note'] ?? null)){{ $item['note'] }}@else<span class="tc-none">—</span>@endif</td>
                                    <td class="v-act">
                                        @if ($item['current'] ?? false)
                                            <span class="v-cur">In use</span>
                                        @else
                                            <form method="POST" action="{{ $item['restore_url'] }}"
                                                  data-confirm="Version {{ $item['version'] }} will be released again as version {{ $nextVersion }}, and new {{ $kindPlural }} will start from it. Version {{ $version }} stays in the list."
                                                  data-confirm-title="Restore version {{ $item['version'] }}?"
                                                  data-confirm-ok-label="Release as version {{ $nextVersion }}">
                                                @csrf
                                                <button class="btn btn--secondary btn--sm" type="submit">Restore<span class="sr-only"> version {{ $item['version'] }}</span></button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </section>
    </div>

    <section data-page="details" class="sheet cal-sheet"><ul class="cal-list"><li class="cal-row"><div class="cal-row__what"><a class="cal-row__title" href="#details">Name, look and picture</a><span class="hint">How it appears in the gallery: {{ $styleName }} style, place {{ $template['sort_order'] }}</span></div><div class="cal-row__do"><a class="btn btn--secondary btn--sm" href="#details">Change<span class="sr-only"> name, look and picture</span></a></div></li></ul></section>

    {{-- Details: name, description, order, style, palette, picture --}}
    <div id="details" data-job="Name, look and picture" data-job-note="{{ $template['name'] }}" data-job-edit @if ($detailErrors) data-job-open @endif>
    <form class="settings tc-settings tc-details" method="POST" action="{{ route('platform.templates.update', ['template' => $template['key']]) }}" enctype="multipart/form-data" data-dirty-guard data-palette novalidate>
        @csrf
        @method('PUT')
        <section class="settings__row" aria-labelledby="details-h" data-step="Name and place">
            <div class="settings__label">
                <h2 id="details-h">Details</h2>
                <p>The name and description site owners see in the template picker, and its place in the gallery.</p>
            </div>
            <div class="settings__panel">
                <div class="field">
                    <label class="label" for="name">Name</label>
                    <input class="input" id="name" name="name" minlength="3" maxlength="60" required data-miss="Give the template a name" value="{{ old('name', $template['name']) }}" aria-describedby="{{ $describedBy('name', 'name-hint') }}" @error('name') aria-invalid="true" @enderror>
                    @error('name')<p class="error" id="name-err">{{ $message }}</p>@enderror
                    <p class="hint" id="name-hint">3 to 60 characters.</p>
                </div>
                <div class="field">
                    <label class="label" for="description">Description</label>
                    <textarea class="textarea" id="description" name="description" maxlength="200" rows="3" aria-describedby="{{ $describedBy('description', 'description-hint') }}" @error('description') aria-invalid="true" @enderror>{{ old('description', $template['description']) }}</textarea>
                    @error('description')<p class="error" id="description-err">{{ $message }}</p>@enderror
                    <p class="hint" id="description-hint">Up to 200 characters.</p>
                </div>
                <div class="field">
                    <label class="label" for="template_category_id">Gallery category</label>
                    <select class="select" id="template_category_id" name="template_category_id">
                        <option value="">Uncategorized</option>
                        @foreach ($categories as $category)<option value="{{ $category->id }}" @selected((string) old('template_category_id', $template['template_category_id']) === (string) $category->id)>{{ $category->name }}</option>@endforeach
                    </select>
                    @error('template_category_id')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label class="label" for="color_tags">Colour search terms</label>
                    <input class="input" id="color_tags" name="color_tags" maxlength="200" value="{{ old('color_tags', $template['color_tags']) }}" placeholder="e.g. teal gold cream">
                    @error('color_tags')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label class="label" for="sort_order">Order in the gallery</label>
                    <input class="input num-input tc-order" id="sort_order" name="sort_order" type="number" min="0" max="999" step="1" inputmode="numeric" required value="{{ old('sort_order', $template['sort_order']) }}" aria-describedby="{{ $describedBy('sort_order', 'sort_order-hint') }}" @error('sort_order') aria-invalid="true" @enderror>
                    @error('sort_order')<p class="error" id="sort_order-err">{{ $message }}</p>@enderror
                    <p class="hint" id="sort_order-hint">0 to 999. Lower numbers come first; templates with the same number sort by name.</p>
                </div>
            </div>
        </section>

        <section class="settings__row" aria-labelledby="look-h" data-step="Style and colours">
            <div class="settings__label">
                <h2 id="look-h">Style and colours</h2>
                <p>The style sets fonts, shapes and default colours. A custom palette replaces the colours only; owners can still pick their own accent later.</p>
            </div>
            <div class="settings__panel">
                <div class="field">
                    <label class="label" for="style">Style</label>
                    <select class="select" id="style" name="style" data-style-select @error('style') aria-invalid="true" aria-describedby="style-err" @enderror>
                        @foreach ($styles as $option)
                            <option value="{{ $option['key'] }}" @selected(old('style', $template['style']) === $option['key'])
                                @foreach ($roles as $role => $label) data-{{ $role }}="{{ $hex($option['colors'][$role] ?? null) }}" @endforeach>{{ $option['name'] }}</option>
                        @endforeach
                    </select>
                    @error('style')<p class="error" id="style-err">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <input type="hidden" name="custom_palette" value="0">
                    <label class="check" for="custom_palette"><input type="checkbox" id="custom_palette" name="custom_palette" value="1" @checked($customPalette) data-palette-toggle aria-describedby="{{ $describedBy('custom_palette', 'custom_palette-hint') }}"><span><strong>Use a custom palette</strong></span></label>
                    @error('custom_palette')<p class="error tc-check-hint" id="custom_palette-err">{{ $message }}</p>@enderror
                    <p class="hint tc-check-hint" id="custom_palette-hint">Off: the style's own colours. Each colour must keep text readable at 4.5:1 or more.</p>
                    <div class="tc-palette">
                        @foreach ($roles as $role => $label)
                            @php
                                $field = 'palette.'.$role;
                            @endphp
                            <div class="field">
                                <label class="label" for="palette-{{ $role }}">{{ $label }}</label>
                                <div class="tc-swatch"><input type="color" id="palette-{{ $role }}" name="palette[{{ $role }}]" value="{{ $palette[$role] }}" data-palette-input="{{ $role }}" @disabled(! $customPalette) @error($field) aria-invalid="true" aria-describedby="palette-{{ $role }}-err" @enderror><output for="palette-{{ $role }}">{{ $palette[$role] }}</output></div>
                            </div>
                        @endforeach
                    </div>
                    @foreach ($roles as $role => $label)
                        @error('palette.'.$role)<p class="error" id="palette-{{ $role }}-err" style="margin-top:10px">{{ $message }}</p>@enderror
                    @endforeach
                    @error('palette')<p class="error" style="margin-top:10px">{{ $message }}</p>@enderror
                    <div class="tc-sample" data-palette-sample style="--s-canvas:{{ $palette['canvas'] }};--s-ink:{{ $palette['ink'] }};--s-accent:{{ $palette['accent'] }};--s-surface:{{ $palette['surface'] }}" aria-hidden="true">
                        @if ($isStore)
                            <div class="tc-sample__card"><b>Handwoven cotton stole</b><span>₹1,450</span></div>
                            <span class="tc-sample__btn">Add to cart</span>
                        @else
                            <div class="tc-sample__card"><b>Homes and offices, built to last</b><span>Case study · 2026</span></div>
                            <span class="tc-sample__btn">Start a project</span>
                        @endif
                    </div>
                    <div aria-live="polite" data-contrast>
                        <ul class="tc-contrast" role="list">
                            @foreach ($checks as [$checkLabel, $checkRatio])
                                <li @class(['is-pass' => $checkRatio >= 4.5, 'is-fail' => $checkRatio < 4.5])><span>{{ $checkLabel }}</span><b>{{ number_format(floor($checkRatio * 10) / 10, 1) }}:1</b><span class="verdict">{{ $checkRatio >= 4.5 ? 'Passes' : 'Below 4.5:1' }}</span></li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <section class="settings__row" aria-labelledby="pic-h" data-step="Picture">
            <div class="settings__label">
                <h2 id="pic-h">Picture</h2>
                <p>Shown on the template's card in the setup picker and the editor's template switcher.</p>
            </div>
            <div class="settings__panel">
                <div @class(['upload', 'tc-upload', 'upload--bad' => $errors->has('thumbnail')])>
                    <img class="upload__thumb" src="{{ $template['thumbnail_url'] }}" alt="Current picture of {{ $template['name'] }}" width="72" height="90">
                    <div class="upload__body">
                        <label class="label" for="thumbnail">{{ $hasUpload ? 'Replace the picture' : 'Upload a picture' }}</label>
                        <input type="file" id="thumbnail" name="thumbnail" accept="image/png,image/jpeg,image/webp" data-max-kb="4096" data-wrong="Upload a JPG, PNG or WebP picture" aria-describedby="{{ $describedBy('thumbnail', 'thumbnail-hint') }}" @error('thumbnail') aria-invalid="true" @enderror>
                        @error('thumbnail')<p class="error" id="thumbnail-err">{{ $message }}</p>@enderror
                        <p class="hint" id="thumbnail-hint">PNG, JPG or WebP up to 4 MB. A 4:5 picture of the home page, 720 × 900 px or larger, works best.@unless ($hasUpload) Until then the style's picture is shown.@endunless</p>
                    </div>
                </div>
                @if ($hasUpload)
                    <label class="check" for="remove_thumbnail"><input type="checkbox" id="remove_thumbnail" name="remove_thumbnail" value="1" @checked(old('remove_thumbnail') === '1')><span>Remove the uploaded picture and use the {{ $styleName }} style's picture</span></label>
                    @error('remove_thumbnail')<p class="error" style="margin-top:6px">{{ $message }}</p>@enderror
                @endif
            </div>
        </section>

        <div class="tc-savefoot">
            <span class="state" data-save-state>{{ $detailErrors ? 'Not saved. Fix the fields above.' : 'No unsaved changes' }}</span>
            <button class="btn" type="submit">Save details</button>
        </div>
    </form>
    </div>
@endsection

@push('scripts')
<script>
/* Custom palette: the colour inputs follow the checkbox and the style, with a live contrast check. */
(function () {
  var form = document.querySelector('[data-palette]');
  if (!form) return;
  var toggle = form.querySelector('[data-palette-toggle]');
  var style = form.querySelector('[data-style-select]');
  var inputs = Array.prototype.slice.call(form.querySelectorAll('[data-palette-input]'));
  var sample = form.querySelector('[data-palette-sample]');
  var report = form.querySelector('[data-contrast]');
  function lum(hex) {
    var m = /^#([0-9a-f]{6})$/i.exec(hex || '');
    if (!m) return null;
    var n = parseInt(m[1], 16);
    var c = [(n >> 16) & 255, (n >> 8) & 255, n & 255].map(function (v) { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); });
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
  }
  function ratio(a, b) {
    var x = lum(a), y = lum(b);
    return x === null || y === null ? null : (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
  }
  function value(role) {
    var input = inputs.filter(function (i) { return i.dataset.paletteInput === role; })[0];
    return input ? input.value : null;
  }
  function render() {
    inputs.forEach(function (i) {
      var out = form.querySelector('output[for="' + i.id + '"]');
      if (out) out.textContent = i.value;
      if (sample) sample.style.setProperty('--s-' + i.dataset.paletteInput, i.value);
    });
    // The same limits as the server: a colour that can't be read is refused here already.
    [['accent', '#ffffff', 'White button text can’t be read on this colour. Pick a darker one'], ['ink', value('canvas'), 'The text can’t be read on this background'], ['surface', value('ink'), 'The text can’t be read on this card colour']].forEach(function (rule) {
      var input = inputs.filter(function (i) { return i.dataset.paletteInput === rule[0]; })[0];
      if (input) input.setCustomValidity(!input.disabled && ratio(input.value, rule[1]) < 4.5 ? rule[2] : '');
    });
    if (!report) return;
    var list = document.createElement('ul');
    list.className = 'tc-contrast';
    list.setAttribute('role', 'list');
    [['Text on background', value('ink'), value('canvas')], ['Text on cards', value('ink'), value('surface')], ['White text on accent', '#ffffff', value('accent')]].forEach(function (check) {
      var r = ratio(check[1], check[2]);
      if (r === null) return;
      var pass = r >= 4.5;
      var li = document.createElement('li');
      li.className = pass ? 'is-pass' : 'is-fail';
      var name = document.createElement('span'); name.textContent = check[0];
      var num = document.createElement('b'); num.textContent = (Math.floor(r * 10) / 10).toFixed(1) + ':1';
      var verdict = document.createElement('span'); verdict.className = 'verdict'; verdict.textContent = pass ? 'Passes' : 'Below 4.5:1';
      li.append(name, num, verdict);
      list.append(li);
    });
    report.replaceChildren(list);
  }
  function fromStyle() {
    if (!style || (toggle && toggle.checked)) return;
    var option = style.options[style.selectedIndex];
    inputs.forEach(function (i) { var v = option && option.dataset[i.dataset.paletteInput]; if (v) i.value = v; });
  }
  if (toggle) toggle.addEventListener('change', function () { inputs.forEach(function (i) { i.disabled = !toggle.checked; }); fromStyle(); render(); });
  if (style) style.addEventListener('change', function () { fromStyle(); render(); });
  inputs.forEach(function (i) { i.addEventListener('input', render); });
  fromStyle();
  render();
})();
</script>
@endpush
