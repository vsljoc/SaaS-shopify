{{-- What a bundle is made of. Needs $item with its parts. --}}
<span class="hint">Made of @foreach ($item->parts as $part){{ $loop->first ? '' : ($loop->last ? ' and ' : ', ') }}{{ number_format($part->pivot->pieces) }}&nbsp;× {{ $part->name }}@endforeach</span>
