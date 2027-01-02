{{-- On top of a screen whose setup is not finished: how far it is and the next step. :guide from App\Services\SetupGuides. --}}
@props(['guide'])
<div class="guide-bar" role="note">
    <span class="guide-bar__how" aria-hidden="true">@foreach ($guide['steps'] as $s)@if ($s['state'] !== 'try')<i @class(['is-done' => $s['state'] === 'done'])></i>@endif @endforeach</span>
    <p><b>{{ $guide['done'] }} of {{ $guide['all'] }} steps done.</b>@if ($guide['next']) Next: {{ $guide['next']['title'] }}@endif</p>
    <a class="btn btn--secondary btn--sm" href="{{ route('guides.show', $guide['key']) }}">{{ $guide['done'] ? 'Continue' : 'Show me how' }}</a>
</div>
