{{--
    Platform console: new site template. Design: design/pages/platform-template-new.html (+ --errors).
    Contract: design/notes/TEMPLATES.md §4.
    Needs: $styles = list<{key, name, description, thumbnail_url, colors: {canvas, ink, accent, surface}}>,
    $sources = list<{key, name, kind}> (templates that can be copied; the kind radio filters them).
    Posts to platform.templates.store: name (≤60), key (≤40), kind, style, based_on ('' = blank page), description (≤200).
--}}
@extends('layouts.admin', ['console' => true, 'nav' => 'templates'])
@section('title', 'New template')

@php
    $styles = collect($styles ?? []);
    $sources = collect($sources ?? []);
    $domain = (string) config('tenancy.platform_domain');
    $kind = (string) old('kind', 'ecommerce');
    $style = old('style');
    $basedOn = (string) old('based_on', '');
    $key = (string) old('key', '');
    $kinds = [
        'ecommerce' => ['Online store', 'Products, cart, checkout and orders'],
        'dynamic_website' => ['Website', 'Pages, projects and an enquiry form'],
    ];
    $groupLabels = ['ecommerce' => 'Online stores', 'dynamic_website' => 'Websites'];
    $sourcesByKind = $sources->groupBy('kind');
    $hex = fn ($value): string => is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtolower($value) : '#ffffff';
    $firstStyle = $styles->first()['key'] ?? null;

    // Error summary: each message with a link to its field.
    $fieldFor = fn (string $field): array => match ($field) {
        'name' => ['name', 'Name'],
        'key' => ['key', 'Key'],
        'description' => ['description', 'Description'],
        'kind' => ['kind-ecommerce', 'Kind of site'],
        'style' => [$firstStyle ? 'style-'.$firstStyle : null, 'Style'],
        'based_on' => ['based_on', 'Start from'],
        default => [null, null],
    };
    $describedBy = fn (string $field, string $hint): string => trim(($errors->has($field) ? $field.'-err ' : '').$hint);
@endphp

@section('content')
    <div class="page-head">
        <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('platform.templates.index') }}">Templates</a><span aria-hidden="true">/</span><span aria-current="page">New template</span></nav>
        <div>
            <h1>New template</h1>
            <p>Creating a template sets up its draft site: a site you build with the editor. Nothing reaches the gallery until you release a version.</p>
        </div>
    </div>

    @if ($errors->any())
        <div class="errors-summary" role="alert" tabindex="-1" id="errors" style="margin-bottom:24px">
            <p>Fix {{ count($errors->keys()) === 1 ? 'this field' : count($errors->keys()).' fields' }} before creating this template.</p>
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

    <div data-job-page="New template" data-job-note="You build it like a site, then offer it to your customers" data-then="Its draft site is set up, which takes about a minute|You build it in the editor|Nobody sees it until you release it">
    <form class="tc-new" method="POST" action="{{ route('platform.templates.store') }}" data-dirty-guard novalidate>
        @csrf
        <div class="settings tc-settings">
            <section class="settings__row" aria-labelledby="about-h" data-step="Name and key">
                <div class="settings__label">
                    <h2 id="about-h">Name and key</h2>
                    <p>The name is what site owners see in the template picker. The key names the template in addresses and can't be changed later.</p>
                </div>
                <div class="settings__panel">
                    <div class="field">
                        <label class="label" for="name">Name</label>
                        <input class="input" id="name" name="name" minlength="3" maxlength="60" required data-miss="Give the template a name" autocomplete="off" value="{{ old('name') }}" aria-describedby="{{ $describedBy('name', 'name-hint') }}" @error('name') aria-invalid="true" @enderror>
                        @error('name')<p class="error" id="name-err">{{ $message }}</p>@enderror
                        <p class="hint" id="name-hint">3 to 60 characters.</p>
                    </div>
                    <div class="field">
                        <label class="label" for="key">Key</label>
                        <input class="input" id="key" name="key" minlength="3" maxlength="40" required data-miss="Give the template a key" pattern="[a-z][a-z0-9\-]*[a-z0-9]" data-wrong="Lowercase letters, numbers and hyphens. Start with a letter and end with a letter or number" data-taken='["create"]' data-taken-say="This key is reserved. Choose another" autocomplete="off" autocapitalize="off" spellcheck="false" value="{{ $key }}" aria-describedby="{{ $describedBy('key', 'key-hint key-address') }}" @error('key') aria-invalid="true" @enderror>
                        @error('key')<p class="error" id="key-err">{{ $message }}</p>@enderror
                        <p class="hint" id="key-hint"><span data-key-suggested hidden>Suggested from the name. </span>3 to 40 lowercase letters, numbers and hyphens, starting with a letter and ending with a letter or number.</p>
                        <p class="address-preview" id="key-address">Draft site address <code>tpl-<span data-key-out>{{ $key !== '' ? $key : 'your-key' }}</span>.{{ $domain }}</code></p>
                    </div>
                    <div class="field">
                        <label class="label" for="description">Description</label>
                        <textarea class="textarea" id="description" name="description" maxlength="200" rows="3" aria-describedby="{{ $describedBy('description', 'description-hint') }}" @error('description') aria-invalid="true" @enderror>{{ old('description') }}</textarea>
                        @error('description')<p class="error" id="description-err">{{ $message }}</p>@enderror
                        <p class="hint" id="description-hint">One sentence under the name in the template picker. Up to 200 characters.</p>
                    </div>
                    <div class="field">
                        <label class="label" for="template_category_id">Gallery category</label>
                        <select class="select" id="template_category_id" name="template_category_id">
                            <option value="">Uncategorized</option>
                            @foreach ($categories as $category)<option value="{{ $category->id }}" @selected((string) old('template_category_id') === (string) $category->id)>{{ $category->name }}</option>@endforeach
                        </select>
                        @error('template_category_id')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label class="label" for="color_tags">Colour search terms</label>
                        <input class="input" id="color_tags" name="color_tags" maxlength="200" value="{{ old('color_tags') }}" placeholder="e.g. teal gold cream">
                        @error('color_tags')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </section>

            <section class="settings__row" aria-labelledby="kind-h" data-step="Kind of site">
                <div class="settings__label">
                    <h2 id="kind-h">Kind of site</h2>
                    <p>Only sites of this kind can start from the template. It can't be changed later.</p>
                </div>
                <div class="settings__panel">
                    <fieldset class="field" @error('kind') aria-describedby="kind-err" @enderror>
                        <legend class="sr-only">Kind of site</legend>
                        @error('kind')<p class="error" id="kind-err">{{ $message }}</p>@enderror
                        <div class="choice-grid choice-grid--2">
                            @foreach ($kinds as $value => [$title, $text])
                                <label class="choice choice--radio"><input type="radio" id="kind-{{ $value }}" name="kind" value="{{ $value }}" @checked($kind === $value)><span class="choice__title">{{ $title }}</span><span class="choice__text">{{ $text }}</span></label>
                            @endforeach
                        </div>
                    </fieldset>
                </div>
            </section>

            <section class="settings__row" aria-labelledby="style-h" data-step="Style">
                <div class="settings__label">
                    <h2 id="style-h">Style</h2>
                    <p>A style fixes the fonts, shapes and default colours. Any style works for both kinds of site, and you can set your own colours after creating the template.</p>
                </div>
                <div class="settings__panel">
                    <fieldset class="field" @error('style') aria-describedby="style-err" @enderror>
                        <legend class="sr-only">Style</legend>
                        @error('style')<p class="error" id="style-err">{{ $message }}</p>@enderror
                        <div class="tpl-pick tpl-pick--compact">
                            @foreach ($styles as $option)
                                <label class="tpl-card">
                                    <input type="radio" id="style-{{ $option['key'] }}" name="style" value="{{ $option['key'] }}" @checked($style === $option['key']) required data-miss="Choose a style to go on">
                                    <span class="tpl-card__shot"><img src="{{ $option['thumbnail_url'] }}" alt="" width="720" height="900" loading="lazy"></span>
                                    <span class="tpl-card__body">
                                        <strong>{{ $option['name'] }}<span class="tpl-card__tick">Selected</span></strong>
                                        @if (filled($option['description'] ?? null))<span>{{ $option['description'] }}</span>@endif
                                        <span class="tc-dots" aria-hidden="true">@foreach (['canvas', 'ink', 'accent', 'surface'] as $role)<span class="cat-dot" style="--c:{{ $hex($option['colors'][$role] ?? null) }}"></span>@endforeach</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                </div>
            </section>

            <section class="settings__row" aria-labelledby="start-h" data-step="Starting point">
                <div class="settings__label">
                    <h2 id="start-h">Starting point</h2>
                    <p>The draft site starts as a copy of another template's latest version: its pages, header, footer, menus and pictures. Or start from one blank page.</p>
                </div>
                <div class="settings__panel">
                    <div class="field">
                        <label class="label" for="based_on">Start from</label>
                        <select class="select" id="based_on" name="based_on" aria-describedby="{{ $describedBy('based_on', 'based_on-hint') }}" @error('based_on') aria-invalid="true" @enderror>
                            <option value="" @selected($basedOn === '')>Blank page</option>
                            @foreach ($groupLabels as $groupKind => $groupLabel)
                                @php
                                    $list = $sourcesByKind->get($groupKind, collect());
                                @endphp
                                @if ($list->isNotEmpty())
                                    <optgroup label="{{ $groupLabel }}" data-kind="{{ $groupKind }}">
                                        @foreach ($list as $source)
                                            <option value="{{ $source['key'] }}" @selected($basedOn === $source['key'])>{{ $source['name'] }}</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            @endforeach
                        </select>
                        @error('based_on')<p class="error" id="based_on-err">{{ $message }}</p>@enderror
                        <p class="hint" id="based_on-hint">Only templates of the kind chosen above are listed. Setting up the draft site takes about a minute.</p>
                    </div>
                </div>
            </section>
        </div>

        <div class="savebar">
            <span class="state" data-save-state>{{ $errors->any() ? 'Not created. Fix the fields above.' : 'Not created yet' }}</span>
            <div class="form-actions" style="margin:0">
                <a class="btn btn--ghost" href="{{ route('platform.templates.index') }}">Cancel</a>
                <button class="btn" type="submit">Create template</button>
            </div>
        </div>
    </form>
    </div>
@endsection

@push('scripts')
<script>
/* The key follows the name until it is edited, the workspace address follows the key, and the
   starting points are limited to the chosen kind of site. */
(function () {
  var name = document.getElementById('name');
  var key = document.getElementById('key');
  var outs = document.querySelectorAll('[data-key-out]');
  var note = document.querySelector('[data-key-suggested]');
  function keyify(v) {
    return v.toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-')
      .replace(/^[^a-z]+/, '').slice(0, 40).replace(/-+$/, '');
  }
  if (name && key) {
    var touched = key.value !== '' && key.value !== keyify(name.value);
    var show = function () {
      var k = key.value.trim();
      outs.forEach(function (o) { o.textContent = k || 'your-key'; });
      if (note) note.hidden = k === '' || k !== keyify(name.value);
    };
    name.addEventListener('input', function () { if (!touched) key.value = keyify(name.value); show(); });
    key.addEventListener('input', function () { touched = key.value !== '' && key.value !== keyify(name.value); show(); });
    show();
  }
  var source = document.getElementById('based_on');
  var kinds = document.querySelectorAll('input[name="kind"]');
  if (source && kinds.length) {
    var filter = function () {
      var checked = document.querySelector('input[name="kind"]:checked');
      source.querySelectorAll('optgroup[data-kind]').forEach(function (group) {
        var on = !checked || group.dataset.kind === checked.value;
        group.hidden = !on;
        group.disabled = !on;
      });
      var picked = source.options[source.selectedIndex];
      if (picked && picked.parentElement.disabled) source.value = '';
    };
    kinds.forEach(function (k) { k.addEventListener('change', filter); });
    filter();
  }
})();
</script>
@endpush
