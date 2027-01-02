{{--
    Platform console: every item of the account and site menus, and its options, on or off for everybody
    (App\Platform\ToolCatalog). Needs $tools (ToolSwitches) and $changed (last change: name and time, or null).
    The switches of an option stay in the form while its tool is off, so they come back as they were.
--}}
@extends('layouts.admin', ['console' => true, 'nav' => 'tools'])
@section('title', 'Sidebar & tools')

@section('content')
    <div class="page-head">
        <div>
            <h1>Sidebar &amp; tools</h1>
            <p>Switch off what your customers do not need. A tool that is off leaves every menu, its pages stop opening and links to it disappear. Nothing is deleted: switch it on again and all of it is back.</p>
        </div>
    </div>

    @if ($errors->any())<div class="alert alert--bad" role="alert" style="margin-bottom:24px">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('platform.tools') }}" data-dirty-guard class="tools-form" data-confirm-off="It disappears for every customer and its pages stop opening. Nothing is deleted: switch it on again and all of it is back." data-confirm-title="Switch this off for everybody?" data-confirm-ok-label="Switch off">
        @csrf @method('PUT')
        <div class="settings">
            @foreach (\App\Platform\ToolCatalog::GROUPS as $group => $info)
                <section class="settings__row" aria-labelledby="tools-{{ $group }}">
                    <div class="settings__label">
                        <h2 id="tools-{{ $group }}">{{ $info['label'] }}</h2>
                        <p>{{ $info['about'] }}</p>
                    </div>
                    <div class="settings__panel tools">
                        @foreach (\App\Platform\ToolCatalog::inGroup($group) as $key => $tool)
                            @php([$away, $options] = collect(\App\Platform\ToolCatalog::optionsOf($key))->partition(fn (array $option): bool => isset($option['at']))->map->all()->all())
                            <div class="tool">
                                @include('platform.partials.tool-switch', ['key' => $key, 'tool' => $tool])
                                @if ($options)
                                    <div class="tool__options" role="group" aria-label="Options of {{ $tool['label'] }}">
                                        @foreach ($options as $optionKey => $option)
                                            @include('platform.partials.tool-switch', ['key' => $optionKey, 'tool' => $option])
                                        @endforeach
                                        @if ($away)<p class="hint" style="padding:9px 0">@if ($key === 'parcels')Each courier has its own switch under <a class="link" href="{{ route('platform.parcels.couriers') }}">Parcels</a>.@else Each marketplace has its own switch under <a class="link" href="{{ route('platform.marketplaces') }}">Marketplace access</a>.@endif</p>@endif
                                    </div>
                                @endif
                            </div>
                        @endforeach
                        @if (isset(\App\Platform\ToolCatalog::ALWAYS_ON[$group]))
                            <p class="hint tools__always">Always on: {{ implode(', ', \App\Platform\ToolCatalog::ALWAYS_ON[$group]) }}.</p>
                        @endif
                    </div>
                </section>
            @endforeach
        </div>

        <div class="savebar">
            <span class="state" data-save-state>{{ $changed ? 'Last changed '.$changed['at']->diffForHumans().($changed['by'] ? ' by '.$changed['by'] : '').'.' : 'Not changed yet.' }}</span>
            <div class="form-actions" style="margin:0"><button class="btn" type="submit">Save switches</button></div>
        </div>
    </form>
@endsection
