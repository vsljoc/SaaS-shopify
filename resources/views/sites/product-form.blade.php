@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'products'])

@php
    // Design: design/pages/catalogue-product-form.html and catalogue-product-form--new.html.
    // $editing: formData()['product'] (array) or null; $form: formData(); $state: ProductFormState::build().
    $editing = $editing ?? null;
    $sitePublished = $sitePublished ?? false;
    $state = \App\Support\ProductFormState::build($editing, $form['media'], session()->hasOldInput() ? session()->getOldInput() : null);
    $err = fn (string $field) => $errors->first($field);
    $described = fn (string $field, bool $hint = true) => trim(($hint ? $field.'-hint ' : '').($errors->has($field) ? $field.'-error' : ''));
    $updatedAt = $editing && $editing['updated_at'] ? \Illuminate\Support\Carbon::parse($editing['updated_at'])->local() : null;
    $labels = ['name' => 'Name', 'short_description' => 'Short description', 'description' => 'Description', 'price' => 'Price', 'compare_at' => 'MRP',
        'stock_quantity' => 'Stock', 'sku' => 'SKU', 'status' => 'Visibility', 'options' => 'Options', 'variants' => 'Variants', 'images' => 'Pictures',
        'new_images' => 'Pictures', 'file' => 'Pictures', 'details' => 'Product details', 'tag_list' => 'Tags', 'categories' => 'Categories', 'primary_category' => 'Categories',
        'collections' => 'Collections', 'seo_title' => 'Page title', 'seo_description' => 'Search description'];
    $labelFor = function (string $key) use ($labels): string {
        $base = explode('.', $key)[0];
        return $labels[$base] ?? 'Field';
    };
    $anchorFor = function (string $key): string {
        $parts = explode('.', $key);
        return match ($parts[0]) {
            'options' => isset($parts[1]) ? 'option-'.$parts[1].'-name' : 'p-options',
            'variants' => 'variants-title',
            'images', 'new_images', 'file' => 'p-pics',
            'details' => 'p-details',
            'tag_list' => 'tags',
            'categories', 'primary_category' => 'p-cats',
            'collections' => 'p-cols',
            'status' => 'status',
            default => $parts[0],
        };
    };
    $priceHint = $state['price'] !== '' && preg_match(\App\Support\Rupees::PATTERN, $state['price']) === 1
        ? mb_substr(\App\Support\Money::format(\App\Support\Rupees::toMinor($state['price'])), 1) : '';
    $optionError = function (int $o) use ($errors): ?string {
        foreach ($errors->getMessages() as $key => $messages) {
            if (str_starts_with($key, 'options.'.$o.'.')) {
                return $messages[0];
            }
        }
        return null;
    };
    $onSale = collect($state['variants'])->where('active', true);
    $variantStock = $onSale->sum(fn ($v) => (int) $v['stock']);
    $soldOut = $onSale->filter(fn ($v) => (int) $v['stock'] === 0)->count();
    $title = $editing ? $editing['name'] : 'Add product';
@endphp

@section('title', $title.' · '.$site->store_name)

@section('content')
    <div class="page-head">
        <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('sites.products', $site->id) }}">Products</a><span aria-hidden="true">/</span><span aria-current="page">{{ $title }}</span></nav>
        <div>
            <h1>{{ $title }}</h1>
            <p>
                @if ($editing)
                    {{ $editing['status'] === 'published' ? 'Published' : 'Draft' }} · {{ count($editing['variants']) }} {{ \Illuminate\Support\Str::plural('variant', count($editing['variants'])) }} · {{ number_format($editing['stock_quantity']) }} in stock @if ($updatedAt) · last updated {{ $updatedAt->format('j M') }} at {{ $updatedAt->format('H:i') }}@endif
                @else
                    Saved products start as drafts unless you choose Published.
                @endif
            </p>
        </div>
        @if ($editing && $editing['status'] === 'published' && $sitePublished)
            <div class="page-head__actions"><a class="btn btn--secondary" href="{{ $site->publicUrl('products/'.$editing['slug']) }}" target="_blank" rel="noopener"><x-icon name="external" />View in shop<span class="sr-only"> (opens in a new tab)</span></a></div>
        @endif
    </div>

    @if ($errors->any())
        <div class="errors-summary page-flash" role="alert" tabindex="-1" id="error-summary">
            <p class="errors-summary__lead"><x-icon name="alert" /><strong>{{ $errors->count() }} {{ $errors->count() === 1 ? 'thing' : 'things' }} to fix before this product can be saved</strong></p>
            <ul>
                @foreach ($errors->getMessages() as $key => $messages)
                    <li><a href="#{{ $anchorFor($key) }}">{{ $labelFor($key) }}: {{ $messages[0] }}</a></li>
                @endforeach
            </ul>
            @if (old('images') === null && $errors->has('new_images.*'))<p class="errors-summary__note">Pictures you chose to upload are not kept when the form comes back. Choose them again.</p>@endif
        </div>
    @endif

    <x-pages :of="['basics' => 'Name and description', 'pictures' => 'Pictures', 'price' => 'Price', 'stock' => 'Stock and variants', 'details' => 'Details and search', 'shown' => 'Where it shows']" />
    <form class="cat-form" method="POST" enctype="multipart/form-data" novalidate data-dirty-guard
          data-job-page="{{ $editing ? $editing['name'] : 'Add a product' }}" data-job-note="{{ $editing ? ($editing['status'] === 'published' ? 'Published: changes show in your shop at once' : 'Draft: only your team sees it') : 'Nothing shows in your shop until you publish it' }}" @if ($editing) data-job-edit @else data-then="It joins your products|Published products show in your shop at once, drafts stay private" @endif
          action="{{ $editing ? route('sites.products.update', [$site->id, $editing['id']]) : route('sites.products.store', $site->id) }}">
        @csrf
        @if ($editing) @method('PUT') @endif
        <input type="hidden" name="gallery_sent" value="1"><input type="hidden" name="options_sent" value="1"><input type="hidden" name="details_sent" value="1"><input type="hidden" name="organisation_sent" value="1"><input type="hidden" name="featured_sent" value="1">
        <x-needs :items="$room ?? []" />
        <div class="form-split">
            <div class="form-split__main">
                <section data-page="basics" class="panel" aria-labelledby="p-basics" data-step="Name and description">
                    <div class="panel__head" data-job-hide><h2 id="p-basics">Basics</h2></div>
                    <div class="panel__body">
                        <div class="field">
                            <label class="label" for="name">Name</label>
                            @if ($err('name'))<p class="error" id="name-error">{{ $err('name') }}</p>@endif
                            <input class="input" type="text" id="name" name="name" maxlength="160" required data-miss="What is the product called?" autocomplete="off" value="{{ $state['name'] }}"
                                   aria-describedby="{{ $described('name') }}" @if($err('name')) aria-invalid="true" @endif
                                   @unless($editing) data-address-input="product" data-fallback="product-name" @endunless>
                            <p class="hint" id="name-hint">Every product needs its own name. Up to 160 characters.</p>
                        </div>
                        <div class="field">
                            <p class="label" id="address-label">Web address</p>
                            <p class="address-line" aria-labelledby="address-label" @unless($editing) aria-live="polite" @endunless><span class="muted">{{ $site->platform_host }}/products/</span><strong @unless($editing) data-address-out="product" @endunless>{{ $editing ? $editing['slug'] : (\Illuminate\Support\Str::slug($state['name']) ?: 'product-name') }}</strong></p>
                            <p class="hint">{{ $editing ? 'The address stays the same if you rename the product, so links people have shared keep working.' : "Made from the name when you save. It can't be changed later." }}</p>
                        </div>
                        <div class="field">
                            <label class="label" for="short_description">Short description <span class="opt">(optional)</span></label>
                            @if ($err('short_description'))<p class="error" id="short_description-error">{{ $err('short_description') }}</p>@endif
                            <textarea class="textarea cat-textarea--short" id="short_description" name="short_description" rows="2" maxlength="300" aria-describedby="{{ $described('short_description') }}" @if($err('short_description')) aria-invalid="true" @endif>{{ $state['short_description'] }}</textarea>
                            <p class="hint" id="short_description-hint">One or two lines under the name on its page and in search results. Up to 300 characters.</p>
                        </div>
                        <div class="field">
                            <label class="label" for="description">Description</label>
                            @if ($err('description'))<p class="error" id="description-error">{{ $err('description') }}</p>@endif
                            <textarea class="textarea" id="description" name="description" rows="6" maxlength="4000" required data-miss="Say in a few words what it is" aria-describedby="{{ $described('description') }}" @if($err('description')) aria-invalid="true" @endif>{{ $state['description'] }}</textarea>
                            <p class="hint" id="description-hint">The full story: how it is made, size, feel. Line breaks are kept. Up to 4,000 characters.</p>
                        </div>
                    </div>
                </section>

                <section data-page="pictures" class="panel" aria-labelledby="p-pics" id="p-pics-panel" data-step="Pictures">
                    <div class="panel__head" data-job-hide><h2 id="p-pics">Pictures</h2><span class="cat-note">{{ count($state['images']) }} of {{ \App\Http\Requests\SiteProductRequest::MAX_IMAGES }}</span></div>
                    <div class="panel__body">
                        <p class="hint">The first picture is the main one in your shop and in cart. Use the arrows to change the order. A short description of each helps people using screen readers.</p>
                        @foreach (['images', 'new_images'] as $field)
                            @foreach ($errors->getMessages() as $key => $messages)
                                @if (str_starts_with($key, $field))<p class="error">{{ $messages[0] }}</p>@endif
                            @endforeach
                        @endforeach
                        <ul class="cat-gallery" data-gallery data-max="{{ \App\Http\Requests\SiteProductRequest::MAX_IMAGES }}" data-upload-url="{{ route('sites.media.store', $site->id) }}" aria-label="Pictures, in shop order">
                            @foreach ($state['images'] as $i => $image)
                                @include('sites.products-parts.gallery-item', ['i' => $i, 'image' => $image])
                            @endforeach
                        </ul>
                        <div class="cat-gallery__empty">
                            <strong>No pictures yet</strong>
                            <span>Upload pictures or choose them from your media library. Square pictures, 1,600 px or larger, look best.</span>
                            @if ($editing && $editing['image_path'] && $state['images'] === [])
                                <span>Until you add some, your shop shows the product's earlier picture.</span>
                            @endif
                        </div>
                        <template data-gallery-item>@include('sites.products-parts.gallery-item', ['i' => '#', 'image' => null])</template>
                        <div class="cat-gallery__actions">
                            <label class="btn btn--secondary btn--sm cat-upload"><x-icon name="upload" />Upload pictures<input type="file" name="new_images[]" multiple accept="image/jpeg,image/png,image/webp" data-gallery-upload aria-describedby="pics-hint"></label>
                            <button class="btn btn--secondary btn--sm" type="button" data-library-open><x-catalogue-icon name="library" />Choose from library</button>
                            <span class="cat-gallery__status" data-gallery-status role="status" aria-live="polite"></span>
                        </div>
                        <p class="hint" id="pics-hint">JPG, PNG or WebP, up to 8 MB each. Up to {{ \App\Http\Requests\SiteProductRequest::MAX_IMAGES }} pictures.</p>
                    </div>
                </section>

                <section data-page="price" class="panel" aria-labelledby="p-price" data-step="Price">
                    <div class="panel__head" data-job-hide><h2 id="p-price">Pricing</h2></div>
                    <div class="panel__body">
                        <div class="field-row">
                            <div class="field">
                                <label class="label" for="price">Price</label>
                                @if ($err('price'))<p class="error" id="price-error">{{ $err('price') }}</p>@endif
                                <div class="input-affix"><span class="affix" aria-hidden="true">₹</span><input class="input" type="text" id="price" name="price" inputmode="decimal" autocomplete="off" placeholder="1450" required pattern="(?:(?:₹|[Rr][Ss]\.?|[Ii][Nn][Rr])\s*)?(?:0|[1-9][0-9]{0,6}|[1-9][0-9]{0,2}(?:,[0-9]{2,3})+)(?:\.[0-9]{1,2})?" data-miss="What does it cost?" data-wrong="Write rupees, like 1450 or 1,450.50" value="{{ $state['price'] }}" aria-describedby="{{ $described('price') }}" @if($err('price')) aria-invalid="true" @endif></div>
                                <p class="hint" id="price-hint">What shoppers pay, in rupees. GST included.</p>
                            </div>
                            <div class="field">
                                <label class="label" for="compare_at">MRP <span class="opt">(optional)</span></label>
                                @if ($err('compare_at'))<p class="error" id="compare_at-error">{{ $err('compare_at') }}</p>@endif
                                <div class="input-affix"><span class="affix" aria-hidden="true">₹</span><input class="input" type="text" id="compare_at" name="compare_at" pattern="(?:(?:₹|[Rr][Ss]\.?|[Ii][Nn][Rr])\s*)?(?:0|[1-9][0-9]{0,6}|[1-9][0-9]{0,2}(?:,[0-9]{2,3})+)(?:\.[0-9]{1,2})?" data-after="price" data-wrong="The MRP has to be more than the price. Leave it empty if there is none" inputmode="decimal" autocomplete="off" value="{{ $state['compare_at'] }}" aria-describedby="{{ $described('compare_at') }}" @if($err('compare_at')) aria-invalid="true" @endif></div>
                                <p class="hint" id="compare_at-hint">Shown struck through beside the price, with the discount.</p>
                            </div>
                        </div>
                        <p class="cat-readout" data-price-readout data-price="price" data-mrp="compare_at" aria-live="polite"><span>MRP and discount show here.</span></p>
                    </div>
                </section>

                <section data-page="stock" class="panel" aria-labelledby="p-options" data-step="Stock and variants">
                    <div class="panel__head" data-job-hide><h2 id="p-options">Options and variants</h2></div>
                    <div class="panel__body">
                        <p class="hint">Add options like Colour or Size, up to 3. Every combination of their values is a variant with its own SKU, stock, price and picture. Clear a value to remove it.</p>
                        @if ($err('options'))<p class="error">{{ $err('options') }}</p>@endif
                        <div class="cat-options" data-options>
                            @foreach ($state['options'] as $o => $option)
                                @include('sites.products-parts.option', ['o' => $o, 'option' => $option, 'new' => false, 'error' => $optionError($o)])
                            @endforeach
                            @if (count($state['options']) < \App\Models\Tenant\SiteProductOption::MAX_OPTIONS)
                                @include('sites.products-parts.option', ['o' => count($state['options']), 'option' => ['name' => '', 'swatches' => false, 'values' => []], 'new' => true, 'error' => null])
                            @endif
                        </div>
                        <datalist id="option-names"><option value="Colour"><option value="Size"><option value="Length"><option value="Fabric"><option value="Pattern"></datalist>
                        <template data-option>@include('sites.products-parts.option', ['o' => 0, 'option' => ['name' => '', 'swatches' => false, 'values' => []], 'new' => true, 'error' => null])</template>
                        <template data-option-value>@include('sites.products-parts.value-row', ['o' => 0, 'v' => 0, 'label' => '', 'swatch' => '', 'new' => true])</template>

                        <div class="field-row cat-single" data-single data-variant-id="" @if($state['has_options']) hidden @endif>
                            <div class="field">
                                <label class="label" for="stock_quantity">Stock</label>
                                @if ($err('stock_quantity'))<p class="error" id="stock_quantity-error">{{ $err('stock_quantity') }}</p>@endif
                                <input class="input" type="number" id="stock_quantity" name="stock_quantity" min="0" max="1000000" step="1" required data-miss="Write 0 if none are ready" data-warn-under="1" data-warn="With 0 pieces it shows as sold out." inputmode="numeric" value="{{ $state['stock'] }}" data-single-stock aria-describedby="{{ $described('stock_quantity') }}" @if($err('stock_quantity')) aria-invalid="true" @endif>
                                <input type="hidden" name="stock_was" value="{{ $state['stock_was'] }}">
                                <p class="hint" id="stock_quantity-hint">Pieces ready to send. 0 shows as sold out.</p>
                            </div>
                            <div class="field">
                                <label class="label" for="sku">SKU <span class="opt">(optional)</span></label>
                                @if ($err('sku'))<p class="error" id="sku-error">{{ $err('sku') }}</p>@endif
                                <input class="input" type="text" id="sku" name="sku" maxlength="64" pattern="[A-Za-z0-9][A-Za-z0-9._\/\-]*" data-wrong="Letters, numbers, hyphens, dots or slashes, like VAR-CHN-01" autocomplete="off" spellcheck="false" value="{{ $state['sku'] }}" data-single-sku aria-describedby="{{ $described('sku') }}" @if($err('sku')) aria-invalid="true" @endif>
                                <p class="hint" id="sku-hint">Your own code for it, unique in your shop. Saved in capitals.</p>
                            </div>
                        </div>

                        <div class="cat-variants" data-variants data-price="price" @unless($state['has_options']) hidden @endunless>
                            <div class="cat-variants__head">
                                <h3 id="variants-title">Variants</h3>
                                <p class="cat-totals" data-variant-totals aria-live="polite"><span><b>{{ count($state['variants']) }}</b> variants, <b>{{ $onSale->count() }}</b> on sale</span><span><b>{{ number_format($variantStock) }} {{ $variantStock === 1 ? 'piece' : 'pieces' }}</b> in stock across variants on sale</span>@if ($soldOut > 0)<span class="cat-out">{{ $soldOut }} sold out</span>@endif</p>
                            </div>
                            <p class="alert alert--warn" data-variants-warning hidden></p>
                            <table class="table cat-vtable" aria-labelledby="variants-title">
                                <thead><tr><th scope="col">Variant</th><th scope="col">SKU</th><th scope="col">Price</th><th scope="col">Stock</th><th scope="col">Picture</th><th scope="col" class="c-on">On sale</th></tr></thead>
                                <tbody data-variant-rows>
                                    @foreach ($state['variants'] as $i => $row)
                                        @include('sites.products-parts.variant-row', ['i' => $i, 'row' => $row, 'images' => $state['images'], 'priceHint' => $priceHint])
                                    @endforeach
                                </tbody>
                            </table>
                            <template data-variant-row>@include('sites.products-parts.variant-row', ['i' => '#', 'row' => null, 'images' => [], 'priceHint' => ''])</template>
                            <p class="hint">Leave a price empty to use the product price. Stock changes are applied to the stock as it is when you save, so orders placed meanwhile still count.</p>
                        </div>
                    </div>
                </section>

                <div data-page="details" class="stack" data-step="Details and search engines (optional)">
                <section class="panel" aria-labelledby="p-details">
                    <div class="panel__head"><h2 id="p-details">Product details</h2><span class="cat-note">Up to {{ \App\Http\Requests\SiteProductRequest::MAX_DETAILS }} rows</span></div>
                    <div class="panel__body">
                        <p class="hint">A table on the product page, like Fabric, Weave, Length and Care.</p>
                        @if ($err('details'))<p class="error">{{ $err('details') }}</p>@endif
                        <div class="cat-rows__head" aria-hidden="true"><span>Label</span><span>Value</span><span></span></div>
                        <ul class="cat-rows" data-rows data-max="{{ \App\Http\Requests\SiteProductRequest::MAX_DETAILS }}">
                            @foreach ($state['details'] as $i => $row)
                                @include('sites.products-parts.detail-row', ['i' => $i, 'label' => $row['label'], 'value' => $row['value'], 'new' => false])
                            @endforeach
                            @if (count($state['details']) < \App\Http\Requests\SiteProductRequest::MAX_DETAILS)
                                @include('sites.products-parts.detail-row', ['i' => count($state['details']), 'label' => '', 'value' => '', 'new' => true])
                            @endif
                        </ul>
                        <template data-row>@include('sites.products-parts.detail-row', ['i' => '#', 'label' => '', 'value' => '', 'new' => true])</template>
                    </div>
                </section>

                <section class="panel" aria-labelledby="p-seo">
                    <div class="panel__head"><h2 id="p-seo">Search engines</h2></div>
                    <div class="panel__body">
                        <p class="hint">How the page shows in Google. Leave empty to use the name and short description.</p>
                        <div class="field">
                            <label class="label" for="seo_title">Page title</label>
                            @if ($err('seo_title'))<p class="error" id="seo_title-error">{{ $err('seo_title') }}</p>@endif
                            <input class="input" type="text" id="seo_title" name="seo_title" maxlength="70" value="{{ $state['seo_title'] }}" placeholder="{{ ($state['name'] ?: 'Product name').' · '.$site->store_name }}" aria-describedby="{{ $described('seo_title') }}" @if($err('seo_title')) aria-invalid="true" @endif>
                            <p class="hint" id="seo_title-hint">Up to 70 characters.</p>
                        </div>
                        <div class="field">
                            <label class="label" for="seo_description">Description</label>
                            @if ($err('seo_description'))<p class="error" id="seo_description-error">{{ $err('seo_description') }}</p>@endif
                            <textarea class="textarea" id="seo_description" name="seo_description" rows="2" maxlength="160" placeholder="{{ $state['short_description'] }}" aria-describedby="{{ $described('seo_description') }}" @if($err('seo_description')) aria-invalid="true" @endif>{{ $state['seo_description'] }}</textarea>
                            <p class="hint" id="seo_description-hint">Up to 160 characters.</p>
                        </div>
                    </div>
                </section>
                </div>
            </div>

            <div data-page="shown" class="form-split__side stack" data-step="Where it shows">
                <section class="panel" aria-labelledby="p-status">
                    <div class="panel__head"><h2 id="p-status">Visibility</h2></div>
                    <div class="panel__body">
                        <fieldset class="field fieldset" id="status">
                            <legend class="sr-only">Visibility</legend>
                            @if ($err('status'))<p class="error" id="status-error">{{ $err('status') }}</p>@endif
                            <div class="choice-grid">
                                <label class="choice choice--radio"><input type="radio" name="status" value="draft" @checked($state['status'] === 'draft')><span class="choice__title">Draft</span><span class="choice__text">Only your team can see it here.</span></label>
                                <label class="choice choice--radio"><input type="radio" name="status" value="published" @checked($state['status'] === 'published')><span class="choice__title">Published</span><span class="choice__text">In your shop, its categories and search.</span></label>
                            </div>
                        </fieldset>
                        <div class="switch-row switches">
                            <div><label class="label" for="featured">Featured</label><p class="hint" id="featured-hint">Comes first when shoppers sort by featured.</p></div>
                            <span class="switch"><input type="hidden" name="featured" value="0"><input type="checkbox" id="featured" name="featured" value="1" @checked($state['featured']) aria-describedby="featured-hint"><span></span></span>
                        </div>
                        <div class="field">
                            <label class="label" for="weight_grams">Shipping weight <span class="label__opt">(grams, optional)</span></label>
                            <p class="hint" id="weight-hint">Packed weight, for shipping charged by weight. Products without one count as 500 g.</p>
                            <input class="input" id="weight_grams" name="weight_grams" type="number" inputmode="numeric" min="1" max="100000" value="{{ $state['weight_grams'] }}" aria-describedby="weight-hint"@error('weight_grams') aria-invalid="true"@enderror>
                            @error('weight_grams')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <div class="field-row">
                            <div class="field"><label class="label" for="tax_rate">GST rate</label><select class="select" id="tax_rate" name="tax_rate"><option value="">The store’s usual rate</option>@foreach (\App\Support\Gst::RATES as $rate)<option value="{{ $rate }}" @selected($state['tax_rate'] === (string) $rate)>{{ \App\Support\Gst::percent($rate) }}</option>@endforeach</select>@error('tax_rate')<p class="error">{{ $message }}</p>@enderror</div>
                            <div class="field"><label class="label" for="hsn_code">HSN code <span class="label__opt">(optional)</span></label><input class="input" id="hsn_code" name="hsn_code" inputmode="numeric" maxlength="8" value="{{ $state['hsn_code'] }}">@error('hsn_code')<p class="error">{{ $message }}</p>@enderror</div>
                        </div>
                        <p class="hint">Counts once GST is on under Business details.</p>
                    </div>
                </section>

                <section class="panel" aria-labelledby="p-cats">
                    <div class="panel__head"><h2 id="p-cats">Categories</h2><span class="cat-note" data-cat-count>{{ count($state['categories']) === 0 ? 'None chosen' : count($state['categories']).' chosen' }}</span></div>
                    <div class="panel__body">
                        @if ($form['tree'] === [])
                            <p class="cat-empty-note">No categories yet. @tool('categories') <a href="{{ route('sites.categories.create', $site->id) }}">Add categories</a> to group products in your menu. @endtool </p>
                        @else
                            <p class="hint">Tick each category it belongs in. The primary one gives its breadcrumb in your shop.</p>
                            @foreach (['categories', 'primary_category'] as $field)
                                @foreach ($errors->getMessages() as $key => $messages)
                                    @if (str_starts_with($key, $field))<p class="error">{{ $messages[0] }}</p>@endif
                                @endforeach
                            @endforeach
                            <fieldset class="fieldset" data-cat-pick>
                                <legend class="sr-only">Categories</legend>
                                <div class="cat-pick-scroll"><ul class="cat-pick">
                                    @foreach ($form['tree'] as $category)
                                        <li data-depth="{{ $category['depth'] }}">
                                            <label class="check"><input type="checkbox" name="categories[]" value="{{ $category['id'] }}" @checked(in_array($category['id'], $state['categories'], true))><span>{{ $category['name'] }}</span></label>
                                            <label class="cat-primary"><input type="radio" name="primary_category" value="{{ $category['id'] }}" @checked($state['primary_category'] === $category['id']) aria-label="Make {{ $category['name'] }} the primary category">Primary</label>
                                        </li>
                                    @endforeach
                                </ul></div>
                            </fieldset>
                        @endif
                    </div>
                </section>

                <section class="panel" aria-labelledby="p-cols">
                    <div class="panel__head"><h2 id="p-cols">Collections</h2></div>
                    <div class="panel__body">
                        @if ($form['collections'] === [])
                            <p class="cat-empty-note">No collections yet. @tool('collections') <a href="{{ route('sites.collections.create', $site->id) }}">Make one</a> for sets like New arrivals. @endtool </p>
                        @else
                            @if ($err('collections'))<p class="error">{{ $err('collections') }}</p>@endif
                            <ul class="cat-pick">
                                @foreach ($form['collections'] as $collection)
                                    <li><label class="check"><input type="checkbox" name="collections[]" value="{{ $collection['id'] }}" @checked(in_array($collection['id'], $state['collections'], true))><span>{{ $collection['name'] }}</span></label><span class="cat-note">{{ $collection['status'] === 'published' ? 'Published' : 'Draft' }}</span></li>
                                @endforeach
                            </ul>
                            <p class="hint">Added to the end of each collection. Change the order on the collection's page.</p>
                        @endif
                    </div>
                </section>

                <section class="panel" aria-labelledby="p-tags">
                    <div class="panel__head"><h2 id="p-tags">Tags</h2></div>
                    <div class="panel__body">
                        <div class="field">
                            <label class="sr-only" for="tags">Tags</label>
                            @foreach ($errors->getMessages() as $key => $messages)
                                @if (str_starts_with($key, 'tag_list'))<p class="error" id="tags-error">{{ $messages[0] }}</p>@break @endif
                            @endforeach
                            <input class="input" type="text" id="tags" name="tags" value="{{ $state['tags'] }}" autocomplete="off" data-tags="tags-out" aria-describedby="tags-hint">
                            <div class="cat-tagline" id="tags-out" aria-hidden="true"></div>
                            <p class="hint" id="tags-hint">Separate with commas. Up to 20, saved in lowercase. Your shop's search matches them.</p>
                        </div>
                    </div>
                </section>
            </div>
        </div>
        <div class="savebar">
            <span class="state" data-save-state>{{ $errors->any() ? 'Not saved. Fix the fields above.' : ($editing ? 'All changes saved' : 'Not saved yet') }}</span>
            <div class="form-actions">
                <a class="btn btn--ghost" href="{{ route('sites.products', $site->id) }}">Cancel</a>
                <button class="btn" type="submit">{{ $editing ? 'Update product' : 'Save product' }}</button>
            </div>
        </div>
    </form>

    @if ($editing)
        <form data-page="shown" class="cat-danger" method="POST" action="{{ route('sites.products.destroy', [$site->id, $editing['id']]) }}"
              data-confirm="It can’t be brought back. Its page stops working and it leaves every cart. Orders that include it stay as they are." data-confirm-danger data-confirm-title="Delete {{ $editing['name'] }}?" data-confirm-ok-label="Delete product">
            @csrf
            @method('DELETE')
            <h2>Delete this product</h2>
            <p>Its page, stock and reviews go away for good. To take it out of your shop and keep it, set it to Draft instead.</p>
            <div class="form-actions" data-job-keep><button class="btn btn--danger" type="submit"><x-icon name="trash" />Delete product</button></div>
        </form>
    @endif
    @include('sites.products-parts.library')
    @include('sites.products-parts.script')
@endsection

@if ($errors->any())
    @push('scripts')
        <script>document.getElementById('error-summary')?.focus();</script>
    @endpush
@endif
