{{--
    One line above a list: search, filters, and a way to clear them. Sent by GET, so a filtered list has its own address.
    A chosen filter is applied at once (resources/js/tool.js); without scripts "Show" does it.
      :action   address of the list          search / :value / placeholder   name, text and example of the search
      :selects  [['name' =>, 'label' =>, 'any' => 'All …', 'options' => [value => words], 'value' =>]]
      :keep     other parts of the address that stay, such as the open tab
--}}
@props(['action', 'search' => null, 'value' => '', 'placeholder' => 'Search', 'selects' => [], 'keep' => [], 'label' => 'Filter this list'])
@php($on = filled($value) || collect($selects)->contains(fn (array $s): bool => filled($s['value'] ?? null)))
<form {{ $attributes->class('filters') }} method="get" action="{{ $action }}" role="search" aria-label="{{ $label }}" data-filters>
    @foreach (array_filter($keep, 'filled') as $name => $kept)<input type="hidden" name="{{ $name }}" value="{{ $kept }}">@endforeach
    @if ($search)
        <div class="filters__search"><x-icon name="search" /><label class="sr-only" for="f-{{ $search }}">Search</label><input class="input" type="search" id="f-{{ $search }}" name="{{ $search }}" value="{{ $value }}" maxlength="100" placeholder="{{ $placeholder }}" autocomplete="off"></div>
    @endif
    @foreach ($selects as $s)
        <div class="filters__pick"><label class="sr-only" for="f-{{ $s['name'] }}">{{ $s['label'] }}</label>
            <select class="select" id="f-{{ $s['name'] }}" name="{{ $s['name'] }}"><option value="">{{ $s['any'] }}</option>@foreach ($s['options'] as $key => $words)<option value="{{ $key }}" @selected((string) ($s['value'] ?? '') === (string) $key)>{{ $words }}</option>@endforeach</select></div>
    @endforeach
    <button class="btn btn--secondary" type="submit" data-no-pending>Show</button>
    @if ($on)<a class="link filters__clear" href="{{ $action.(array_filter($keep, 'filled') ? '?'.http_build_query(array_filter($keep, 'filled')) : '') }}">Clear</a>@endif
</form>
