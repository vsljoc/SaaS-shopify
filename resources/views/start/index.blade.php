@extends('layouts.admin', ['nav' => 'home'])
@section('title', 'Make something new')
@section('content')
<div class="page-head"><div><h1>What do you want to make?</h1><p>Each one works alone. You can connect them whenever you like.</p></div></div>
@include('start.choices')
@if ($setups !== [])
<section class="stack" aria-labelledby="st-ready">
    <div><h2 id="st-ready">Or start with everything for your business</h2><p class="hint">A site, a booking page and a chatbot that already work together.</p></div>
    <ul role="list" class="make make--small">
        @foreach ($setups as $key => $s)<li><a href="{{ route('start.setup', $key) }}"><x-icon :name="$s['icon']" /><b>{{ $s['name'] }}</b><span>{{ $s['about'] }}</span></a></li>@endforeach
    </ul>
</section>
@endif
@endsection
