{{-- Platform console: every site. --}}
@extends('layouts.admin', ['console' => true, 'nav' => 'people'])
@section('title', 'Sites')
@section('content')
<div class="page-head"><div><h1>Customers and sites</h1><p>Everybody who signed up, and every site they made.</p></div></div>
@include('platform.people.tabs', ['tab' => 'sites'])
@if ($errors->any())<div class="alert alert--bad" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif
<form class="act-find" method="GET" data-filters><div class="field"><label class="label" for="q">Find</label><input class="input" id="q" name="q" type="search" maxlength="100" value="{{ $q }}" placeholder="A name or an address"></div>
<div class="field"><label class="label" for="state">State</label><select class="input" id="state" name="state"><option value="">All</option>@foreach (['active' => 'In use', 'suspended' => 'Offline', 'closed' => 'Deleted', 'provisioning_failed' => 'Setup failed'] as $key => $label)<option value="{{ $key }}" @selected($state === $key)>{{ $label }}</option>@endforeach</select></div>
<button class="btn btn--secondary">Show</button></form>
@if ($sites->isEmpty())
<div class="empty"><h2>No sites found</h2><p>{{ $q === '' && ! $state ? 'The first site somebody makes shows here.' : 'Try another name or state.' }}</p></div>
@else
<div class="panel"><table class="table table--stack">
<thead><tr><th scope="col">Site</th><th scope="col">Owner</th><th scope="col">Plan</th><th scope="col">Made</th><th scope="col">State</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
<tbody>@foreach ($sites as $site)
<tr><td data-label="Site"><strong>{{ $site->store_name }}</strong><br><a class="link" href="{{ $site->publicUrl() }}" target="_blank" rel="noopener">{{ $site->platform_host }}</a></td>
<td data-label="Owner">@if ($owner = $owners[$site->owner_id] ?? null)@if ($owner->isSuperAdmin()){{ $owner->name }}@else<x-open href="{{ route('platform.people.show', $owner->id) }}">{{ $owner->name }}</x-open>@endif @else — @endif</td>
<td data-label="Plan">{{ $plans[$site->workspace_id] ?? 'None' }}</td><td data-label="Made">{{ $site->created_at?->local()->format('j M Y') }}</td>
<td data-label="State">@include('platform.people.state')@if ($site->suspended_reason)<br><span class="hint">{{ $site->suspended_reason }}</span>@endif</td><td>@include('platform.people.site-action')</td></tr>
@endforeach</tbody></table></div>
{{ $sites->links() }}
@endif
@endsection
