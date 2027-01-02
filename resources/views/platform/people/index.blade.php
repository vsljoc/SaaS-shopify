{{-- Platform console: everybody who signed up. --}}
@extends('layouts.admin', ['console' => true, 'nav' => 'people'])
@section('title', 'Customers')
@section('content')
<div class="page-head"><div><h1>Customers and sites</h1><p>Everybody who signed up, and every site they made.</p></div></div>
@include('platform.people.tabs', ['tab' => 'people'])
<form class="act-find" method="GET" data-filters><div class="field"><label class="label" for="q">Find</label><input class="input" id="q" name="q" type="search" maxlength="100" value="{{ $q }}" placeholder="A name or an email address"></div><button class="btn btn--secondary">Show</button></form>
@if ($people->isEmpty())
<div class="empty"><h2>{{ $q === '' ? 'Nobody yet' : 'Nobody found' }}</h2><p>{{ $q === '' ? 'Who signs up shows here.' : 'Try another name or address.' }}</p></div>
@else
<div class="panel"><table class="table table--stack">
<thead><tr><th scope="col">Customer</th><th scope="col">Sites</th><th scope="col">Wallet</th><th scope="col">Signed up</th><th scope="col">Last signed in</th><th scope="col">State</th></tr></thead>
<tbody>@foreach ($people as $p)
<tr><td data-label="Customer"><x-open href="{{ route('platform.people.show', $p->id) }}">{{ $p->name }}</x-open><br><span class="hint">{{ $p->email }}</span></td>
<td data-label="Sites">{{ $facts[$p->id]['sites'] }}</td><td data-label="Wallet">{{ \App\Services\Billing\WalletBilling::money($facts[$p->id]['wallet']) }}</td>
<td data-label="Signed up">{{ $p->created_at?->local()->format('j M Y') ?? '—' }}</td><td data-label="Last signed in">{{ $facts[$p->id]['seen'] ? \Illuminate\Support\Carbon::parse($facts[$p->id]['seen'])->diffForHumans() : '—' }}</td>
<td data-label="State">@if ($p->suspended_at)<span class="badge badge--bad">Locked</span>@elseif (! $p->hasVerifiedEmail())<span class="badge badge--warn">Email not confirmed</span>@else<span class="badge badge--ok">Active</span>@endif</td></tr>
@endforeach</tbody></table></div>
{{ $people->links() }}
@endif
@endsection
