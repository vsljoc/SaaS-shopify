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
    @include('partials.old-input')
    <div class="page-head">
        <div>
            <h1>Templates</h1>
            <p>{{ $plural($cards->count(), 'template', 'templates') }}, {{ $inGallery($cards) === 0 ? 'none' : $inGallery($cards) }} of them in the gallery. Build a template in its draft site with the editor, then release it here; every new site starts from the released version.</p>
        </div>
        <div class="page-head__actions"><a class="btn btn--secondary" href="#categories">Categories</a><a class="btn" href="{{ route('platform.templates.create') }}" data-job-link="New template"><x-icon name="plus" />New template</a></div>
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
                                        <dt>For</dt>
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

    <section class="sheet cal-sheet" id="categories" data-job="Categories" data-job-note="They sort the templates your customers choose from" @if ($errors->has('name')) data-job-open @endif>
        <h2 data-job-hide>Categories</h2>
        <form method="POST" action="{{ route('platform.templates.categories.store') }}">
            @csrf
            <div class="field"><label class="label" for="category-name">New category</label>
            <input class="input" id="category-name" name="name" minlength="2" maxlength="60" required data-miss="Give the category a name" data-taken="{{ $categories->pluck('name')->toJson() }}" data-taken-say="This category already exists" placeholder="Restaurants" @error('name') aria-invalid="true" @enderror>
            @error('name')<p class="error">{{ $message }}</p>@enderror</div>
            <div class="form-actions"><button class="btn" type="submit">Add category</button></div>
        </form>
        @if ($categories->isEmpty())<p class="cal-empty">No categories yet, so all templates are in one list.</p>@else
        <ul class="cal-list" data-short="Find a template">
            @foreach ($categories as $category)
                <li class="cal-row"><div class="cal-row__what"><span class="cal-row__title">{{ $category->name }}</span></div>
                <div class="cal-row__do"><form method="POST" action="{{ route('platform.templates.categories.destroy', $category->id) }}" data-confirm="Templates in it stay, without a category, until you give them another one." data-confirm-title="Delete “{{ $category->name }}”?" data-confirm-ok-label="Delete category" data-confirm-danger>@csrf @method('DELETE')<button class="btn btn--secondary btn--sm" type="submit">Delete<span class="sr-only"> {{ $category->name }}</span></button></form></div></li>
            @endforeach
        </ul>@endif
    </section>
@endsection
