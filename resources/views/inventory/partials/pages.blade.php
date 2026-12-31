{{-- Previous and next. Needs $rows (a paginator). --}}
@if ($rows->hasPages())
    <div class="pagination">
        <span>{{ number_format($rows->firstItem()) }}–{{ number_format($rows->lastItem()) }} of {{ number_format($rows->total()) }}</span>
        <nav aria-label="Pages">
            @if ($rows->previousPageUrl())<a class="btn btn--secondary btn--sm" href="{{ $rows->previousPageUrl() }}" rel="prev">Previous</a>@endif
            @if ($rows->nextPageUrl())<a class="btn btn--secondary btn--sm" href="{{ $rows->nextPageUrl() }}" rel="next">Next</a>@endif
        </nav>
    </div>
@endif
