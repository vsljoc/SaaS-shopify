@extends('layouts.app')

@section('title', 'Products')

@section('content')
<main class="min-h-screen bg-[#f5f6f4] px-4 py-10 text-[#172321] sm:px-6">
    <div class="mx-auto max-w-5xl">
        <a class="text-sm font-medium text-[#075b50] underline" href="{{ route('sites.design', ['tenantId' => $site->id]) }}">← Site design</a>
        <h1 class="mt-6 text-3xl font-semibold">Products for {{ $site->store_name }}</h1>
        <p class="mt-2 text-[#4b5a57]">Published products appear on the storefront. Checkout is not available yet.</p>
        @if (session('status')) <p role="status" class="mt-5 rounded-lg bg-green-100 p-4 text-green-900">{{ session('status') }}</p> @endif
        @if ($errors->any())<div role="alert" class="mt-5 rounded-lg bg-red-100 p-4 text-red-900"><p class="font-semibold">Please fix these fields:</p><ul class="mt-2 list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <div class="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <section class="rounded-xl bg-white p-6 shadow-sm">
                <h2 class="text-xl font-semibold">Catalogue</h2>
                @if ($products->isEmpty())<p class="mt-4 text-[#4b5a57]">No products yet. Add your first product using the form.</p>
                @else
                    <ul class="mt-5 divide-y divide-[#d7dfdc]">
                        @foreach ($products as $product)
                            <li class="flex flex-wrap justify-between gap-3 py-4"><div><h3 class="font-semibold">{{ $product->name }}</h3><p class="mt-1 text-sm text-[#4b5a57]">{{ $product->status === 'published' ? 'Published' : 'Draft' }} · {{ $product->stock_quantity }} in stock</p><a class="mt-1 inline-block text-sm font-medium text-[#075b50] underline" href="{{ route('sites.products.edit', ['tenantId' => $site->id, 'productId' => $product->id]) }}">Edit product</a></div><strong>₹{{ number_format($product->price_minor / 100, 2) }}</strong></li>
                        @endforeach
                    </ul>
                @endif
            </section>
            <form method="POST" enctype="multipart/form-data" action="{{ $editing ? route('sites.products.update', ['tenantId' => $site->id, 'productId' => $editing->id]) : route('sites.products.store', ['tenantId' => $site->id]) }}" class="h-fit rounded-xl bg-white p-6 shadow-sm">
                @csrf @if($editing) @method('PUT') @endif
                <h2 class="text-xl font-semibold">{{ $editing ? 'Edit product' : 'Add product' }}</h2>
                <div class="mt-5 space-y-4">
                    <label class="block"><span class="font-medium">Product image</span><span class="mt-1 block text-sm text-[#4b5a57]">JPG, PNG, or WebP, up to 5 MB.</span>@if($editing?->image_path)<img class="my-3 h-32 w-full rounded-lg object-cover" src="{{ asset('storage/'.$editing->image_path) }}" alt="Current image for {{ $editing->name }}">@endif<input class="mt-2 w-full rounded-md border border-[#6d7976] p-3" type="file" name="image" accept="image/jpeg,image/png,image/webp">@error('image')<span class="studio-error">{{ $message }}</span>@enderror</label>
                    <label class="block"><span class="font-medium">Name</span><input class="mt-1 w-full rounded-md border border-[#6d7976] p-3" name="name" maxlength="160" required value="{{ old('name', $editing?->name) }}"></label>
                    <label class="block"><span class="font-medium">Description</span><textarea class="mt-1 w-full rounded-md border border-[#6d7976] p-3" name="description" maxlength="4000" rows="4" required>{{ old('description', $editing?->description) }}</textarea></label>
                    <label class="block"><span class="font-medium">Price in INR</span><input class="mt-1 w-full rounded-md border border-[#6d7976] p-3" name="price" inputmode="decimal" placeholder="499.00" required value="{{ old('price', $editing ? number_format($editing->price_minor / 100, 2, '.', '') : '') }}"></label>
                    <label class="block"><span class="font-medium">Stock quantity</span><input class="mt-1 w-full rounded-md border border-[#6d7976] p-3" type="number" min="0" max="1000000" name="stock_quantity" required value="{{ old('stock_quantity', $editing?->stock_quantity ?? '0') }}"></label>
                    <label class="block"><span class="font-medium">Visibility</span><select class="mt-1 w-full rounded-md border border-[#6d7976] p-3" name="status"><option value="draft" {{ old('status', $editing?->status) === 'draft' ? 'selected' : '' }}>Draft</option><option value="published" {{ old('status', $editing?->status) === 'published' ? 'selected' : '' }}>Published</option></select></label>
                </div>
                <button class="mt-6 min-h-11 rounded-md bg-[#075b50] px-5 py-2 font-semibold text-white" type="submit">{{ $editing ? 'Update product' : 'Save product' }}</button>
                @if($editing)<a class="mt-3 inline-block text-sm text-[#075b50] underline" href="{{ route('sites.products', ['tenantId' => $site->id]) }}">Cancel editing</a>@endif
            </form>
        </div>
    </div>
</main>
@endsection
