{{--
    What search engines and shared links read of a live site page (layouts/storefront): one address for the page, and
    how a link to it looks. Needs $ctx, $docTitle, $description, $brand, $isHome and $pageHtml (the drawn page).
    The share picture is the first picture of the page. Pages of the platform's own website name the platform's own
    address, also when they are opened at the site's working address.
--}}
@php
    $own = app(\App\Services\OwnSite::class);
    $path = trim(request()->path(), '/');
    $canonical = $own->is($ctx->site) ? $own->url($path) : rtrim(request()->getSchemeAndHttpHost().'/'.$path, '/').($path === '' ? '/' : '');
    $picture = preg_match('/<img\b[^>]*?\bsrc="((?:https?:\/\/|\/)[^"]+)"/i', (string) $pageHtml, $found) === 1 ? html_entity_decode($found[1], ENT_QUOTES) : null;
    if ($picture !== null && str_starts_with($picture, '/')) {
        $picture = str_starts_with($picture, '//') ? request()->getScheme().':'.$picture : request()->getSchemeAndHttpHost().$picture;
    }
    // Written in two pieces: the template engine has commands of its own that begin with an at sign.
    $entry = json_encode(['@'.'context' => 'https://schema.org', '@'.'type' => 'WebSite', 'name' => $brand, 'url' => $canonical], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
@endphp
<link rel="canonical" href="{{ $canonical }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ $brand }}">
<meta property="og:title" content="{{ $docTitle }}">
@if ($description !== '')<meta property="og:description" content="{{ $description }}">
@endif
<meta property="og:url" content="{{ $canonical }}">
@if ($picture)<meta property="og:image" content="{{ $picture }}">
@endif
<meta name="twitter:card" content="{{ $picture ? 'summary_large_image' : 'summary' }}">
@if ($isHome)<script type="application/ld+json">{!! $entry !!}</script>
@endif
