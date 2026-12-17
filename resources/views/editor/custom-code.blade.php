@extends('layouts.admin', ['shellSite' => $site])
@section('title', 'Custom code · '.$site->store_name)

@section('content')
<div class="page-head">
    <div><h1>Custom HTML, CSS &amp; JavaScript</h1><p>Choose the whole site or one page. Save a draft, then publish when you are ready.</p></div>
    <div class="page-head__actions"><a class="btn btn--secondary" href="{{ route('sites.editor', ['tenantId' => $site->id] + ($pageId === null ? [] : ['page' => $pageId])) }}">Back to editor</a></div>
</div>
@if (session('status'))<div class="alert alert--good" role="status">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="errors-summary" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="wizard__card">
    <h2>Where should this code run?</h2>
    <nav aria-label="Code scope" style="display:flex;gap:10px;flex-wrap:wrap">
        <a class="btn btn--secondary" href="{{ route('sites.editor.custom-code', $site->id) }}" @if ($pageId === null) aria-current="page" @endif>Every public content page</a>
        @foreach ($pages as $page)
            <a class="btn btn--secondary" href="{{ route('sites.editor.custom-code', ['tenantId' => $site->id, 'page_id' => $page->id]) }}" @if ($pageId === $page->id) aria-current="page" @endif>{{ $page->title }}</a>
        @endforeach
    </nav>
    <p class="hint">Code runs only on published public content pages, including the hotel homepage. It does not run in the editor, checkout or customer account pages. Page code runs after site-wide code.</p>
</section>
<section class="wizard__card">
    <h2>{{ $pageId === null ? 'Every public content page' : 'This page only' }}</h2>
    <form method="POST" action="{{ route('sites.editor.custom-code.update', $site->id) }}">
        @csrf @method('PUT')
        @if ($pageId !== null)<input type="hidden" name="page_id" value="{{ $pageId }}">@endif
        <div class="field"><label class="label" for="custom-html">Custom HTML</label><p class="hint">Inserted near the end of the page body. Enter markup only.</p><textarea class="textarea" id="custom-html" name="html" rows="9" maxlength="20000" spellcheck="false" style="font-family:monospace;width:100%">{{ old('html', $code['html']) }}</textarea></div>
        <div class="field"><label class="label" for="custom-css">Custom CSS</label><p class="hint">Enter CSS rules, without a &lt;style&gt; tag.</p><textarea class="textarea" id="custom-css" name="css" rows="9" maxlength="50000" spellcheck="false" style="font-family:monospace;width:100%">{{ old('css', $code['css']) }}</textarea></div>
        <div class="field"><label class="label" for="custom-js">Custom JavaScript</label><p class="hint">Enter JavaScript, without a &lt;script&gt; tag. Only site managers can edit it; code can access your public site.</p><textarea class="textarea" id="custom-js" name="js" rows="9" maxlength="50000" spellcheck="false" style="font-family:monospace;width:100%">{{ old('js', $code['js']) }}</textarea></div>
        <button class="btn" type="submit">Save draft code</button>
    </form>
</section>
<section class="wizard__card">
    <h2>Publish changes</h2><p>Publishing releases saved code together with the current page and theme drafts.</p>
    <form method="POST" action="{{ route('sites.editor.custom-code.publish', $site->id) }}">@csrf<button class="btn" type="submit">Publish site</button></form>
</section>
@endsection
