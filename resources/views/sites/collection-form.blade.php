@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'collections'])

@php
    // Design: design/pages/catalogue-collection-form.html.
    $found = $form['found'];
    $collection = $found['collection'] ?? null;
    $editing = $collection !== null;
    $products = $form['products'];
    $value = fn (string $field, $default = '') => old($field, $collection[$field] ?? $default);
    $status = old('status', $collection['status'] ?? 'draft');
    $err = fn (string $field) => $errors->first($field);
    $described = fn (string $field, bool $hint = true) => trim(($hint ? $field.'-hint ' : '').($errors->has($field) ? $field.'-error' : ''));
    $labels = ['name' => 'Name', 'slug' => 'Web address', 'description' => 'Description', 'image_media_id' => 'Picture', 'image_file' => 'Picture',
        'status' => 'Visibility', 'products' => 'Products', 'seo_title' => 'Page title', 'seo_description' => 'Search description'];
    $updated = $editing && ! empty($collection['updated_at']) ? \Illuminate\Support\Carbon::parse($collection['updated_at'])->local() : null;
    $title = $editing ? $collection['name'] : 'Add collection';
    $productErrors = collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'products'))->first();
@endphp

@section('title', $title.' · '.$site->store_name)
@section('main_class', 'app-main--narrow')

@section('content')
    <div class="page-head">
        <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('sites.collections', $site->id) }}">Collections</a><span aria-hidden="true">/</span><span aria-current="page">{{ $title }}</span></nav>
        <div>
            <h1>{{ $title }}</h1>
            <p>
                @if ($editing)
                    {{ $collection['status'] === 'published' ? 'Published' : 'Draft' }} · {{ count($found['products']) }} {{ \Illuminate\Support\Str::plural('product', count($found['products'])) }}@if ($updated) · last updated {{ $updated->format('j M') }} at {{ $updated->format('H:i') }}@endif
                @else
                    Pick products and put them in the order shoppers will see them.
                @endif
            </p>
        </div>
        @if ($editing && $collection['status'] === 'published')
            <div class="page-head__actions"><a class="btn btn--secondary" href="{{ $site->publicUrl('collections/'.$collection['slug']) }}" target="_blank" rel="noopener"><x-icon name="external" />View in shop<span class="sr-only"> (opens in a new tab)</span></a></div>
        @endif
    </div>

    @if ($errors->any())
        <div class="errors-summary page-flash" role="alert" tabindex="-1" id="error-summary">
            <p class="errors-summary__lead"><x-icon name="alert" /><strong>{{ $errors->count() }} {{ $errors->count() === 1 ? 'thing' : 'things' }} to fix before this collection can be saved</strong></p>
            <ul>
                @foreach ($errors->getMessages() as $key => $messages)
                    @php $base = explode('.', $key)[0]; @endphp
                    <li><a href="#{{ $base === 'products' ? 'k-products' : (in_array($base, ['image_media_id', 'image_file'], true) ? 'k-pic' : $base) }}">{{ $labels[$base] ?? 'Field' }}: {{ $messages[0] }}</a></li>
                @endforeach
            </ul>
        </div>
    @endif

    <div data-job-page="{{ $editing ? $collection['name'] : 'Add a collection' }}" data-job-note="{{ $editing ? '/collections/'.$collection['slug'] : 'Products you pick by hand, in the order you like' }}" @if ($editing) data-job-edit @else data-then="It joins your collections|Published collections open at their address at once, drafts stay private" @endif>
    <x-pages :of="['basics' => 'Name and address', 'products' => 'Products', 'search' => 'Search engines', 'shown' => 'Visibility and picture']" />
    <form class="cat-form" method="POST" enctype="multipart/form-data" novalidate data-dirty-guard
          action="{{ $editing ? route('sites.collections.update', [$site->id, $collection['id']]) : route('sites.collections.store', $site->id) }}">
        @csrf
        @if ($editing) @method('PUT') @endif
        <input type="hidden" name="products_sent" value="1">
        <div class="form-split">
            <div class="form-split__main">
                <section data-page="basics" class="panel" aria-labelledby="k-basics" data-step="Name and address">
                    <div class="panel__head" data-job-hide><h2 id="k-basics">Details</h2></div>
                    <div class="panel__body">
                        <div class="field">
                            <label class="label" for="name">Name</label>
                            @if ($err('name'))<p class="error" id="name-error">{{ $err('name') }}</p>@endif
                            <input class="input" type="text" id="name" name="name" maxlength="120" required data-miss="What is the collection called?" autocomplete="off" value="{{ $value('name') }}" aria-describedby="{{ $described('name') }}" @if($err('name')) aria-invalid="true" @endif>
                            <p class="hint" id="name-hint">The heading of the collection's page. Up to 120 characters.</p>
                        </div>
                        <div class="field">
                            <label class="label" for="slug">Web address <span class="opt">(optional)</span></label>
                            @if ($err('slug'))<p class="error" id="slug-error">{{ $err('slug') }}</p>@endif
                            <div class="input-affix"><span class="affix" aria-hidden="true">/collections/</span><input class="input" type="text" id="slug" name="slug" maxlength="80" pattern="[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*" data-wrong="Small letters, numbers and single hyphens, like wedding-edit" autocomplete="off" spellcheck="false" value="{{ $value('slug') }}" aria-describedby="{{ $described('slug') }}" @if($err('slug')) aria-invalid="true" @endif></div>
                            <p class="hint" id="slug-hint">Lowercase letters, numbers and hyphens. Leave empty to make it from the name.</p>
                        </div>
                        <div class="field">
                            <label class="label" for="description">Description <span class="opt">(optional)</span></label>
                            @if ($err('description'))<p class="error" id="description-error">{{ $err('description') }}</p>@endif
                            <textarea class="textarea" id="description" name="description" rows="4" maxlength="4000" aria-describedby="{{ $described('description') }}" @if($err('description')) aria-invalid="true" @endif>{{ $value('description') }}</textarea>
                            <p class="hint" id="description-hint">Shown above the products. Line breaks are kept. Up to 4,000 characters.</p>
                        </div>
                    </div>
                </section>
                <section data-page="products" class="panel" aria-labelledby="k-products" id="k-products-panel" data-step="Products">
                    <div class="panel__head"><h2 id="k-products" data-job-hide>Products</h2><span class="cat-note" data-picker-count>{{ count($products) }} {{ \Illuminate\Support\Str::plural('product', count($products)) }}</span></div>
                    <div class="panel__body" data-product-picker data-search-url="{{ route('sites.editor.products', $site->id) }}" data-max="{{ \App\Http\Requests\Catalogue\SiteCollectionRequest::MAX_PRODUCTS }}">
                        @if ($productErrors)<p class="error">{{ $productErrors[0] }}</p>@endif
                        <div class="cat-finder">
                            <label class="label" for="product-search">Add products</label>
                            <div class="cat-finder__search"><x-icon name="search" /><input class="input" type="search" id="product-search" placeholder="Search your products by name" autocomplete="off" data-picker-search aria-describedby="picker-status"></div>
                            <ul class="cat-results" data-picker-results aria-label="Matching products"></ul>
                            <p class="hint" id="picker-status" data-picker-status role="status" aria-live="polite">New products go to the end. Drafts can be added; they show once published.</p>
                        </div>
                        <ol class="cat-order" data-picker-list aria-label="Products in this collection, in shop order">
                            @foreach ($products as $product)
                                <li>
                                    @if ($product['thumb'])<img class="thumb" src="{{ $product['thumb'] }}" alt="" width="44" height="44">@else<span class="thumb thumb--empty" aria-hidden="true"></span>@endif
                                    <div><strong>{{ $product['name'] }}</strong><span class="cat-sub">{{ \App\Support\Money::format($product['price_minor']) }} · {{ $product['status'] === 'published' ? 'Published' : 'Draft' }}</span></div>
                                    <input type="hidden" name="products[]" value="{{ $product['id'] }}">
                                    <div class="cat-order__acts">
                                        <button class="cat-ib" type="button" data-move="-1" aria-label="Move {{ $product['name'] }} up" title="Move up"><x-catalogue-icon name="up" /></button>
                                        <button class="cat-ib" type="button" data-move="1" aria-label="Move {{ $product['name'] }} down" title="Move down"><x-catalogue-icon name="down" /></button>
                                        <button class="cat-ib cat-ib--bad" type="button" data-remove aria-label="Remove {{ $product['name'] }} from this collection" title="Remove"><x-icon name="close" /></button>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                        <p class="cat-order__empty">No products yet. Search above to add some.</p>
                        <template data-picker-item>
                            <li>
                                <img class="thumb" src="" alt="" width="44" height="44">
                                <div><strong></strong><span class="cat-sub"></span></div>
                                <input type="hidden" name="products[]" value="">
                                <div class="cat-order__acts">
                                    <button class="cat-ib" type="button" data-move="-1" data-aria="Move # up" title="Move up"><x-catalogue-icon name="up" /></button>
                                    <button class="cat-ib" type="button" data-move="1" data-aria="Move # down" title="Move down"><x-catalogue-icon name="down" /></button>
                                    <button class="cat-ib cat-ib--bad" type="button" data-remove data-aria="Remove # from this collection" title="Remove"><x-icon name="close" /></button>
                                </div>
                            </li>
                        </template>
                    </div>
                </section>
                <section data-page="search" class="panel" aria-labelledby="k-seo" data-step="Search engines (optional)">
                    <div class="panel__head" data-job-hide><h2 id="k-seo">Search engines</h2></div>
                    <div class="panel__body">
                        <p class="hint">How the page shows in Google. Leave empty to use the name and description.</p>
                        <div class="field">
                            <label class="label" for="seo_title">Page title</label>
                            @if ($err('seo_title'))<p class="error" id="seo_title-error">{{ $err('seo_title') }}</p>@endif
                            <input class="input" type="text" id="seo_title" name="seo_title" maxlength="70" value="{{ $value('seo_title') }}" placeholder="{{ ($value('name') ?: 'Collection').' · '.$site->store_name }}" aria-describedby="{{ $described('seo_title') }}" @if($err('seo_title')) aria-invalid="true" @endif>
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
            <div data-page="shown" class="form-split__side stack" data-step="Visibility and picture">
                <section class="panel" aria-labelledby="k-status">
                    <div class="panel__head" data-job-hide><h2 id="k-status">Visibility</h2></div>
                    <div class="panel__body">
                        <fieldset class="field fieldset" id="status">
                            <legend class="sr-only">Visibility</legend>
                            @if ($err('status'))<p class="error" id="status-error">{{ $err('status') }}</p>@endif
                            <div class="choice-grid">
                                <label class="choice choice--radio"><input type="radio" name="status" value="draft" @checked($status === 'draft')><span class="choice__title">Draft</span><span class="choice__text">Only your team can see it here.</span></label>
                                <label class="choice choice--radio"><input type="radio" name="status" value="published" @checked($status === 'published')><span class="choice__title">Published</span><span class="choice__text">Its page is open at /collections/{{ $value('slug') ?: 'its-address' }}.</span></label>
                            </div>
                        </fieldset>
                    </div>
                </section>
                <section class="panel" aria-labelledby="k-pic" id="k-pic-panel">
                    <div class="panel__head"><h2 id="k-pic">Picture</h2></div>
                    <div class="panel__body">
                        @if ($err('image_media_id') ?: $err('image_file'))<p class="error">{{ $err('image_media_id') ?: $err('image_file') }}</p>@endif
                        @include('sites.products-parts.media-field', ['field' => 'image_media_id', 'file' => 'image_file', 'labelId' => 'k-pic', 'value' => (int) $value('image_media_id', 0), 'media' => $form['media'], 'wide' => false, 'emptyText' => 'No picture', 'error' => $err('image_media_id') ?: $err('image_file')])
                        <p class="hint">On collection tiles and at the top of its page.</p>
                    </div>
                </section>
            </div>
        </div>
        <div class="savebar">
            <span class="state" data-save-state>{{ $errors->any() ? 'Not saved. Fix the fields above.' : ($editing ? 'All changes saved' : 'Not saved yet') }}</span>
            <div class="form-actions">
                <a class="btn btn--ghost" href="{{ route('sites.collections', $site->id) }}">Cancel</a>
                <button class="btn" type="submit">{{ $editing ? 'Save collection' : 'Add collection' }}</button>
            </div>
        </div>
    </form>

    @if ($editing)
        <form data-page="shown" class="cat-danger" method="POST" action="{{ route('sites.collections.destroy', [$site->id, $collection['id']]) }}"
              data-confirm="Its page stops working. Its products stay in your shop." data-confirm-danger data-confirm-title="Delete {{ $collection['name'] }}?" data-confirm-ok-label="Delete collection">
            @csrf
            @method('DELETE')
            <h2>Delete this collection</h2>
            <p>Its page and its place in menus stop working. The {{ count($found['products']) }} {{ \Illuminate\Support\Str::plural('product', count($found['products'])) }} stay in your shop.</p>
            <div class="form-actions" data-job-keep><button class="btn btn--danger" type="submit"><x-icon name="trash" />Delete collection</button></div>
        </form>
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
