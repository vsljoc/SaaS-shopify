{{-- Pages of a list; what ->links() prints everywhere (AppServiceProvider). --}}
@if ($paginator->hasPages())
<div class="pagination">
    @if ($paginator->firstItem())<p><span class="num">{{ $paginator->firstItem() }}</span> to <span class="num">{{ $paginator->lastItem() }}</span>@if (method_exists($paginator, 'total')) of <span class="num">{{ number_format($paginator->total()) }}</span>@endif</p>@endif
    <nav class="pager" aria-label="Pages">
        @if ($paginator->onFirstPage())<span class="btn btn--secondary btn--sm" aria-disabled="true">Previous</span>@else<a class="btn btn--secondary btn--sm" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>@endif
        @if ($paginator->hasMorePages())<a class="btn btn--secondary btn--sm" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>@else<span class="btn btn--secondary btn--sm" aria-disabled="true">Next</span>@endif
    </nav>
</div>
@endif
