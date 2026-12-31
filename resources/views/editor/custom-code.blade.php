@extends('layouts.admin', ['shellSite' => $site])
@section('title', 'Custom code · '.$site->store_name)

@section('content')
<div class="page-head">
    <div><h1>Custom HTML, CSS &amp; JavaScript</h1><p>Your own code for the whole site or for one page. Visitors get it when you publish.</p></div>
    <div class="page-head__actions"><a class="btn btn--secondary" href="{{ route('sites.editor', ['tenantId' => $site->id] + ($pageId === null ? [] : ['page' => $pageId])) }}">Back to editor</a></div>
</div>
@if ($errors->any())<div class="errors-summary" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="sheet cal-sheet">
    <h2>Where should this code run?</h2>
    <form method="GET" action="{{ route('sites.editor.custom-code', $site->id) }}" class="cal-inline"><label class="sr-only" for="code-page">Page</label><select class="input" id="code-page" name="page_id" data-autosubmit><option value="">Every page</option>@foreach ($pages as $page)<option value="{{ $page->id }}" @selected($pageId === $page->id)>Only {{ $page->title }}</option>@endforeach</select></form>
    <p class="hint">It runs on the pages of your public site. It does not run in the editor, at the checkout or on account pages. Code of one page runs after the code for every page.</p>
</section>
<section class="sheet cal-sheet">
    <h2>{{ $pageId === null ? 'Code for every page' : 'Code for '.($pages->firstWhere('id', $pageId)?->title ?? 'this page').' only' }}</h2>
    <form method="POST" action="{{ route('sites.editor.custom-code.update', $site->id) }}">
        @csrf @method('PUT')
        @if ($pageId !== null)<input type="hidden" name="page_id" value="{{ $pageId }}">@endif
        <div class="alert alert--warn" role="note">Code can break your site or read what visitors type. Use only code you trust, and look at the site after you publish.</div>
        <div class="field"><label class="label" for="custom-html">Custom HTML</label><p class="hint">Inserted near the end of the page body. Enter markup only.</p><textarea class="textarea" id="custom-html" name="html" rows="9" maxlength="20000" spellcheck="false" style="font-family:monospace">{{ old('html', $code['html']) }}</textarea></div>
        <div class="field"><label class="label" for="custom-css">Custom CSS</label><p class="hint">Enter CSS rules, without a &lt;style&gt; tag.</p><textarea class="textarea" id="custom-css" name="css" rows="9" maxlength="50000" data-not='["<style","</style","<script"]' data-wrong="Only the rules, without a <style> tag" spellcheck="false" style="font-family:monospace">{{ old('css', $code['css']) }}</textarea></div>
        <div class="field"><label class="label" for="custom-js">Custom JavaScript</label><p class="hint">Enter JavaScript, without a &lt;script&gt; tag. Only site managers can edit it; code can access your public site.</p><textarea class="textarea" id="custom-js" name="js" rows="9" maxlength="50000" data-not='["<script","</script"]' data-wrong="Only the code, without a <script> tag" spellcheck="false" style="font-family:monospace">{{ old('js', $code['js']) }}</textarea></div>
        <button class="btn" type="submit">Save draft code</button>
    </form>
</section>
<section class="sheet cal-sheet">
    <h2>Publish changes</h2><p>Save your code first. Publishing also makes your saved page and theme changes public.</p>
    <form method="POST" action="{{ route('sites.editor.custom-code.publish', $site->id) }}" data-confirm="Visitors get the saved code, and also every saved change of your pages and theme that is not public yet." data-confirm-title="Publish the site?" data-confirm-ok-label="Publish">@csrf<button class="btn" type="submit">Publish site</button></form>
</section>
@endsection
