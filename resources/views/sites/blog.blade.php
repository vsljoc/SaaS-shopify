{{-- /blog: what the site wrote, newest first. --}}
@extends('layouts.storefront')
@section('title', 'Blog')
@section('description', 'News and stories from '.$content['brand_name'].'.')
@section('content')
<div class="sf-page"><div class="wrap">
    <h1 class="sf-page__title display">Blog</h1>
    <ul class="sf-posts" role="list">@foreach ($posts as $post)
        <li><article>
            @if ($img = \App\Support\SiteContent::imageUrl($post))<a class="sf-posts__pic" href="{{ url('/blog/'.$post->slug) }}" tabindex="-1" aria-hidden="true"><img src="{{ $img }}" alt="" width="1000" height="700" loading="lazy"></a>@endif
            <p class="sfc-fine"><time datetime="{{ $post->published_at->toDateString() }}">{{ $post->published_at->local()->format('j F Y') }}</time></p>
            <h2><a href="{{ url('/blog/'.$post->slug) }}">{{ $post->title }}</a></h2><p>{{ $post->lead() }}</p>
        </article></li>
    @endforeach</ul>
    @if ($posts->hasPages())<nav class="sf-posts__pages" aria-label="Pages">@if ($posts->previousPageUrl())<a class="sf-link" href="{{ $posts->previousPageUrl() }}" rel="prev">Newer posts</a>@endif @if ($posts->nextPageUrl())<a class="sf-link" href="{{ $posts->nextPageUrl() }}" rel="next">Older posts</a>@endif</nav>@endif
</div></div>
@endsection
