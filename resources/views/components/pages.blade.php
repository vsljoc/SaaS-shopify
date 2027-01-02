{{--
    Small pages inside one screen, instead of one long page: <x-pages :of="['who' => 'Who delivers', 'from' => 'Ships from']" />
    and <section data-page="who" id="who">…</section> for each. Several elements may belong to one page. Each page has its
    own address (#who), one form may reach over all of them, and a wrong answer opens its page (resources/js/tool.js).
    Without scripts this is a list of links down the page.
--}}
@props(['of', 'label' => 'Pages of this screen'])
<nav {{ $attributes->class('tabs tabs--pages') }} aria-label="{{ $label }}" data-pages>
    @foreach ($of as $key => $words)<a href="#{{ $key }}" @if ($loop->first) aria-current="page" @endif>{{ $words }}</a>@endforeach
</nav>
