@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'projects'])

@section('title', ($editing ? $editing->title : 'Add project').' · '.$site->store_name)
@section('main_class', 'app-main--narrow')

@php
    // Design: design/pages/project-form.html (create); editing reuses it with the current picture.
    $editing = $editing ?? null;
    $err = fn (string $field) => $errors->first($field);
    $described = fn (string $field, bool $hint = true) => trim(($hint ? $field.'-hint ' : '').($errors->has($field) ? $field.'-error' : ''));
    $status = old('status', $editing?->status ?? 'draft');
    // Raw column value: the tenant connection is closed by now, so the date cast cannot run.
    $updatedRaw = $editing?->getRawOriginal('updated_at');
    $updatedAt = $updatedRaw ? \Illuminate\Support\Carbon::parse($updatedRaw, 'UTC')->timezone(config('app.timezone')) : null;
    $labels = ['title' => 'Title', 'summary' => 'Summary', 'body' => 'Project story', 'status' => 'Visibility', 'image' => 'Picture'];
@endphp

@section('content')
    <div class="page-head">
        <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('sites.projects', $site->id) }}">Projects</a><span aria-hidden="true">/</span><span aria-current="page">{{ $editing ? $editing->title : 'Add project' }}</span></nav>
        <div>
            <h1>{{ $editing ? $editing->title : 'Add project' }}</h1>
            <p>
                @if ($editing)
                    {{ $editing->status === 'published' ? 'Published' : 'Draft' }}@if ($updatedAt) · last updated {{ $updatedAt->format('j M') }} at {{ $updatedAt->format('H:i') }}@endif
                @else
                    Saved projects start as drafts unless you choose Published.
                @endif
            </p>
        </div>
    </div>

    @if ($errors->any())
        <div class="errors-summary page-flash" role="alert" tabindex="-1" id="error-summary">
            <p class="errors-summary__lead"><x-icon name="alert" /><strong>{{ $errors->count() }} {{ $errors->count() === 1 ? 'thing' : 'things' }} to fix before this project can be saved</strong></p>
            <ul>
                @foreach ($errors->keys() as $field)
                    <li><a href="#{{ $field }}">{{ ($labels[$field] ?? 'Field') }}: {{ $errors->first($field) }}</a></li>
                @endforeach
            </ul>
        </div>
    @endif

    <form class="form-split" method="POST" enctype="multipart/form-data" novalidate data-dirty-guard
          data-job-page="{{ $editing ? $editing->title : 'Add a project' }}" data-job-note="{{ $editing ? ($editing->status === 'published' ? 'Published' : 'Draft') : 'A piece of work to show on your site' }}" @if ($editing) data-job-edit @else data-then="It joins your projects|Published projects show on your site, drafts stay private" @endif
          action="{{ $editing ? route('sites.projects.update', [$site->id, $editing->id]) : route('sites.projects.store', $site->id) }}">
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="form-split__main">
            <section class="panel" aria-labelledby="p-basics" data-step="The project">
                <div class="panel__head" data-job-hide><h2 id="p-basics">Details</h2></div>
                <div class="panel__body">
                    <div class="field">
                        <label class="label" for="title">Title</label>
                        @if ($err('title'))<p class="error" id="title-error">{{ $err('title') }}</p>@endif
                        <input class="input" type="text" id="title" name="title" maxlength="160" required data-miss="What is the project called?" autocomplete="off" value="{{ old('title', $editing?->title) }}"
                               aria-describedby="{{ $described('title') }}" @if($err('title')) aria-invalid="true" @endif
                               @unless($editing) data-address-input="project" data-fallback="project-title" @endunless>
                        <p class="hint" id="title-hint">Every project needs its own title. Up to 160 characters.</p>
                    </div>
                    <div class="field">
                        <p class="label" id="address-label">Web address</p>
                        <p class="address-line" aria-labelledby="address-label" @unless($editing) aria-live="polite" @endunless><span class="muted">{{ $site->platform_host }}/work/</span><strong @unless($editing) data-address-out="project" @endunless>{{ $editing ? $editing->slug : (\Illuminate\Support\Str::slug((string) old('title')) ?: 'project-title') }}</strong></p>
                        <p class="hint">{{ $editing ? 'The address stays the same if you rename the project, so links people have shared keep working.' : "Made from the title when you save. It can't be changed later." }}</p>
                    </div>
                    <div class="field">
                        <label class="label" for="summary">Summary</label>
                        @if ($err('summary'))<p class="error" id="summary-error">{{ $err('summary') }}</p>@endif
                        <textarea class="textarea" id="summary" name="summary" maxlength="360" rows="3" required data-miss="One or two sentences for its card" aria-describedby="{{ $described('summary') }}" @if($err('summary')) aria-invalid="true" @endif>{{ old('summary', $editing?->summary) }}</textarea>
                        <p class="hint" id="summary-hint">Shown on the project card and at the top of its page. Up to 360 characters.</p>
                    </div>
                    <div class="field">
                        <label class="label" for="body">Project story</label>
                        @if ($err('body'))<p class="error" id="body-error">{{ $err('body') }}</p>@endif
                        <textarea class="textarea" id="body" name="body" maxlength="10000" rows="12" required data-miss="Tell what was done, for whom, and how it went" aria-describedby="{{ $described('body') }}" @if($err('body')) aria-invalid="true" @endif>{{ old('body', $editing?->body) }}</textarea>
                        <p class="hint" id="body-hint">The brief, what you did and how it turned out. Plain text; line breaks are kept. Up to 10,000 characters.</p>
                    </div>
                </div>
            </section>
        </div>
        <div class="form-split__side stack" data-step="Visibility and picture">
            <section class="panel" aria-labelledby="p-vis">
                <div class="panel__head" data-job-hide><h2 id="p-vis">Visibility</h2></div>
                <div class="panel__body">
                    <fieldset class="field fieldset" id="status">
                        <legend class="sr-only">Visibility</legend>
                        @if ($err('status'))<p class="error" id="status-error">{{ $err('status') }}</p>@endif
                        <div class="choice-grid">
                            <label class="choice choice--radio"><input type="radio" name="status" value="draft" @checked($status === 'draft')><span class="choice__title">Draft</span><span class="choice__text">Only your team can see it here.</span></label>
                            <label class="choice choice--radio"><input type="radio" name="status" value="published" @checked($status === 'published')><span class="choice__title">Published</span><span class="choice__text">On your homepage once the site is published.</span></label>
                        </div>
                    </fieldset>
                </div>
            </section>
            <section class="panel" aria-labelledby="p-pic">
                <div class="panel__head"><h2 id="p-pic">Picture</h2></div>
                <div class="panel__body">
                    <div class="field">
                        <label class="sr-only" for="image">{{ $editing?->image_path ? 'Replace the cover picture' : 'Cover picture' }}</label>
                        @if ($err('image'))<p class="error" id="image-error">{{ $err('image') }}</p>@endif
                        @if ($editing?->image_path)
                            <img class="form-pic form-pic--wide" src="{{ asset('storage/'.$editing->image_path) }}" alt="Current picture for {{ $editing->title }}" width="600" height="420">
                        @endif
                        <div class="upload{{ $err('image') ? ' upload--bad' : '' }}{{ $editing?->image_path ? ' upload--bare' : '' }}">
                            @unless ($editing?->image_path)
                                <span class="upload__thumb upload__thumb--empty" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="M20.5 16l-5-5-9 8.5"/></svg></span>
                            @endunless
                            <div class="upload__body">
                                <p class="upload__now">{{ $editing?->image_path ? 'Replace the picture' : ($errors->any() ? 'Choose the picture again' : 'No picture yet') }}</p>
                                <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp" data-max-kb="5120" data-wrong="Choose a JPG, PNG or WebP picture" aria-describedby="{{ $described('image') }}" @if($err('image')) aria-invalid="true" @endif>
                            </div>
                        </div>
                        <p class="hint" id="image-hint">Optional. JPG, PNG or WebP, up to 5 MB. Resized to fit 2,000 × 1,400 px. Landscape pictures suit the cards best.{{ $editing?->image_path ? ' Leave empty to keep the current picture.' : '' }}</p>
                    </div>
                    @if ($errors->any())
                        <p class="aside-note"><x-icon name="info" /><span>Pictures are not kept when a form comes back with errors. Choose the picture again before saving.</span></p>
                    @endif
                </div>
            </section>
        </div>
        <div class="form-split__foot">
            <a class="btn btn--ghost" href="{{ route('sites.projects', $site->id) }}">Cancel</a>
            <button class="btn" type="submit">{{ $editing ? 'Update project' : 'Save project' }}</button>
        </div>
    </form>

    @if ($editing)
        <form class="cat-danger" method="POST" action="{{ route('sites.projects.destroy', [$site->id, $editing->id]) }}"
              data-confirm="It can’t be brought back. Its page stops working at once." data-confirm-danger data-confirm-title="Delete {{ $editing->title }}?" data-confirm-ok-label="Delete project">
            @csrf
            @method('DELETE')
            <h2>Delete this project</h2>
            <p>Its page and its picture go away for good. To take it off your site and keep it, set it to Draft instead.</p>
            <div class="form-actions" data-job-keep><button class="btn btn--danger" type="submit"><x-icon name="trash" />Delete project</button></div>
        </form>
    @endif
@endsection
