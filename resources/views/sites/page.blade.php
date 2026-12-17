{{--
    A builder page: its sections already drawn by App\Site\Sections\Renderer::render().
    Needs: $ctx (RenderContext), $html (the rendered sections).
    Optional: $page (array: title, slug, kind, seo_title, seo_description), $ribbon, $editUrl.
--}}
@extends('layouts.storefront')


@section('content')
{!! $html !!}
@endsection
