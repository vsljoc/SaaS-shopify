{{-- The foot of every list: "1 to 10 of 28" and numbered pages. What ->links() prints everywhere (AppServiceProvider). --}}
@php
    $last = method_exists($paginator, 'lastPage') ? $paginator->lastPage() : null;
    $now = $paginator->currentPage();
    $shown = $last === null ? [] : array_filter(range(1, max(1, $last)), fn (int $n): bool => $n === 1 || $n === $last || abs($n - $now) <= 1 || ($now <= 3 && $n <= 4) || ($now >= $last - 2 && $n >= $last - 3));
    $before = 0;
@endphp
@if ($paginator->firstItem())
<div class="pagination">
    <p><span class="num">{{ number_format($paginator->firstItem()) }}</span> to <span class="num">{{ number_format($paginator->lastItem()) }}</span>@if ($last !== null) of <span class="num">{{ number_format($paginator->total()) }}</span>@endif</p>
    @if ($paginator->hasPages())
    <nav class="pager" aria-label="Pages">
        @if ($paginator->onFirstPage())<span class="btn btn--secondary btn--sm" aria-disabled="true">Previous</span>@else<a class="btn btn--secondary btn--sm" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>@endif
        @foreach ($shown as $n)
            @if ($n - $before > 1)<span class="pager__gap" aria-hidden="true">…</span>@endif
            @if ($n === $now)<span class="pager__num" aria-current="page"><span class="sr-only">Page </span>{{ $n }}</span>@else<a class="pager__num" href="{{ $paginator->url($n) }}"><span class="sr-only">Page </span>{{ $n }}</a>@endif
            @php($before = $n)
        @endforeach
        @if ($paginator->hasMorePages())<a class="btn btn--secondary btn--sm" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>@else<span class="btn btn--secondary btn--sm" aria-disabled="true">Next</span>@endif
    </nav>
    @endif
</div>
@endif
