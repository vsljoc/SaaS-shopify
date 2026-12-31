@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'categories'])

@section('title', 'Categories · '.$site->store_name)

@php
    // Design: design/pages/catalogue-categories.html. $tree from SiteCategoryRepository::tree().
    $roots = collect($tree)->where('depth', 0)->count();
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Categories</h1>
            <p>Shoppers browse your shop by these. Categories in the menu appear in your header, with their sub-categories opening beneath them.</p>
        </div>
        @if ($tree !== [])
            <div class="page-head__actions"><a class="btn" href="{{ route('sites.categories.create', $site->id) }}" data-job-link="Add a category"><x-icon name="plus" />Add category</a></div>
        @endif
    </div>
    @error('category')
        <div class="alert alert--bad page-flash" role="alert"><x-icon name="alert" /><span>{{ $message }}</span></div>
    @enderror

    @if ($tree === [])
        <div class="empty empty--row">
            <h2>Group your products into categories</h2>
            <p>Start with a few broad ones, like Sarees and Home, then add sub-categories under them. Shoppers find them in your menu and on category pages with filters.</p>
            <a class="btn" href="{{ route('sites.categories.create', $site->id) }}" data-job-link="Add a category"><x-icon name="plus" />Add category</a>
        </div>
    @else
        <div class="toolbar">
            <p class="count-line"><span class="num">{{ count($tree) }}</span> {{ \Illuminate\Support\Str::plural('category', count($tree)) }}, <span class="num">{{ $roots }}</span> at the top level · product counts include sub-categories</p>
        </div>
        <div class="catalog-wrap">
            <table class="table cat-tree">
                <caption class="sr-only">Categories of {{ $site->store_name }} in menu order, sub-categories under their parent</caption>
                <thead><tr><th scope="col">Category</th><th scope="col" class="r">Products</th><th scope="col">Shown</th><th scope="col" class="r"><span class="sr-only">Order and actions</span></th></tr></thead>
                <tbody>
                    @foreach ($tree as $category)
                        <tr id="cat-{{ $category['id'] }}" data-depth="{{ $category['depth'] }}" @if($category['depth'] === 0) class="cat-row--root" @endif>
                            <td class="c-name"><div class="cat-name" data-depth="{{ $category['depth'] }}">
                                @if ($category['thumb'])
                                    <img class="thumb" src="{{ $category['thumb'] }}" alt="" width="40" height="40" loading="lazy">
                                @else
                                    <span class="thumb thumb--empty" aria-hidden="true"><x-catalogue-icon name="image" /></span>
                                @endif
                                <div>
                                    <a class="row-link" href="{{ route('sites.categories.edit', [$site->id, $category['id']]) }}" data-job-link="{{ $category['name'] }}">{{ $category['name'] }}</a>
                                    <span class="cat-sub">/shop/{{ $category['path'] }}@if ($category['tagline'] !== '') · {{ $category['tagline'] }}@endif</span>
                                </div>
                            </div></td>
                            <td class="c-count r">@if ($category['products'] === 0)<span class="cat-dash">0 products</span>@else{{ $category['products'] }} {{ \Illuminate\Support\Str::plural('product', $category['products']) }}@endif</td>
                            <td class="c-flags"><div class="cat-flags">
                                @if (! $category['visible'])
                                    <span class="badge badge--warn">Hidden</span>
                                @elseif ($category['show_in_menu'])
                                    <span class="badge">In menu</span>
                                @else
                                    <span class="badge badge--plain">Not in menu</span>
                                @endif
                                @if ($category['featured'])<span class="badge badge--info">Featured</span>@endif
                            </div></td>
                            <td class="c-act"><div class="cat-acts">
                                <form class="cat-inline-form" method="POST" action="{{ route('sites.categories.move', [$site->id, $category['id']]) }}">@csrf<input type="hidden" name="direction" value="up"><button class="cat-ib" type="submit" data-no-pending aria-label="Move {{ $category['name'] }} up" title="Move up" @disabled($category['first'])><x-catalogue-icon name="up" /></button></form>
                                <form class="cat-inline-form" method="POST" action="{{ route('sites.categories.move', [$site->id, $category['id']]) }}">@csrf<input type="hidden" name="direction" value="down"><button class="cat-ib" type="submit" data-no-pending aria-label="Move {{ $category['name'] }} down" title="Move down" @disabled($category['last'])><x-catalogue-icon name="down" /></button></form>
                                <span class="cat-sep" aria-hidden="true"></span>
                                @if ($category['depth'] < \App\Models\Tenant\SiteCategory::MAX_DEPTH)
                                    <a class="cat-ib" href="{{ route('sites.categories.create', ['tenantId' => $site->id, 'parent' => $category['id']]) }}" aria-label="Add a sub-category to {{ $category['name'] }}" title="Add a sub-category"><x-icon name="plus" /></a>
                                @else
                                    <span class="cat-ib" aria-hidden="true"></span>
                                @endif
                                <a class="cat-ib" href="{{ route('sites.categories.edit', [$site->id, $category['id']]) }}" data-job-link="{{ $category['name'] }}" aria-label="Edit {{ $category['name'] }}" title="Edit"><x-catalogue-icon name="edit" /></a>
                            </div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="aside-note"><x-icon name="info" /><span>Categories go four levels deep, like Vastra › Sarees › Chanderi › Silk. To move a category under another parent, edit it. The arrows change the order among its neighbours, which is the order of your menu.</span></p>
    @endif
@endsection
