{{-- What is set and what is not, one line for each page of the screen. :rows="[['who', 'Who delivers', 'My own shipping', 'ok'|'open'|'free', 'words of the state']]" --}}
@props(['rows'])
<div class="table-wrap"><table {{ $attributes->class('table table--stack') }}>
    <thead><tr><th scope="col">Step</th><th scope="col">Now</th><th scope="col">State</th><th scope="col" class="r"><span class="sr-only">Change</span></th></tr></thead>
    <tbody>
        @foreach ($rows as [$page, $step, $now, $state, $words])
            <tr><td data-label="Step"><strong>{{ $step }}</strong></td><td data-label="Now">{{ $now }}</td><td data-label="State"><span class="badge {{ ['ok' => 'badge--ok', 'open' => 'badge--warn'][$state] ?? '' }}">{{ $words }}</span></td><td class="r"><a class="btn btn--secondary btn--sm" href="#{{ $page }}">Change<span class="sr-only"> {{ mb_strtolower($step) }}</span></a></td></tr>
        @endforeach
    </tbody>
</table></div>
