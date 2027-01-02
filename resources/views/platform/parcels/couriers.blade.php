{{-- Platform console → Parcels → which couriers can be connected. --}}
@extends('layouts.admin', ['console' => true, 'nav' => 'platform-parcels'])
@section('title', 'Couriers')
@section('content')
<div class="page-head"><div><h1>Parcels</h1><p>Which couriers your customers can connect with their own account. The other switches of Parcels are under <a class="link" href="{{ route('platform.tools') }}">Sidebar &amp; tools</a>.</p></div></div>
@include('platform.parcels.nav', ['tab' => 'couriers'])
<form method="POST" action="{{ route('platform.parcels.couriers.update') }}" data-dirty-guard class="tools-form" data-confirm-off="Nothing new can be sent with it, by anybody. Parcels on their way are still followed, and no account is deleted." data-confirm-title="Switch this off for your customers?" data-confirm-ok-label="Switch off">@csrf @method('PUT')<div class="settings">
@foreach (['ours' => ['Your own account', 'Every store can use it without an account of its own. Connect it and set the prices under BharatShip first.'], 'tried' => ['Ready', 'Built from the courier’s own current documentation. Try each one with a real account before you advertise it.'], 'untried' => ['Try these first', 'Their documentation is not public in full, so these start off. Switch one on, connect an account of yours and send one parcel. Then leave it on for everybody.']] as $group => [$title, $about])
<section class="settings__row" aria-labelledby="g-{{ $group }}"><div class="settings__label"><h2 id="g-{{ $group }}">{{ $title }}</h2><p>{{ $about }}</p></div><div class="settings__panel tools">@foreach ($groups[$group] as $key => $tool)<div class="tool">@include('platform.partials.tool-switch', ['key' => $key, 'tool' => $tool])</div>@endforeach</div></section>
@endforeach</div>
<div class="savebar" style="margin-bottom:0"><span class="state" data-save-state>{{ $changed ? 'Last changed '.$changed['at']->diffForHumans().($changed['by'] ? ' by '.$changed['by'] : '').'.' : 'Not changed yet.' }}</span><div class="form-actions" style="margin:0"><button class="btn">Save switches</button></div></div></form>
@endsection
