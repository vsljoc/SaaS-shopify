{{-- One switch on Sidebar & tools or on Marketplace access. Needs $key, $tool and $tools. $tool may bring a note, and "off": what happens without it. --}}
@php($id = 'tool-'.str_replace('.', '-', $key))
<div class="tool__row">
    @if (isset($tool['icon']))
        @if (in_array($tool['icon'], ['categories', 'collections'], true))<x-catalogue-icon :name="$tool['icon']" />@else<x-icon :name="$tool['icon']" />@endif
    @endif
    <div class="tool__what">
        <label class="label" for="{{ $id }}">{{ $tool['label'] }}</label>
        @if ($tool['about'] !== '')<span class="hint" id="{{ $id }}-about">{{ $tool['about'] }}</span>@endif
        @isset($tool['note'])<span class="hint">{{ $tool['note'] }}</span>@endisset
    </div>
    <span class="switch"><input type="checkbox" role="switch" id="{{ $id }}" name="on[]" value="{{ $key }}" @checked($tools->switchedOn($key)) data-warn-off="{{ $tool['off'] ?? (isset($tool['parent']) ? 'This disappears for every customer once you save' : 'It leaves every menu and its pages stop opening once you save') }}" @if ($tool['about'] !== '') aria-describedby="{{ $id }}-about" @endif><span></span></span>
    <input type="hidden" name="shown[]" value="{{ $key }}">
</div>
