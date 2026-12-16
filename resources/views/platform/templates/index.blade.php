{{--
    Platform console: every site template, one group per kind of site.
    Design: design/pages/platform-templates.html. Contract: design/notes/TEMPLATES.md §4.
    Needs: $groups = list<{kind, label, templates: list<$card>}>; each $card has id, key, name, description,
    kind, style, style_name, status, status_label, version, version_label, released_at (?Carbon),
    thumbnail_url, sites_count, workspace_status (null|provisioning|provisioning_failed|active), url,
    preview_url (?string), builtin.
--}}
@extends('layouts.admin', ['console' => true, 'nav' => 'templates'])
@section('title', 'Templates')

@php
    $plural = fn (int $n, string $one, string $many): string => $n.' '.($n === 1 ? $one : $many);
    $groups = collect($groups ?? []);
    $cards = $groups->flatMap(fn ($group) => $group['templates'] ?? []);
    $inGallery = fn ($templates): int => collect($templates)->where('status', 'published')->count();
    $badge = fn (?string $status): string => match ($status) {
        'published' => 'badge badge--ok',
        'hidden' => 'badge badge--warn',
        default => 'badge',
    };
    $workspaceLabels = ['active' => 'Ready', 'provisioning' => 'Setting up', 'provisioning_failed' => 'Setup failed'];
@endphp

@section('content')
    <section class="wizard__card" aria-labelledby="template-categories-title">
        <h2 id="template-categories-title">Template categories</h2>
        <p>Categories organize the user gallery. Deleting a category keeps its templates and moves them to Uncategorized.</p>
        <form method="POST" action="{{ route('platform.templates.categories.store') }}" style="display:flex;gap:10px;flex-wrap:wrap">
            @csrf
            <label for="category-name" class="sr-only">New category name</label>
            <input class="input" id="category-name" name="name" maxlength="60" required placeholder="New category name">
            <button class="btn" type="submit">Add category</button>
        </form>
        @error('name')<p class="error">{{ $message }}</p>@enderror
        <ul role="list" style="display:flex;gap:10px;flex-wrap:wrap;padding:0;margin-top:16px">
            @foreach ($categories as $category)
                <li style="display:flex;align-items:center;gap:5px">
                    <span class="badge">{{ $category->name }}</span>
                    <form method="POST" action="{{ route('platform.templates.categories.destroy', $category->id) }}" onsubmit="return confirm('Delete this category? Templates in it will become Uncategorized.')">
                        @csrf @method('DELETE')
                        <button class="btn btn--secondary" type="submit" aria-label="Delete {{ $category->name }}">Delete</button>
                    </form>
                </li>
            @endforeach
        </ul>
    </section>
    <div class="page-head">
        <div>
            <h1>Templates</h1>
            <p>{{ $plural($cards->count(), 'template', 'templates') }}, {{ $inGallery($cards) === 0 ? 'none' : $inGallery($cards) }} of them in the gallery. Build a template in its workspace with the editor, then release it here; every new site starts from the released version.</p>
        </div>
        <div class="page-head__actions"><a class="btn" href="{{ route('platform.templates.create') }}"><x-icon name="plus" />New template</a></div>
    </div>

    @foreach ($groups as $group)
        @php
            $templates = collect($group['templates'] ?? []);
            $shown = $inGallery($templates);
            $groupId = 'g-'.\Illuminate\Support\Str::slug((string) ($group['kind'] ?? $loop->index));
        @endphp
        <section class="plan-cat tc-group" aria-labelledby="{{ $groupId }}">
            <div class="plan-cat__head">
                <h2 id="{{ $groupId }}">{{ $group['label'] }}</h2>
                <p><span class="num">{{ $templates->count() }}</span> {{ $templates->count() === 1 ? 'template' : 'templates' }}@if ($templates->isNotEmpty()), @if ($shown > 0)<span class="num">{{ $shown }}</span> in the gallery @else none in the gallery @endif @endif</p>
            </div>

            @if ($templates->isEmpty())
                <p class="tc-group__empty">No templates for {{ mb_strtolower($group['label']) }} yet.</p>
            @else
                <ul class="tc-grid" role="list">
                    @foreach ($templates as $card)
                        @php
                            $sites = (int) ($card['sites_count'] ?? 0);
                            $workspace = in_array($card['workspace_status'] ?? null, ['active', 'provisioning', 'provisioning_failed'], true) ? $card['workspace_status'] : null;
                        @endphp
                        <li class="tc-card">
                            <div class="tc-card__shot"><img src="{{ $card['thumbnail_url'] }}" alt="" width="720" height="900" loading="lazy"></div>
                            <div class="tc-card__body">
                                <div class="tc-card__title">
                                    <h3><a class="tc-card__link" href="{{ $card['url'] }}">{{ $card['name'] }}</a></h3>
                                    <span class="{{ $badge($card['status'] ?? null) }}">{{ $card['status_label'] }}</span>
                                </div>
                                @if (filled($card['description'] ?? null))
                                    <p class="tc-card__desc">{{ $card['description'] }}</p>
                                @endif
                                <dl class="tc-meta">
                                    <div>
                                        <dt>Version</dt>
                                        <dd @class(['tc-none' => (int) ($card['version'] ?? 0) < 1])>{{ $card['version_label'] }}@if ($card['released_at'] ?? null) <small>· {{ $card['released_at']->format('j M Y') }}</small>@endif</dd>
                                    </div>
                                    <div><dt>Style</dt><dd>{{ $card['style_name'] }}</dd></div>
                                    <div>
                                        <dt>Sites started from it</dt>
                                        @if ($sites > 0)
                                            <dd><span class="num">{{ number_format($sites) }}</span> {{ $sites === 1 ? 'site' : 'sites' }}</dd>
                                        @else
                                            <dd class="tc-none">None yet</dd>
                                        @endif
                                    </div>
                                    <div>
                                        <dt>Workspace</dt>
                                        @if ($workspace)
                                            <dd><span class="tc-ws tc-ws--{{ $workspace }}">{{ $workspaceLabels[$workspace] }}</span></dd>
                                        @else
                                            <dd class="tc-none">None</dd>
                                        @endif
                                    </div>
                                </dl>
                            </div>
                            @if ($card['preview_url'] ?? null)
                                <div class="tc-card__foot"><a href="{{ $card['preview_url'] }}" target="_blank" rel="noopener"><x-icon name="external" />Preview<span class="sr-only"> {{ $card['name'] }} (opens in a new tab)</span></a></div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endforeach
@endsection
