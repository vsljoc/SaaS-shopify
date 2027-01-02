{{--
    New site form, both kinds: makecommerce -> buildecommerce, makewebsite -> buildwebsite.
    Fields: template_key (TemplateRegistry, per category), store_name (3-20), domain (SiteSlug rules).
    The address field fills itself from the name until it is edited (platform.js data-slug-from).
--}}
@extends('layouts.wizard', ['step' => 2])

@php
    $commerce = $method === 'buildecommerce';
    $noun = $commerce ? 'store' : 'website';
    $nameLabel = $commerce ? 'Store name' : 'Website name';
    $suffix = '.'.config('tenancy.platform_domain');
    $fallback = $commerce ? 'your-store' : 'your-website';
    // What was chosen before (on a preview page, or before filtering) is in $templates, see TenantController::galleryPage.
    $selected = $chosen ?? array_key_first($templates);
    $here = $commerce ? 'makecommerce' : 'makewebsite';
    $filtered = $selectedCategory || $search !== '';
    $labels = ['template_key' => 'Template', 'store_name' => $nameLabel, 'domain' => 'Address'];
    $failed = array_values(array_filter(array_keys($labels), fn ($field) => $errors->has($field)));
    $nameError = $errors->first('store_name');
    $tools = app(\App\Services\ToolSwitches::class);
    $domainError = $errors->first('domain');
    $typedDomain = is_string(old('domain')) ? old('domain') : trim(mb_substr(\Illuminate\Support\Str::slug((string) (session(\App\Services\StartSetups::SESSION)['name'] ?? '')), 0, 50), '-');
    $typedName = is_string(old('store_name')) ? old('store_name') : mb_substr((string) (session(\App\Services\StartSetups::SESSION)['name'] ?? ''), 0, 20);
@endphp

@section('title', 'Create a new '.$noun)

@section('content')
    <h1>Create a new {{ $noun }}</h1>
    <p class="lead">Pick a template and an address. Setup takes about a minute, then you make it yours in the editor.</p>

    <x-needs :items="$room" />

    @if ($tools->on('new.store') && $tools->on('new.website'))
    <nav class="kind-switch" aria-label="Kind of site">
        <a href="{{ route('makecommerce') }}" @if ($commerce) aria-current="page" @endif><strong>Online store</strong><span>Products, cart and orders</span></a>
        <a href="{{ route('makewebsite') }}" @unless ($commerce) aria-current="page" @endunless><strong>Business website</strong><span>Services, projects and contact</span></a>
    </nav>
    @endif

    <section class="wizard__card" aria-label="Find templates">
        <form method="GET" action="{{ route($here) }}" role="search" class="tpl-find">
            <input type="hidden" name="template" value="{{ $chosen }}" data-template-choice @disabled(! $chosen)>
            <div class="field">
                <label class="label" for="template-category">Category</label>
                <select class="select" id="template-category" name="category" data-autosubmit>
                    @foreach (['ecommerce' => ['Online store', 'All online stores', 'new.store'], 'dynamic_website' => ['Business websites', 'All business websites', 'new.website']] as $kind => [$head, $all, $switch])
                        @continue (! $tools->on($switch))
                        @php $mine = $kind === ($commerce ? 'ecommerce' : 'dynamic_website'); @endphp
                        <optgroup label="{{ $head }}">
                            <option value="{{ $kind }}." @selected($mine && ! $selectedCategory)>{{ $all }}</option>
                            @foreach ($groups[$kind] ?? [] as $category)
                                <option value="{{ $kind.'.'.$category->slug }}" @selected($mine && $selectedCategory === $category->slug)>{{ $category->name }} ({{ $category->templates_count }})</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div class="field tpl-find__words">
                <label class="label" for="template-search">Search</label>
                <input class="input" id="template-search" name="search" type="search" value="{{ $search }}" maxlength="100" placeholder="Name, kind of work or colour">
            </div>
            <button class="btn btn--secondary" type="submit">Search</button>
        </form>
        <p class="hint" role="status">{{ number_format($templatePage->total()) }} {{ $templatePage->total() === 1 ? 'template' : 'templates' }}{{ $filtered ? ' found.' : '.' }}
            @if ($filtered)<a class="link" href="{{ route($here, array_filter(['template' => $chosen])) }}" data-template-link>Show all</a>@endif</p>
    </section>

    <form method="POST" action="{{ route($method) }}" class="create-form">
        @csrf
        @if (session('status'))<div class="alert" role="status">{{ session('status') }}</div>@endif
    @if (session('error'))
            <div class="alert alert--bad setup__alert" role="alert"><x-icon name="alert" /><span>{{ session('error') }}</span></div>
        @endif
        @if (count($failed))
            <div class="errors-summary" id="error-summary" role="alert" tabindex="-1" aria-labelledby="error-summary-title">
                <h2 id="error-summary-title">{{ count($failed) }} {{ count($failed) === 1 ? 'field needs' : 'fields need' }} changes before we create your {{ $noun }}</h2>
                <ul>
                    @foreach ($failed as $field)
                        <li><a href="#{{ $field === 'template_key' ? 'tpl-title' : $field }}">{{ $labels[$field] }}: {{ $errors->first($field) }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="wizard__card" aria-labelledby="tpl-title">
            <fieldset class="bare-set" @error('template_key') aria-describedby="template_key-error" @enderror>
                <legend id="tpl-title" tabindex="-1">Template</legend>
                <p class="wizard__sub">Preview each one first. You can switch later in the editor without losing your {{ $commerce ? 'products' : 'projects' }}.</p>
                @error('template_key')<p class="error" id="template_key-error">{{ $message }}</p>@enderror
                <div class="tpl-pick">
                    @if ($templatePage->isEmpty())<p>No templates match. Choose another category or try other words.</p>@endif
                    @foreach ($templates as $key => $template)
                        <div class="tpl-card">
                            <label>
                                <input type="radio" name="template_key" value="{{ $key }}" @checked($selected === $key) required>
                                <span class="tpl-card__shot"><img src="{{ asset($template['thumbnail']) }}" alt="" width="640" height="440" loading="lazy"></span>
                                <span class="tpl-card__body"><strong>{{ $template['name'] }}<span class="tpl-card__tick">Selected</span></strong><span>{{ $template['description'] }}</span>@isset($template['category_name'])<small>{{ $template['category_name'] }}@if ($template['color_tags']) · {{ $template['color_tags'] }}@endif</small>@endisset</span>
                            </label>
                            <a class="link tpl-card__preview" href="{{ route('templates.preview', ['key' => $key, 'from' => 'onboarding']) }}">Preview {{ $template['name'] }}<span class="sr-only"></span></a>
                        </div>
                    @endforeach
                </div>
                <div data-template-pages>{{ $templatePage->links() }}</div>
            </fieldset>
        </section>

        <section class="wizard__card" aria-labelledby="name-title">
            <h2 id="name-title">Name and address</h2>
            <p>The address is permanent once the {{ $noun }} is created.</p>
            <div class="create-fields">
                <div>
                    <div class="field">
                        <label class="label" for="store_name">{{ $nameLabel }}</label>
                        <input class="input" id="store_name" name="store_name" value="{{ $typedName }}" minlength="3" maxlength="20" autocomplete="organization" required
                            aria-describedby="store_name-hint{{ $nameError ? ' store_name-error' : '' }}" @if ($nameError) aria-invalid="true" @endif>
                        <p class="hint" id="store_name-hint">3 to 20 characters. The name shown on the {{ $noun }} can be longer; you set it in the editor.</p>
                        @if ($nameError)<p class="error" id="store_name-error">{{ $nameError }}</p>@endif
                    </div>
                    <div class="field">
                        <label class="label" for="domain">Address</label>
                        <div class="input-affix" @if ($domainError) data-invalid @endif>
                            <input class="input" id="domain" name="domain" value="{{ $typedDomain }}" minlength="3" maxlength="63" pattern="[a-z0-9][a-z0-9\-]{1,61}[a-z0-9]" autocapitalize="off" autocomplete="off" spellcheck="false" required
                                aria-describedby="domain-hint domain-preview{{ $domainError ? ' domain-error' : '' }}" @if ($domainError) aria-invalid="true" @endif
                                data-slug-from="store_name" data-address-input="site" data-fallback="{{ $fallback }}">
                            <span class="affix" aria-hidden="true">{{ $suffix }}</span>
                        </div>
                        <p class="hint" id="domain-hint">3 to 63 lowercase letters, numbers or hyphens, starting and ending with a letter or number. Words such as admin and www are reserved.</p>
                        @if ($domainError)<p class="error" id="domain-error">{{ $domainError }}</p>@endif
                    </div>
                </div>
                <div class="addr-live" id="domain-preview">
                    <p>Your {{ $noun }}’s address</p>
                    <p class="addr-live__url"><b data-address-out="site">{{ $typedDomain !== '' ? $typedDomain : $fallback }}</b><span>{{ $suffix }}</span></p>
                    <p>Visitors see it once you publish.</p>
                </div>
            </div>
        </section>

        <div class="create-actions">
            @if ($room === [])
            <p>Next we set up its own database. You can follow along, then open the editor.</p>
            <button class="btn btn--action btn--lg" type="submit">Create site</button>
            @else
            <p>{{ $room[0]['text'] }}</p>
            @isset($room[0]['fix'])<a class="btn btn--action btn--lg" href="{{ $room[0]['fix'][1] }}">{{ $room[0]['fix'][0] }}</a>@endisset
            @endif
        </div>
    </form>
@endsection
