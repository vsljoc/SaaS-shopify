@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'categories'])

@php
    // Design: design/pages/catalogue-category-form.html and catalogue-category-form--new.html.
    $found = $form['found'];
    $category = $found['category'] ?? null;
    $editing = $category !== null;
    $tree = collect($form['tree']);
    $byId = $tree->keyBy('id');
    // Places it can sit: not itself or below itself, and deep enough room for its own sub-categories.
    $height = $found['height'] ?? 0;
    $ownPath = $editing ? ($byId[$category['id']]['path'] ?? null) : null;
    $parents = $tree->filter(fn ($c) => $c['depth'] + 1 + $height <= \App\Models\Tenant\SiteCategory::MAX_DEPTH
        && (! $ownPath || ($c['path'] !== $ownPath && ! str_starts_with($c['path'], $ownPath.'/'))));
    $parentId = (string) old('parent_id', $editing ? ($category['parent_id'] ?? '') : ($parentId ?? ''));
    $value = fn (string $field, $default = '') => old($field, $category[$field] ?? $default);
    $bool = fn (string $field, bool $default) => (bool) old($field, $editing ? $category[$field] : $default);
    $err = fn (string $field) => $errors->first($field);
    $described = fn (string $field, bool $hint = true) => trim(($hint ? $field.'-hint ' : '').($errors->has($field) ? $field.'-error' : ''));
    $labels = ['name' => 'Name', 'slug' => 'Web address', 'parent_id' => 'Sits under', 'tagline' => 'Tagline', 'description' => 'Description',
        'image_media_id' => 'Tile picture', 'image_file' => 'Tile picture', 'banner_media_id' => 'Banner', 'banner_file' => 'Banner',
        'seo_title' => 'Page title', 'seo_description' => 'Search description', 'move_to' => 'Move its products to', 'category' => 'Category'];
    $currentPath = $editing ? ($byId[$category['id']]['path'] ?? $category['slug']) : null;
    $updated = $editing && ! empty($category['updated_at']) ? \Illuminate\Support\Carbon::parse($category['updated_at'])->local() : null;
    $title = $editing ? $category['name'] : 'Add category';
    $parentTrail = $editing && $category['parent_id'] ? implode(' › ', $byId[$category['parent_id']]['trail'] ?? []) : null;
    $moveTargets = $editing ? $tree->filter(fn ($c) => $c['id'] !== $category['id']) : collect();
@endphp

@section('title', $title.' · '.$site->store_name)
@section('main_class', 'app-main--narrow')

@section('content')
    <div class="page-head">
        <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('sites.categories', $site->id) }}">Categories</a><span aria-hidden="true">/</span><span aria-current="page">{{ $title }}</span></nav>
        <div>
            <h1>{{ $title }}</h1>
            <p>
                @if ($editing)
                    {{ $parentTrail ? 'In '.$parentTrail : 'At the top level' }} · {{ $found['products'] }} {{ \Illuminate\Support\Str::plural('product', $found['products']) }}@if ($updated) · last updated {{ $updated->format('j M') }} at {{ $updated->format('H:i') }}@endif
                @else
                    A category groups products for your menu and its own page with filters.
                @endif
            </p>
        </div>
        @if ($editing && $category['visible'])
            <div class="page-head__actions"><a class="btn btn--secondary" href="{{ $site->publicUrl('shop/'.$currentPath) }}" target="_blank" rel="noopener"><x-icon name="external" />View in shop<span class="sr-only"> (opens in a new tab)</span></a></div>
        @endif
    </div>

    @if ($errors->any())
        <div class="errors-summary page-flash" role="alert" tabindex="-1" id="error-summary">
            <p class="errors-summary__lead"><x-icon name="alert" /><strong>{{ $errors->count() }} {{ $errors->count() === 1 ? 'thing' : 'things' }} to fix{{ $errors->has('move_to') || $errors->has('category') ? '' : ' before this category can be saved' }}</strong></p>
            <ul>
                @foreach ($errors->keys() as $field)
                    <li><a href="#{{ in_array($field, ['image_media_id', 'image_file'], true) ? 'c-pics' : (in_array($field, ['banner_media_id', 'banner_file'], true) ? 'c-pics' : ($field === 'category' ? 'delete-zone' : $field)) }}">{{ $labels[$field] ?? 'Field' }}: {{ $errors->first($field) }}</a></li>
                @endforeach
            </ul>
        </div>
    @endif

    <div data-job-page="{{ $editing ? $category['name'] : 'Add a category' }}" data-job-note="{{ $editing ? 'Its page, its place and its pictures' : 'A page of its own in your shop' }}" @if ($editing) data-job-edit @else data-then="Its page opens in your shop|You tick it on the products that belong in it" @endif>
    <x-pages :of="['basics' => 'Name and place', 'pictures' => 'Pictures', 'search' => 'Search engines', 'shown' => 'Where it shows']" />
    <form class="cat-form" method="POST" enctype="multipart/form-data" novalidate data-dirty-guard
          action="{{ $editing ? route('sites.categories.update', [$site->id, $category['id']]) : route('sites.categories.store', $site->id) }}">
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="form-split">
            <div class="form-split__main">
                <div data-page="basics" class="stack" data-step="Name and place">
                <section class="panel" aria-labelledby="c-basics">
                    <div class="panel__head" data-job-hide><h2 id="c-basics">Details</h2></div>
                    <div class="panel__body">
                        <div class="field">
                            <label class="label" for="name">Name</label>
                            @if ($err('name'))<p class="error" id="name-error">{{ $err('name') }}</p>@endif
                            <input class="input" type="text" id="name" name="name" maxlength="120" required data-miss="What is the category called?" autocomplete="off" value="{{ $value('name') }}" aria-describedby="{{ $described('name') }}" @if($err('name')) aria-invalid="true" @endif>
                            <p class="hint" id="name-hint">Shown in your menu and as the page heading. Up to 120 characters.</p>
                        </div>
                        <div class="field">
                            <label class="label" for="slug">Web address <span class="opt">(optional)</span></label>
                            @if ($err('slug'))<p class="error" id="slug-error">{{ $err('slug') }}</p>@endif
                            <input class="input" type="text" id="slug" name="slug" maxlength="80" pattern="[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*" data-wrong="Small letters, numbers and single hyphens, like silk-sarees" autocomplete="off" spellcheck="false" value="{{ $value('slug') }}" placeholder="made from the name" aria-describedby="{{ $described('slug') }}" @if($err('slug')) aria-invalid="true" @endif>
                            <p class="cat-address" data-cat-address data-parent="parent_id" data-slug="slug" data-name="name" aria-live="polite"><span class="muted">{{ $site->platform_host }}/shop/</span><strong>{{ $currentPath ?? 'category-name' }}</strong></p>
                            <p class="hint" id="slug-hint">Lowercase letters, numbers and hyphens. Leave empty to make it from the name.@if ($editing) Changing it changes the page's address.@endif</p>
                        </div>
                        <div class="field">
                            <label class="label" for="tagline">Tagline <span class="opt">(optional)</span></label>
                            @if ($err('tagline'))<p class="error" id="tagline-error">{{ $err('tagline') }}</p>@endif
                            <input class="input" type="text" id="tagline" name="tagline" maxlength="160" value="{{ $value('tagline') }}" aria-describedby="{{ $described('tagline') }}" @if($err('tagline')) aria-invalid="true" @endif>
                            <p class="hint" id="tagline-hint">One line under the heading and in the menu. Up to 160 characters.</p>
                        </div>
                        <div class="field">
                            <label class="label" for="description">Description <span class="opt">(optional)</span></label>
                            @if ($err('description'))<p class="error" id="description-error">{{ $err('description') }}</p>@endif
                            <textarea class="textarea" id="description" name="description" rows="5" maxlength="4000" aria-describedby="{{ $described('description') }}" @if($err('description')) aria-invalid="true" @endif>{{ $value('description') }}</textarea>
                            <p class="hint" id="description-hint">Shown at the top of the category page. Line breaks are kept. Up to 4,000 characters.</p>
                        </div>
                    </div>
                </section>
                <section class="panel" aria-labelledby="c-place">
                    <div class="panel__head"><h2 id="c-place">Placement</h2></div>
                    <div class="panel__body">
                        <div class="field">
                            <label class="label" for="parent_id">Sits under</label>
                            @if ($err('parent_id'))<p class="error" id="parent_id-error">{{ $err('parent_id') }}</p>@endif
                            <select class="select" id="parent_id" name="parent_id" aria-describedby="{{ trim('parent-hint '.($err('parent_id') ? 'parent_id-error' : '')) }}" @if($err('parent_id')) aria-invalid="true" @endif>
                                <option value="" data-path="" @selected($parentId === '')>Top level (no parent)</option>
                                @foreach ($parents as $parent)
                                    <option value="{{ $parent['id'] }}" data-path="{{ $parent['path'] }}" @selected($parentId === (string) $parent['id'])>{{ implode(' › ', $parent['trail']) }}</option>
                                @endforeach
                            </select>
                            <p class="hint" id="parent-hint">Up to four levels, like Vastra › Sarees › Chanderi › Silk.@if ($height > 0) Its {{ $height === 1 ? 'sub-categories move' : 'sub-categories and theirs move' }} with it.@else A moved category goes last among its new neighbours.@endif</p>
                        </div>
                    </div>
                </section>
                </div>
                <section data-page="pictures" class="panel" aria-labelledby="c-pics" data-step="Pictures (optional)">
                    <div class="panel__head" data-job-hide><h2 id="c-pics">Pictures</h2></div>
                    <div class="panel__body">
                        <div class="field">
                            <p class="label" id="image-label">Tile picture <span class="opt">(optional)</span></p>
                            @if ($err('image_media_id') ?: $err('image_file'))<p class="error">{{ $err('image_media_id') ?: $err('image_file') }}</p>@endif
                            @include('sites.products-parts.media-field', ['field' => 'image_media_id', 'file' => 'image_file', 'labelId' => 'image-label', 'value' => (int) $value('image_media_id', 0), 'media' => $form['media'], 'wide' => false, 'emptyText' => 'No picture', 'error' => $err('image_media_id') ?: $err('image_file')])
                            <p class="hint">On category tiles and in the menu. Square pictures work best.</p>
                        </div>
                        <div class="field">
                            <p class="label" id="banner-label">Banner <span class="opt">(optional)</span></p>
                            @if ($err('banner_media_id') ?: $err('banner_file'))<p class="error">{{ $err('banner_media_id') ?: $err('banner_file') }}</p>@endif
                            @include('sites.products-parts.media-field', ['field' => 'banner_media_id', 'file' => 'banner_file', 'labelId' => 'banner-label', 'value' => (int) $value('banner_media_id', 0), 'media' => $form['media'], 'wide' => true, 'emptyText' => 'No banner', 'error' => $err('banner_media_id') ?: $err('banner_file')])
                            <p class="hint">Across the top of the category page. Wide pictures, about 2400 × 900 px.</p>
                        </div>
                    </div>
                </section>
                <section data-page="search" class="panel" aria-labelledby="c-seo" data-step="Search engines (optional)">
                    <div class="panel__head" data-job-hide><h2 id="c-seo">Search engines</h2></div>
                    <div class="panel__body">
                        <p class="hint">How the page shows in Google. Leave empty to use the name and tagline.</p>
                        <div class="field">
                            <label class="label" for="seo_title">Page title</label>
                            @if ($err('seo_title'))<p class="error" id="seo_title-error">{{ $err('seo_title') }}</p>@endif
                            <input class="input" type="text" id="seo_title" name="seo_title" maxlength="70" value="{{ $value('seo_title') }}" placeholder="{{ ($value('name') ?: 'Category').' · '.$site->store_name }}" aria-describedby="{{ $described('seo_title') }}" @if($err('seo_title')) aria-invalid="true" @endif>
                            <p class="hint" id="seo_title-hint">Up to 70 characters.</p>
                        </div>
                        <div class="field">
                            <label class="label" for="seo_description">Description</label>
                            @if ($err('seo_description'))<p class="error" id="seo_description-error">{{ $err('seo_description') }}</p>@endif
                            <textarea class="textarea" id="seo_description" name="seo_description" rows="2" maxlength="160" aria-describedby="{{ $described('seo_description') }}" @if($err('seo_description')) aria-invalid="true" @endif>{{ $value('seo_description') }}</textarea>
                            <p class="hint" id="seo_description-hint">Up to 160 characters.</p>
                        </div>
                    </div>
                </section>
            </div>
            <div class="form-split__side">
                <section data-page="shown" class="panel" aria-labelledby="c-show" data-step="Where it shows">
                    <div class="panel__head" data-job-hide><h2 id="c-show">Visibility</h2></div>
                    <div class="panel__body">
                        <div class="switch-row">
                            <div><label class="label" for="visible">Show in shop</label><p class="hint" id="visible-hint">Off hides its page and keeps it out of menus and filters.</p></div>
                            <span class="switch"><input type="hidden" name="visible" value="0"><input type="checkbox" id="visible" name="visible" value="1" @checked($bool('visible', true)) aria-describedby="visible-hint"><span></span></span>
                        </div>
                        <div class="switch-row">
                            <div><label class="label" for="show_in_menu">Show in menu</label><p class="hint" id="show_in_menu-hint">Lists it in the header menu under its parent.</p></div>
                            <span class="switch"><input type="hidden" name="show_in_menu" value="0"><input type="checkbox" id="show_in_menu" name="show_in_menu" value="1" @checked($bool('show_in_menu', true)) aria-describedby="show_in_menu-hint"><span></span></span>
                        </div>
                        <div class="switch-row">
                            <div><label class="label" for="featured">Featured</label><p class="hint" id="featured-hint">Offered first for category tiles on your pages.</p></div>
                            <span class="switch"><input type="hidden" name="featured" value="0"><input type="checkbox" id="featured" name="featured" value="1" @checked($bool('featured', false)) aria-describedby="featured-hint"><span></span></span>
                        </div>
                    </div>
                </section>
            </div>
        </div>
        <div class="savebar">
            <span class="state" data-save-state>{{ $errors->any() ? 'Not saved. Fix the fields above.' : ($editing ? 'All changes saved' : 'Not saved yet') }}</span>
            <div class="form-actions">
                <a class="btn btn--ghost" href="{{ route('sites.categories', $site->id) }}">Cancel</a>
                <button class="btn" type="submit">{{ $editing ? 'Save category' : 'Add category' }}</button>
            </div>
        </div>
    </form>

    @if ($editing)
        @if ($found['children'] > 0)
            <div data-page="shown" class="cat-danger" id="delete-zone">
                <h2>Delete this category</h2>
                <p>{{ $category['name'] }} has {{ $found['children'] }} {{ \Illuminate\Support\Str::plural('sub-category', $found['children']) }}. Move {{ $found['children'] === 1 ? 'it' : 'them' }} under another parent or delete {{ $found['children'] === 1 ? 'it' : 'them' }} first.</p>
                <div class="form-actions" data-job-keep><button class="btn btn--danger" type="button" disabled><x-icon name="trash" />Delete category</button></div>
            </div>
        @else
            <form data-page="shown" class="cat-danger" id="delete-zone" method="POST" action="{{ route('sites.categories.destroy', [$site->id, $category['id']]) }}"
                  data-confirm="Its page stops working.{{ $found['products'] > 0 ? ' Its '.$found['products'].' '.\Illuminate\Support\Str::plural('product', $found['products']).' stay in your shop.' : '' }}" data-confirm-danger data-confirm-title="Delete {{ $category['name'] }}?" data-confirm-ok-label="Delete category">
                @csrf
                @method('DELETE')
                <h2>Delete this category</h2>
                @if ($found['products'] > 0)
                    <p>Its {{ $found['products'] }} {{ \Illuminate\Support\Str::plural('product', $found['products']) }} stay in your shop. Move them to another category, or they simply leave this one. A product whose primary category this was gets the new one as its primary category.</p>
                    <div class="field">
                        <label class="label" for="move_to">Move its products to</label>
                        @if ($err('move_to'))<p class="error" id="move_to-error">{{ $err('move_to') }}</p>@endif
                        <select class="select" id="move_to" name="move_to" @if($err('move_to')) aria-invalid="true" aria-describedby="move_to-error" @endif>
                            <option value="">Don't move them</option>
                            @foreach ($moveTargets as $target)
                                <option value="{{ $target['id'] }}" @selected((string) old('move_to') === (string) $target['id'])>{{ implode(' › ', $target['trail']) }}</option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <p>No products are in it. Its page and its place in your menu go away.</p>
                @endif
                <div class="form-actions" data-job-keep><button class="btn btn--danger" type="submit"><x-icon name="trash" />Delete category</button></div>
            </form>
        @endif
    @endif
    </div>
    @include('sites.products-parts.library')
    @include('sites.products-parts.script')
@endsection

@if ($errors->any())
    @push('scripts')
        <script>document.getElementById('error-summary')?.focus();</script>
    @endpush
@endif
