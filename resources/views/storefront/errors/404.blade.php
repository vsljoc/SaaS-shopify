{{-- Store-styled 404, rendered by StorefrontContext::notFoundResponse inside a published online store. --}}
@extends('layouts.storefront')

@section('title', 'Not found')

@section('content')
<div class="wrap">
    <div class="sfc-lost">
        <div class="sfc-lost__text">
            <h1 class="display">We couldn't find that page</h1>
            <p>The link may be mistyped, or the piece is no longer listed in the shop.</p>
            <form class="sf-toolbar" role="search" method="GET" action="{{ url('/') }}">
                <label class="sf-search"><span class="sr-only">Search products</span><x-icon name="search" class="" /><input class="sf-input" type="search" name="q" maxlength="100" placeholder="Search the shop"></label>
                <button class="sf-btn" type="submit">Search</button>
            </form>
            <a class="sf-link sfc-continue" href="{{ url('/') }}#shop">Back to the shop</a>
        </div>
        @if (filled($content['hero_image_path'] ?? null))
            <div class="sfc-lost__media"><img src="{{ global_asset('storage/'.$content['hero_image_path']) }}" alt="" width="800" height="600"></div>
        @endif
    </div>
</div>
@endsection
