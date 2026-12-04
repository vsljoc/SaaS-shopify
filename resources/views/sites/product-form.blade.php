@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'products'])

@section('title', ($editing ? $editing->name : 'Add product').' · '.$site->store_name)
@section('main_class', 'app-main--narrow')

@php
    // Design: design/pages/product-form.html, product-form--edit.html, product-form--error.html.
    $editing = $editing ?? null;
    $sitePublished = $sitePublished ?? false;
    $err = fn (string $field) => $errors->first($field);
    $described = fn (string $field, bool $hint = true) => trim(($hint ? $field.'-hint ' : '').($errors->has($field) ? $field.'-error' : ''));
    $status = old('status', $editing?->status ?? 'draft');
    $price = old('price', $editing ? number_format($editing->price_minor / 100, 2, '.', '') : '');
    // Raw column value: the tenant connection is closed by now, so the date cast cannot run.
    $updatedRaw = $editing?->getRawOriginal('updated_at');
    $updatedAt = $updatedRaw ? \Illuminate\Support\Carbon::parse($updatedRaw, 'UTC')->timezone(config('app.timezone')) : null;
    $labels = ['name' => 'Name', 'description' => 'Description', 'price' => 'Price', 'stock_quantity' => 'Stock', 'status' => 'Visibility', 'image' => 'Picture'];
@endphp

@section('content')
    <div class="page-head">
        <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('sites.products', $site->id) }}">Products</a><span aria-hidden="true">/</span><span aria-current="page">{{ $editing ? $editing->name : 'Add product' }}</span></nav>
        <div>
            <h1>{{ $editing ? $editing->name : 'Add product' }}</h1>
            <p>
                @if ($editing)
                    {{ $editing->status === 'published' ? 'Published' : 'Draft' }}@if ($updatedAt) · last updated {{ $updatedAt->format('j M') }} at {{ $updatedAt->format('H:i') }}@endif
                @else
                    Saved products start as drafts unless you choose Published.
                @endif
            </p>
        </div>
        @if ($editing && $editing->status === 'published' && $sitePublished)
            <div class="page-head__actions"><a class="btn btn--secondary" href="{{ $site->publicUrl('products/'.$editing->slug) }}" target="_blank" rel="noopener"><x-icon name="external" />View in shop<span class="sr-only"> (opens in a new tab)</span></a></div>
        @endif
    </div>

    @if ($errors->any())
        <div class="errors-summary page-flash" role="alert" tabindex="-1" id="error-summary">
            <p class="errors-summary__lead"><x-icon name="alert" /><strong>{{ $errors->count() }} {{ $errors->count() === 1 ? 'thing' : 'things' }} to fix before this product can be saved</strong></p>
            <ul>
                @foreach ($errors->keys() as $field)
                    <li><a href="#{{ $field }}">{{ ($labels[$field] ?? 'Field') }}: {{ $errors->first($field) }}</a></li>
                @endforeach
            </ul>
        </div>
    @endif

    <form class="form-split" method="POST" enctype="multipart/form-data" novalidate data-dirty-guard
          action="{{ $editing ? route('sites.products.update', [$site->id, $editing->id]) : route('sites.products.store', $site->id) }}">
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="form-split__main">
            <section class="panel" aria-labelledby="p-basics">
                <div class="panel__head"><h2 id="p-basics">Details</h2></div>
                <div class="panel__body">
                    <div class="field">
                        <label class="label" for="name">Name</label>
                        @if ($err('name'))<p class="error" id="name-error">{{ $err('name') }}</p>@endif
                        <input class="input" type="text" id="name" name="name" maxlength="160" required autocomplete="off" value="{{ old('name', $editing?->name) }}"
                               aria-describedby="{{ $described('name') }}" @if($err('name')) aria-invalid="true" @endif
                               @unless($editing) data-address-input="product" data-fallback="product-name" @endunless>
                        <p class="hint" id="name-hint">Every product needs its own name. Up to 160 characters.</p>
                    </div>
                    <div class="field">
                        <p class="label" id="address-label">Web address</p>
                        <p class="address-line" aria-labelledby="address-label" @unless($editing) aria-live="polite" @endunless><span class="muted">{{ $site->platform_host }}/products/</span><strong @unless($editing) data-address-out="product" @endunless>{{ $editing ? $editing->slug : (\Illuminate\Support\Str::slug((string) old('name')) ?: 'product-name') }}</strong></p>
                        <p class="hint">{{ $editing ? 'The address stays the same if you rename the product, so links people have shared keep working.' : "Made from the name when you save. It can't be changed later." }}</p>
                    </div>
                    <div class="field">
                        <label class="label" for="description">Description</label>
                        @if ($err('description'))<p class="error" id="description-error">{{ $err('description') }}</p>@endif
                        <textarea class="textarea" id="description" name="description" maxlength="4000" rows="7" required aria-describedby="{{ $described('description') }}" @if($err('description')) aria-invalid="true" @endif>{{ old('description', $editing?->description) }}</textarea>
                        <p class="hint" id="description-hint">Size, material, care. Line breaks are kept. Up to 4,000 characters.</p>
                    </div>
                </div>
            </section>
            <section class="panel" aria-labelledby="p-price">
                <div class="panel__head"><h2 id="p-price">Price and stock</h2></div>
                <div class="panel__body">
                    <div class="field-row">
                        <div class="field">
                            <label class="label" for="price">Price</label>
                            @if ($err('price'))<p class="error" id="price-error">{{ $err('price') }}</p>@endif
                            <div class="input-affix"><span class="affix" aria-hidden="true">₹</span><input class="input" type="text" id="price" name="price" inputmode="decimal" autocomplete="off" placeholder="1450.00" required value="{{ $price }}" aria-describedby="{{ $described('price') }}" @if($err('price')) aria-invalid="true" @endif></div>
                            <p class="hint" id="price-hint">In rupees, up to 2 decimal places. GST included.</p>
                        </div>
                        <div class="field">
                            <label class="label" for="stock_quantity">Stock</label>
                            @if ($err('stock_quantity'))<p class="error" id="stock_quantity-error">{{ $err('stock_quantity') }}</p>@endif
                            <input class="input" type="number" id="stock_quantity" name="stock_quantity" min="0" max="1000000" step="1" inputmode="numeric" required value="{{ old('stock_quantity', $editing?->stock_quantity ?? 0) }}" aria-describedby="{{ $described('stock_quantity') }}" @if($err('stock_quantity')) aria-invalid="true" @endif>
                            <p class="hint" id="stock_quantity-hint">Pieces ready to send. 0 shows as sold out.</p>
                        </div>
                    </div>
                </div>
            </section>
        </div>
        <div class="form-split__side">
            <section class="panel" aria-labelledby="p-vis">
                <div class="panel__head"><h2 id="p-vis">Visibility</h2></div>
                <div class="panel__body">
                    <fieldset class="field fieldset" id="status">
                        <legend class="sr-only">Visibility</legend>
                        @if ($err('status'))<p class="error" id="status-error">{{ $err('status') }}</p>@endif
                        <div class="choice-grid">
                            <label class="choice choice--radio"><input type="radio" name="status" value="draft" @checked($status === 'draft')><span class="choice__title">Draft</span><span class="choice__text">Only your team can see it here.</span></label>
                            <label class="choice choice--radio"><input type="radio" name="status" value="published" @checked($status === 'published')><span class="choice__title">Published</span><span class="choice__text">In your shop and its search.</span></label>
                        </div>
                    </fieldset>
                </div>
            </section>
            <section class="panel" aria-labelledby="p-pic">
                <div class="panel__head"><h2 id="p-pic">Picture</h2></div>
                <div class="panel__body">
                    <div class="field">
                        <label class="sr-only" for="image">{{ $editing?->image_path ? 'Replace the picture' : 'Product picture' }}</label>
                        @if ($err('image'))<p class="error" id="image-error">{{ $err('image') }}</p>@endif
                        @if ($editing?->image_path)
                            <img class="form-pic" src="{{ asset('storage/'.$editing->image_path) }}" alt="Current picture of {{ $editing->name }}" width="600" height="600">
                        @endif
                        <div class="upload{{ $err('image') ? ' upload--bad' : '' }}{{ $editing?->image_path ? ' upload--bare' : '' }}">
                            @unless ($editing?->image_path)
                                <span class="upload__thumb upload__thumb--empty" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="M20.5 16l-5-5-9 8.5"/></svg></span>
                            @endunless
                            <div class="upload__body">
                                <p class="upload__now">{{ $editing?->image_path ? 'Replace the picture' : ($errors->any() ? 'Choose the picture again' : 'No picture yet') }}</p>
                                <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp" aria-describedby="{{ $described('image') }}" @if($err('image')) aria-invalid="true" @endif>
                            </div>
                        </div>
                        <p class="hint" id="image-hint">Optional. JPG, PNG or WebP, up to 5 MB. Resized to fit 1,600 × 1,600 px.{{ $editing?->image_path ? ' Leave empty to keep the current picture.' : '' }}</p>
                    </div>
                    @if ($errors->any())
                        <p class="aside-note"><x-icon name="info" /><span>Pictures are not kept when a form comes back with errors. Choose the picture again before saving.</span></p>
                    @endif
                </div>
            </section>
        </div>
        <div class="form-split__foot">
            <a class="btn btn--ghost" href="{{ route('sites.products', $site->id) }}">Cancel</a>
            <button class="btn" type="submit">{{ $editing ? 'Update product' : 'Save product' }}</button>
        </div>
    </form>
@endsection
