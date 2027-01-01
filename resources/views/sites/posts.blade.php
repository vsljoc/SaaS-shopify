{{-- The blog of a site. --}}
@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'posts'])
@section('title', 'Blog · '.$site->store_name)
@section('content')
<div class="page-head"><div><h1>Blog</h1><p>News and stories. Visitors find them at <a class="link" href="{{ $site->publicUrl('/blog') }}" target="_blank" rel="noopener">{{ $site->main_domain ?: $site->platform_host }}/blog</a>.</p></div>
@if ($posts->total())<div class="page-head__actions"><a class="btn" href="{{ route('sites.posts.create', $site->id) }}"><x-icon name="plus" />Write a post</a></div>@endif</div>
@if ($posts->total() === 0)
<div class="empty"><h2>Write your first post</h2><p>Visitors and search engines like a site that says something new. Your blog opens with the first post you publish. Add a link to /blog in your menu so people find it.</p><a class="btn" href="{{ route('sites.posts.create', $site->id) }}"><x-icon name="plus" />Write a post</a></div>
@else
<div class="table-wrap"><table class="table table--stack"><thead><tr><th scope="col">Post</th><th scope="col">Status</th><th scope="col">Day</th></tr></thead><tbody>@foreach ($posts as $post)
<tr><td data-label="Post"><a class="row-link" href="{{ route('sites.posts.edit', [$site->id, $post->id]) }}">{{ $post->title }}</a><span class="sub">/blog/{{ $post->slug }}</span></td>
<td data-label="Status">@switch($post->state()) @case('live')<span class="badge badge--ok">Published</span>@break @case('waiting')<span class="badge badge--info">Waiting for its day</span>@break @default<span class="badge">Draft</span>@endswitch</td>
<td data-label="Day">{{ $post->published_at?->local()->format('j M Y, H:i') ?? '—' }}</td></tr>@endforeach</tbody></table></div>
{{ $posts->links() }}
@endif
@endsection
