{{-- The name of a record in a list: its page opens in a new tab, so the list stays where it was. --}}
@props(['href'])
<a {{ $attributes->class('row-link') }} href="{{ $href }}" target="_blank" rel="noopener" data-opens>{{ $slot }}<x-icon name="external" class="icon row-link__out" /><span class="sr-only"> (opens in a new tab)</span></a>
