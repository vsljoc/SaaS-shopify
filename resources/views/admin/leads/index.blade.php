@extends('layouts.admin', ['shellSite' => $tenant, 'nav' => 'leads', 'navCounts' => ['leads' => $counts['new'] ?? 0]])
@use('App\Models\Tenant\SiteLead')
@section('title', 'Leads · '.$tenant->store_name)
@section('top', $tenant->store_name)

@php
    $inbox = ($counts['new'] ?? 0) + ($counts['read'] ?? 0);
    $total = array_sum($counts);
    $url = fn (array $over = []): string => route('sites.leads', array_filter([$tenant->id] + array_merge(['status' => $status, 'kind' => $kind, 'q' => $search], $over), fn ($v) => $v !== null && $v !== ''));
    $word = fn (int $n): string => $n === 1 ? 'message' : 'messages';
    $tabs = [null => ['Inbox', $inbox], 'new' => ['New', $counts['new'] ?? 0], 'archived' => ['Archived', $counts['archived'] ?? 0]];
    $filtered = $kind !== null || $search !== '';
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Leads</h1>
            <p>Messages, enquiries and sign-ups visitors send through the forms on <span class="nowrap">{{ $tenant->platform_host }}</span>, newest first. Each one is also emailed to you.</p>
        </div>
        @if ($total > 0)
            <div class="page-head__actions">
                <a class="btn btn--secondary" href="{{ route('sites.leads.export', array_filter([$tenant->id, 'status' => $status, 'kind' => $kind, 'q' => $search !== '' ? $search : null])) }}">Download CSV</a>
            </div>
        @endif
    </div>

    @if (! $ready)
        <div class="empty">
            <h2>Leads are almost ready</h2>
            <p>This site’s database is being updated for forms. Messages will show up here once that is done; until then visitors can still reach you by email.</p>
        </div>
    @elseif ($total === 0)
        <div class="empty">
            <h2>No messages yet</h2>
            <p>When a visitor sends a Contact form, signs up or asks about a stay, it lands here and in your email. Add a Contact or Sign-up section in Design, and switch on “Show a form visitors can send”.</p>
            @tool('design') <a class="btn btn--secondary" href="{{ route('sites.design', $tenant->id) }}">Open design</a> @endtool
        </div>
    @else
        <nav class="tabs" aria-label="Filter messages" style="margin-bottom:8px">
            @foreach ($tabs as $s => [$label, $n])
                @php $s = $s === '' ? null : $s; @endphp
                <a href="{{ $url(['status' => $s]) }}" @if ($status === $s) aria-current="page" @endif>{{ $label }} <span class="count {{ $s === 'new' && $n > 0 ? 'count--due' : '' }}">{{ $n }}</span></a>
            @endforeach
        </nav>

        <form class="cat-filters leads-filters" method="get" action="{{ route('sites.leads', $tenant->id) }}" role="search" aria-label="Find messages">
            @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
            <div class="field cat-filters__search">
                <label class="sr-only" for="q">Search</label>
                <div class="cat-filters__box"><x-icon name="search" /><input class="input" type="search" id="q" name="q" value="{{ $search }}" maxlength="80" placeholder="Name, email, phone or words" autocomplete="off"></div>
            </div>
            <div class="field">
                <label class="sr-only" for="kind">Form</label>
                <select class="input" id="kind" name="kind">
                    <option value="">All forms</option>
                    @foreach (SiteLead::KINDS as $k)<option value="{{ $k }}" @selected($kind === $k)>{{ SiteLead::kindLabel($k) }}</option>@endforeach
                </select>
            </div>
            <div class="cat-filters__go"><button class="btn btn--secondary" type="submit" data-no-pending>Show</button></div>
        </form>

        @if ($leads->isEmpty())
            <div class="empty" style="margin-top:16px">
                <h2>{{ $filtered ? 'Nothing matches' : ($status === 'new' ? 'You are all caught up' : ($status === 'archived' ? 'Nothing archived' : 'Inbox is empty')) }}</h2>
                <p>{{ $filtered ? 'Try other words or all forms.' : 'New messages show up here as they arrive.' }}</p>
                @if ($filtered || $status)<a class="btn btn--secondary" href="{{ route('sites.leads', $tenant->id) }}">See the inbox</a>@endif
            </div>
        @else
            <div class="table-wrap">
                <table class="table table--stack leads-table">
                    <caption class="sr-only">Messages, page {{ $leads->currentPage() }} of {{ $leads->lastPage() }}, newest first</caption>
                    <thead>
                        <tr><th scope="col">From</th><th scope="col">Message</th><th scope="col">Form</th><th scope="col">Received</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($leads as $lead)
                            @php
                                $who = $lead->name !== '' ? $lead->name : ($lead->email !== '' ? $lead->email : $lead->phone);
                                $initials = collect(preg_split('/[\s@.]+/', trim($who)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
                                $preview = $lead->message ?: collect($lead->fields)->map(fn ($v, $k) => $k.': '.$v)->implode(' · ');
                            @endphp
                            <tr @class(['is-due' => $lead->status === 'new'])>
                                <td data-label="From"><div class="who-cell"><span class="avatar tint-{{ crc32($who) % 6 }}" aria-hidden="true">{{ $initials ?: '?' }}</span><div><a class="row-link" href="{{ route('sites.leads.show', [$tenant->id, $lead->id]) }}"><strong>{{ $who }}</strong></a>@if ($lead->status === 'new')<span class="badge badge--warn">New</span>@endif<span>{{ $lead->name !== '' ? ($lead->email ?: $lead->phone) : '' }}</span></div></div></td>
                                <td data-label="Message"><span class="lead-preview">{{ \Illuminate\Support\Str::limit($preview, 110) }}</span></td>
                                <td data-label="Form">{{ SiteLead::kindLabel($lead->kind) }}<span class="sub">{{ $lead->form_title }}</span></td>
                                <td data-label="Received">{{ $lead->created_at->local()->format('j M, H:i') }}<span class="sub">{{ $lead->created_at->diffForHumans() }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="pagination">
                <p>Showing <span class="num">{{ $leads->firstItem() }}</span> to <span class="num">{{ $leads->lastItem() }}</span> of <span class="num">{{ $leads->total() }}</span> {{ $word($leads->total()) }}</p>
                @if ($leads->hasPages())
                    <nav class="pager" aria-label="Pages">
                        @if ($leads->onFirstPage())<span class="btn btn--secondary btn--sm" aria-disabled="true">Previous</span>@else<a class="btn btn--secondary btn--sm" href="{{ $leads->previousPageUrl() }}" rel="prev">Previous</a>@endif
                        @if ($leads->hasMorePages())<a class="btn btn--secondary btn--sm" href="{{ $leads->nextPageUrl() }}" rel="next">Next</a>@else<span class="btn btn--secondary btn--sm" aria-disabled="true">Next</span>@endif
                    </nav>
                @endif
            </div>
        @endif
    @endif
@endsection
