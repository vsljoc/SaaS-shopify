{{-- One post of the blog. Its text was made safe in SitePost::html(). --}}
@extends('layouts.storefront')
@section('title', $post->title)
@section('description', $post->lead())
@section('content')
<article class="sf-page sf-post" aria-labelledby="post-title"><div class="wrap">
    <nav class="sf-crumbs" aria-label="Breadcrumb"><a href="{{ url('/blog') }}">Blog</a><span aria-hidden="true">/</span><span aria-current="page">{{ $post->title }}</span></nav>
    <h1 class="display" id="post-title">{{ $post->title }}</h1>
    <p class="sfc-fine"><time datetime="{{ $post->published_at->toDateString() }}">{{ $post->published_at->local()->format('j F Y') }}</time>@if ($post->author !== ''), by {{ $post->author }}@endif</p>
    @if ($img = \App\Support\SiteContent::imageUrl($post))<div class="sf-post__pic"><img src="{{ $img }}" alt="" width="2000" height="1400"></div>@endif
    <div class="sf-post__body">{!! $post->html() !!}</div>
    @if ($more->isNotEmpty())<section class="sf-post__more" aria-labelledby="post-more"><h2 id="post-more">More to read</h2><ul role="list">@foreach ($more as $other)<li><a class="sf-link" href="{{ url('/blog/'.$other->slug) }}">{{ $other->title }}</a></li>@endforeach</ul></section>@endif
</div></article>
@endsection
