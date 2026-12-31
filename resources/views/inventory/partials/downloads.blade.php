{{-- The same table as Excel or CSV. Needs $to (route name) and $with (its parameters). --}}
<span class="inv-down"><a class="btn btn--ghost" href="{{ route($to, ['as' => 'xlsx'] + $with) }}">Download for Excel</a><a class="btn btn--ghost" href="{{ route($to, $with) }}" aria-label="Download as CSV">CSV</a></span>
