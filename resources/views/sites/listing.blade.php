{{--
    A category (with everything below it), a collection, or all products (design/pages/store-listing.html).
    From App\Http\Controllers\StorefrontCatalogueController: $listing (ProductListing::run), $kind,
    $title, $intro, $banner (resolved image or null), $crumbs, $chips (sub-categories or siblings),
    $chipsLabel, $tree, $seoTitle, $seoDescription, $emptyTitle, $emptyText, $otherCategories,
    $noindex, $currentUrl, plus the storefront branding ($ctx, $site, $content, $template).
--}}
@extends('layouts.storefront', ['page' => ['title' => $title, 'slug' => '', 'kind' => 'page', 'seo_title' => $seoTitle, 'seo_description' => $seoDescription]])
@use('Illuminate\Support\Str')

@php
    $editorial = \App\Site\Sections\SectionView::tpl($ctx) === 'editorial';
    $noun = $editorial ? 'piece' : 'product';
    $total = (int) $listing['total'];
@endphp

@section('title', $title)
@if ($seoDescription !== '')
    @section('description', $seoDescription)
@endif

@section('content')
<div class="cat-page">
    @if ($banner)
        <div class="cat-banner"><img src="{{ $banner['url'] }}"@if (($banner['srcset'] ?? '') !== '') srcset="{{ $banner['srcset'] }}" sizes="100vw"@endif alt="{{ $banner['alt'] ?? '' }}" width="{{ $banner['width'] ?? 1600 }}" height="{{ $banner['height'] ?? 400 }}" fetchpriority="high"></div>
    @endif
    <div class="wrap">
        @if ($crumbs !== [])
            <nav aria-label="Breadcrumb">
                <ol class="sf-crumbs cat-crumbs">
                    @foreach ($crumbs as $crumb)<li><a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a></li>@endforeach
                    <li><span aria-current="page">{{ $title }}</span></li>
                </ol>
            </nav>
        @endif
        <header class="cat-head{{ $crumbs === [] ? ' cat-head--top' : '' }}">
            <div>
                <h1 class="display cat-title">{{ $title }}</h1>
                @if (filled($intro))<p class="cat-intro">{{ $intro }}</p>@endif
            </div>
            @if ((int) $listing['unfiltered'] > 0)<p class="cat-count" role="status">{{ $total }} {{ Str::plural($noun, $total) }}</p>@endif
        </header>
        @if ($chips !== [])
            <ul class="cat-chips" role="list" aria-label="{{ $chipsLabel ?? 'Categories' }}">
                @foreach ($chips as $chip)<li><a class="cat-chip" href="{{ $chip['url'] }}"@if ($chip['current']) aria-current="page"@endif>{{ $chip['label'] }}</a></li>@endforeach
            </ul>
        @endif
        @include('sites.catalogue.results', ['noun' => $noun])
    </div>
</div>
@endsection
