{{-- Writing one post. --}}
@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'posts'])
@section('title', $post?->title ?? 'Write a post')
@php($when = old('when', $post?->published_at?->clone()->local()->format('Y-m-d\TH:i')))
@section('content')
<div class="page-head"><div><p><a class="link" href="{{ route('sites.posts', $site->id) }}">Blog</a></p><h1>{{ $post?->title ?? 'Write a post' }}</h1></div>
@if ($post?->state() === 'live')<div class="page-head__actions"><a class="btn btn--secondary" href="{{ $site->publicUrl('/blog/'.$post->slug) }}" target="_blank" rel="noopener">Read it on your site</a></div>@endif</div>
@if ($errors->any())<div class="alert alert--bad" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif
<form method="POST" enctype="multipart/form-data" data-dirty-guard action="{{ $post ? route('sites.posts.update', [$site->id, $post->id]) : route('sites.posts.store', $site->id) }}">@csrf @if ($post) @method('PUT') @endif
<section class="sheet cal-sheet" aria-label="The post">
<div class="field"><label class="label" for="title">Title</label><input class="input" id="title" name="title" maxlength="160" required value="{{ old('title', $post?->title) }}">@if ($post)<p class="hint">Its address stays /blog/{{ $post->slug }} if you change the title.</p>@endif</div>
<div class="field"><label class="label" for="summary">Summary</label><textarea class="textarea" id="summary" name="summary" rows="2" maxlength="360">{{ old('summary', $post?->summary) }}</textarea><p class="hint">For the list and for search engines. Left empty, the first lines are used.</p></div>
<div class="field"><label class="label" for="body">Text</label><textarea class="textarea" id="body" name="body" rows="18" maxlength="60000" required>{{ old('body', $post?->body) }}</textarea><p class="hint">An empty line starts a new paragraph. ## makes a heading, **two stars** make words bold, a line starting with - makes a list, and [words](https://address) a link.</p></div>
</section>
<section class="sheet cal-sheet" aria-labelledby="p-out"><div class="cal-head"><h2 id="p-out">Publishing</h2></div>
<fieldset class="field fieldset"><legend class="sr-only">Publishing</legend><label class="check"><input type="radio" name="status" value="draft" @checked(old('status', $post?->status ?? 'draft') === 'draft')><span>Keep as a draft</span></label><label class="check"><input type="radio" name="status" value="published" @checked(old('status', $post?->status) === 'published')><span>Publish</span></label></fieldset>
<div class="field"><label class="label" for="when">Day and time</label><input class="input input--short" id="when" name="when" type="datetime-local" value="{{ $when }}"><p class="hint">Left empty, it comes out as soon as you publish. Choose a later day and it shows itself then. Time zone: {{ \App\Support\Clock::of($site) }}.</p></div>
<div class="field"><label class="label" for="author">Written by</label><input class="input" id="author" name="author" maxlength="120" value="{{ old('author', $post?->author ?? $writer) }}"></div>
<div class="field"><label class="label" for="image">{{ $post?->image_path ? 'Replace the picture' : 'Picture' }}</label>@if ($post?->image_path)<img class="form-pic form-pic--wide" src="{{ asset('storage/'.$post->image_path) }}" alt="Current picture" width="600" height="420">@endif<input class="input" id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp"><p class="hint">If you like. JPG, PNG or WebP, up to 5 MB.</p></div>
<div class="form-actions"><button class="btn">Save</button></div></section></form>
@if ($post)<form class="cat-danger" method="POST" action="{{ route('sites.posts.destroy', [$site->id, $post->id]) }}" data-confirm="It can’t be brought back. Its page stops working at once." data-confirm-danger data-confirm-title="Delete this post?" data-confirm-ok-label="Delete post">@csrf @method('DELETE')<h2>Delete this post</h2><p>To take it off your site and keep it, save it as a draft instead.</p><div class="form-actions"><button class="btn btn--danger">Delete post</button></div></form>@endif
@endsection
