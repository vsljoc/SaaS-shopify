{{-- Take one site offline, or bring it back. --}}
@if ($site->status === 'active')
<details class="menu-form"><summary class="btn btn--secondary btn--sm">Take offline<span class="sr-only"> {{ $site->store_name }}</span></summary>
<form method="POST" action="{{ route('platform.people.sites.suspend', $site->id) }}">@csrf
<div class="field"><label class="label" for="reason-{{ $site->id }}">Why</label><textarea class="input" id="reason-{{ $site->id }}" name="reason" maxlength="300" rows="2" required></textarea><p class="hint">The owner reads this.</p></div>
<button class="btn btn--danger btn--sm">Take it offline</button></form></details>
@elseif ($site->status === 'suspended')
<form method="POST" action="{{ route('platform.people.sites.resume', $site->id) }}">@csrf<button class="btn btn--secondary btn--sm">Bring back<span class="sr-only"> {{ $site->store_name }}</span></button></form>
@endif
