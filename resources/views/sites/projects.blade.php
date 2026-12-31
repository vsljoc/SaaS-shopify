@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'projects'])

@section('title', 'Projects · '.$site->store_name)

@php
    // Design: design/pages/projects.html. Every project, newest first; the homepage shows the six
    // newest published ones (SiteProjectRepository::publishedForCurrentTenant).
    $total = $projects->count();
    $published = $projects->where('status', 'published')->count();
    $drafts = $total - $published;
    $updated = function ($at): string {
        if (! $at) { return '—'; }
        // Raw column value: the tenant connection is closed by now, so the date cast cannot run.
        $t = \Illuminate\Support\Carbon::parse($at, 'UTC')->timezone(config('app.timezone'));
        return $t->isToday() ? 'Today, '.$t->format('H:i') : ($t->isYesterday() ? 'Yesterday, '.$t->format('H:i') : $t->format('j M'));
    };
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Projects</h1>
            <p>The newest published projects appear on your homepage. Every published project gets its own page.</p>
        </div>
        @if ($total > 0)
            <div class="page-head__actions"><a class="btn" href="{{ route('sites.projects.create', $site->id) }}" data-job-link="Add a project"><x-icon name="plus" />Add project</a></div>
        @endif
    </div>


    @if ($projects->where('sample', true)->count() > 0)
        <div class="alert alert--info sample-note" role="status">
            <p><strong>{{ $projects->where('sample', true)->count() }} sample {{ \Illuminate\Support\Str::plural('project', $projects->where('sample', true)->count()) }} from your template</strong> make the site look ready. Edit them into your own, or remove them all when you have added yours.</p>
            <form method="POST" action="{{ route('sites.samples.destroy', $site->id) }}" data-confirm="They came with your template. Your own projects stay." data-confirm-title="Remove {{ $projects->where('sample', true)->count() }} sample {{ \Illuminate\Support\Str::plural('project', $projects->where('sample', true)->count()) }}?" data-confirm-danger data-confirm-ok-label="Remove samples">
                @csrf @method('DELETE')
                <button class="btn btn--secondary btn--sm" type="submit">Remove samples</button>
            </form>
        </div>
    @endif

    @unless ($sitePublished)
        <div class="alert page-flash" role="note"><x-icon name="info" /><span>{{ $site->store_name }} is not published yet, so nobody can see these projects. @tool('design') <a class="link" href="{{ route('sites.design', $site->id) }}">Publish from Design</a> when the homepage is ready. @endtool </span></div>
    @endunless

    @if ($total > 0)
        <div class="toolbar">
            <p class="count-line"><span class="num">{{ $total }}</span> {{ \Illuminate\Support\Str::plural('project', $total) }} · <span class="num">{{ $published }}</span> published, <span class="num">{{ $drafts }}</span> {{ \Illuminate\Support\Str::plural('draft', $drafts) }} · newest first</p>
        </div>
    @endif

    <div class="catalog-wrap">
        <table class="table table--catalog table--projects{{ $total === 0 ? ' table--empty' : '' }}">
            <caption class="sr-only">All projects in {{ $site->store_name }}, newest first</caption>
            <thead><tr><th scope="col">Project</th><th scope="col">Status</th><th scope="col" class="r">Updated</th></tr></thead>
            <tbody>
                @forelse ($projects as $project)
                    <tr>
                        <td class="c-id"><div class="id-cell id-cell--wide">
                            @if ($project->image_path)
                                <img class="thumb thumb--wide" src="{{ asset('storage/'.$project->image_path) }}" alt="" width="72" height="48" loading="lazy">
                            @else
                                <span class="thumb thumb--wide thumb--empty" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="M20.5 16l-5-5-9 8.5"/></svg></span>
                            @endif
                            <div><a class="row-link" href="{{ route('sites.projects.edit', [$site->id, $project->id]) }}" data-job-link>{{ $project->title }}</a><span class="clamp">{{ $project->summary }}</span><span>/work/{{ $project->slug }}</span></div>
                        </div></td>
                        <td class="c-status" data-label="Status">
                            @if ($project->status === 'published')<span class="badge badge--ok">Published</span>@else<span class="badge">Draft</span>@endif
                            @if ($project->sample ?? false)<span class="badge badge--warn" title="From your template. Replace it with your own project or remove all samples.">Sample</span>@endif
                        </td>
                        <td class="c-upd r" data-label="Updated">{{ $updated($project->getRawOriginal('updated_at')) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">
                        <div class="empty empty--row">
                            <h2>Add your first project</h2>
                            <p>A title, a two-line summary and the story of the work. Until one is published, visitors do not see a projects section on your homepage.</p>
                            <a class="btn" href="{{ route('sites.projects.create', $site->id) }}" data-job-link="Add a project"><x-icon name="plus" />Add project</a>
                        </div>
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
