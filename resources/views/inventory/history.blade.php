@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', 'Stock history')
@section('content')
<div class="page-head"><div><h1>Inventory</h1><p>Every change of your stock, with the reason. Nothing here is ever rewritten.</p></div></div>
@include('inventory.partials.nav', ['tab' => 'history'])
<form method="GET" class="inv-filters" aria-label="Filter the history"><input type="hidden" name="workspace" value="{{ $workspace->id }}">
    <div class="field field--short"><label class="sr-only" for="hi-kind">Reason</label><select class="select" id="hi-kind" name="kind" data-autosubmit><option value="">Every reason</option>@foreach (\App\Models\Inventory\Movement::LABELS as $key => $label)<option value="{{ $key }}" @selected($filters['kind'] === $key)>{{ $label }}</option>@endforeach</select></div>
    <div class="field field--short"><label class="sr-only" for="hi-ch">Store or marketplace</label><select class="select" id="hi-ch" name="channel" data-autosubmit><option value="">All channels</option>@foreach ($channels as $id => $name)<option value="{{ $id }}" @selected((int) $filters['channel'] === $id)>{{ $name }}</option>@endforeach</select></div>
    <noscript><button class="btn btn--secondary">Show</button></noscript>
    @if ($movements->total())<a class="btn btn--ghost" href="{{ route('inventory.history.export', array_filter(['workspace' => $workspace->id, 'kind' => $filters['kind'], 'channel' => $filters['channel']])) }}">Download as CSV</a>@endif
</form>
@if ($movements->isEmpty())
    <p class="cal-empty">Nothing yet.</p>
@else
    @include('inventory.partials.movements', ['movements' => $movements, 'withItem' => true])
@endif
@endsection
