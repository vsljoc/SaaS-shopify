{{-- Who changed what, of one site ($site) or of the whole platform. --}}
@extends('layouts.admin', $site ? ['shellSite' => $site, 'nav' => 'activity'] : ['console' => true, 'nav' => 'platform-activity'])
@section('title', 'Activity')
@section('content')
<div class="page-head"><div><h1>Activity</h1><p>{{ $site ? 'Every change people made to '.$site->store_name.'.' : 'Who signed in, and every change people made.' }} Lines are kept for a year.</p></div></div>
@isset($backup)
<section class="sheet cal-sheet" aria-labelledby="a-backup"><div class="cal-head"><h2 id="a-backup">Backups</h2><span class="badge {{ $backup['good'] ? 'badge--ok' : 'badge--bad' }}">{{ $backup['good'] ? 'Fine' : 'Look at this' }}</span></div>
<p><strong>{{ $backup['text'] }}.</strong> {{ implode(' ', $backup['more']) }}</p></section>
@endisset
<form class="toolbar act-find" method="GET" data-filters>
    <div class="field"><label class="label" for="q">Find</label><input class="input" id="q" name="q" type="search" maxlength="100" value="{{ $find['q'] ?? '' }}" placeholder="{{ $site ? 'A name or what was done' : 'A name, a site or what was done' }}"></div>
    <div class="field"><label class="label" for="from">From</label><input class="input" id="from" name="from" type="date" value="{{ $find['from'] ?? '' }}"></div>
    <div class="field"><label class="label" for="to">To</label><input class="input" id="to" name="to" type="date" value="{{ $find['to'] ?? '' }}"></div>
    <button class="btn btn--secondary">Show</button>
</form>
@if ($errors->any())<div class="alert alert--bad" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif
@if ($lines->isEmpty())
<div class="empty"><h2>{{ array_filter($find) ? 'Nothing found' : 'Nothing yet' }}</h2><p>{{ array_filter($find) ? 'Try another word or other days.' : 'The next change shows here.' }}</p></div>
@else
<div class="panel"><table class="table table--stack">
    <thead><tr><th scope="col">When</th><th scope="col">What</th><th scope="col">Who</th>@unless ($site)<th scope="col">Site</th><th scope="col">From</th>@endunless</tr></thead>
    <tbody>
    @foreach ($lines as $line)
        <tr><td data-label="When">{{ \Illuminate\Support\Carbon::parse($line->at)->local()->format('j M Y, H:i') }}</td><td data-label="What">{{ $line->summary }}</td><td data-label="Who">{{ $line->who ?? 'The system' }}</td>@unless ($site)<td data-label="Site">{{ $line->site ?? '—' }}</td><td data-label="From">{{ $line->ip ?? '—' }}</td>@endunless</tr>
    @endforeach
    </tbody>
</table></div>
{{ $lines->links() }}
@endif
@endsection
