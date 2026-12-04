{{--
    Home page renderer for all four templates. Sections follow the owner's block_order (or the
    template default); each block lives in sites/blocks/*. The announcement is rendered by the layout.

    Data: $site, $content, $template, $products, $projects; optional $preview (owner's draft
    preview), $templateDemo (sample content at /templates/{key}/preview), $search, $sort,
    $productTotal, $projectTotal (published counts that ignore the search), $ownerAddUrl.

    Empty sections: a store always keeps its collection block (shoppers get a contact line); a
    website hides an empty projects block from visitors and shows the owner a hint in the preview.
--}}
@extends('layouts.storefront')

@php
    $key = $template['key'];
    $isStore = $site->site_type === 'ecommerce';
    $isModern = $key === 'ecommerce-modern-store';
    $isEditorial = $key === 'ecommerce-editorial-boutique';
    $isBusiness = $key === 'dynamic-business-professional';
    $isCreative = $key === 'dynamic-creative-portfolio';
    $preview = $preview ?? false;
    $templateDemo = $templateDemo ?? false;
    $ownerView = $preview && ! $templateDemo;
    $live = ! $preview && ! $templateDemo;

    $brand = $content['brand_name'] ?? $site->store_name;
    $email = (string) ($content['contact_email'] ?? '');
    $showAbout = (bool) ($content['show_about'] ?? true);
    $showContact = (bool) ($content['show_contact'] ?? true) && $email !== '';
    $aboutParas = \App\Support\SiteContent::paragraphs($content['about'] ?? '');
    $headlineLength = \App\Support\SiteContent::headlineLength($content['headline'] ?? '');

    $fit = ($content['image_fit'] ?? 'cover') === 'contain' ? 'contain' : 'cover';
    $focusX = max(0, min(100, (int) ($content['hero_focus_x'] ?? 50)));
    $focusY = max(0, min(100, (int) ($content['hero_focus_y'] ?? 50)));
    $heroHeight = max(280, min(700, (int) ($content['hero_height'] ?? 440)));
    $heroUrl = \App\Support\SiteContent::heroUrl($content);
    $cardLayout = in_array($content['card_layout'] ?? 'grid', ['grid', 'horizontal', 'featured'], true) ? ($content['card_layout'] ?? 'grid') : 'grid';
    $cardIcon = in_array($content['card_icon'] ?? 'arrow', ['arrow', 'plus', 'none'], true) ? ($content['card_icon'] ?? 'arrow') : 'arrow';
    $cue = ['arrow' => '→', 'plus' => '+', 'none' => null][$cardIcon];

    $search = $search ?? '';
    $sort = $sort ?? 'newest';
    $productTotal = $productTotal ?? $products->count();
    $projectTotal = $projectTotal ?? $projects->count();

    // Links: live pages are relative; the owner's preview links to the live site; demos do not link.
    $productUrl = fn ($p): ?string => $templateDemo ? null : ($preview ? $site->publicUrl('/products/'.$p->slug) : url('/products/'.$p->slug));
    $projectUrl = fn ($p): ?string => $templateDemo ? null : ($preview ? $site->publicUrl('/work/'.$p->slug) : url('/work/'.$p->slug));

    $sections = \App\Support\SiteContent::blockOrder($content, $template);
@endphp

@section('content')
@foreach ($sections as $block)
    @switch($block)
        @case('hero')
            @include('sites.blocks.hero')
            @break
        @case('collection')
            @include('sites.blocks.collection')
            @break
        @case('story')
            {{-- Business shows the about text once, in its approach block. --}}
            @if ($showAbout && $aboutParas && ! $isBusiness)
                @include('sites.blocks.story')
            @endif
            @break
        @case('services')
            {{-- Creative shows the about text in its story block, so services adds nothing there. --}}
            @if ($showAbout && $aboutParas && $isBusiness)
                @include('sites.blocks.approach')
            @endif
            @break
        @case('proof')
            @if ($projects->isNotEmpty())
                @include('sites.blocks.proof')
            @endif
            @break
        @case('projects')
        @case('portfolio')
            @include('sites.blocks.work')
            @break
        @case('contact')
            @if ($showContact)
                @include('sites.blocks.contact')
            @endif
            @break
    @endswitch
@endforeach
@endsection
