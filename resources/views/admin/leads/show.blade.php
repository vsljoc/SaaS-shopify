@extends('layouts.admin', ['shellSite' => $tenant, 'nav' => 'leads', 'navCounts' => ['leads' => $newCount]])
@use('App\Models\Tenant\SiteLead')
@section('title', 'Message · '.$tenant->store_name)
@section('top', $tenant->store_name)

@php
    $who = $lead->who();
    $tel = preg_replace('/[^0-9+]/', '', $lead->phone);
    $wa = preg_replace('/\D/', '', $lead->phone);
    $subject = 'Re: '.($lead->form_title !== '' ? $lead->form_title : 'your message').' · '.$tenant->store_name;
@endphp

@section('content')
    <div class="page-head">
        <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('sites.leads', $tenant->id) }}">Leads</a><span aria-hidden="true">/</span><span aria-current="page">{{ $who }}</span></nav>
        <div>
            <h1>{{ $who }}</h1>
            <div class="order-meta">
                <span class="badge">{{ SiteLead::kindLabel($lead->kind) }}</span>
                @if ($lead->status === 'archived')<span class="badge">Archived</span>@endif
                <span>{{ $lead->form_title }} · received {{ $lead->created_at->local()->format('j M Y, H:i') }}</span>
            </div>
        </div>
        <div class="page-head__actions">
            @if ($lead->email !== '')<a class="btn" href="mailto:{{ $lead->email }}?subject={{ rawurlencode($subject) }}">Reply by email</a>@endif
            @if (strlen($wa) >= 8)<a class="btn btn--secondary" href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener">WhatsApp</a>@endif
        </div>
    </div>

    <div class="grid-rail">
        <div class="stack">
            <section class="panel" aria-labelledby="msg-h">
                <div class="panel__head"><h2 id="msg-h">{{ $lead->kind === 'form' ? 'Answers' : 'Message' }}</h2></div>
                <div class="panel__body">
                    @if (filled($lead->message))
                        <p class="lead-message">{{ $lead->message }}</p>
                    @elseif ($lead->kind !== 'form')
                        <p class="muted">No message: {{ $lead->kind === 'signup' ? 'they signed up with their email.' : 'only the details below.' }}</p>
                    @endif
                    @if ($lead->attachment)
                        <figure class="lead-photo">
                            <a href="{{ route('sites.leads.attachment', [$tenant->id, $lead->id]) }}" target="_blank" rel="noopener"><img src="{{ route('sites.leads.attachment', [$tenant->id, $lead->id]) }}" alt="The photo {{ $who }} attached"></a>
                            <figcaption><a class="btn btn--secondary btn--sm" href="{{ route('sites.leads.attachment', [$tenant->id, $lead->id]) }}?download=1">Download the photo</a></figcaption>
                        </figure>
                    @endif
                    @if ($lead->fields)
                        <dl class="totals lead-details{{ $lead->kind === 'form' ? ' lead-answers' : '' }}">
                            @foreach ($lead->fields as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach
                        </dl>
                    @endif
                </div>
            </section>
        </div>
        <div class="stack">
            <section class="panel" aria-labelledby="from-h">
                <div class="panel__head"><h2 id="from-h">From</h2></div>
                <div class="panel__body">
                    <div class="contact-lines">
                        @if ($lead->name !== '')<strong>{{ $lead->name }}</strong>@endif
                        @if ($lead->email !== '')<a href="mailto:{{ $lead->email }}">{{ $lead->email }}</a>@endif
                        @if ($lead->phone !== '')<a href="tel:{{ $tel }}">{{ $lead->phone }}</a>@endif
                    </div>
                    @if ($lead->source_url !== '')<p class="sub" style="margin-top:12px">Sent from {{ $lead->source_url }}</p>@endif
                </div>
            </section>
            <section class="panel" aria-labelledby="act-h">
                <div class="panel__head"><h2 id="act-h">Keep tidy</h2></div>
                <div class="panel__body stack">
                    <form method="POST" action="{{ route('sites.leads.status', [$tenant->id, $lead->id]) }}">
                        @csrf @method('PATCH')
                        @if ($lead->status === 'archived')
                            <input type="hidden" name="status" value="read"><button class="btn btn--secondary btn--sm" type="submit">Move back to inbox</button>
                        @else
                            <input type="hidden" name="status" value="archived"><button class="btn btn--secondary btn--sm" type="submit">Archive</button>
                        @endif
                    </form>
                    <form method="POST" action="{{ route('sites.leads.status', [$tenant->id, $lead->id]) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="new"><button class="btn btn--ghost btn--sm" type="submit">Mark as new</button>
                    </form>
                    <form method="POST" action="{{ route('sites.leads.destroy', [$tenant->id, $lead->id]) }}" data-confirm="The message and what came with it are gone for good. Archive it instead to keep it out of the way." data-confirm-title="Delete this message?" data-confirm-danger data-confirm-ok-label="Delete message">
                        @csrf @method('DELETE')
                        <button class="btn btn--danger btn--sm" type="submit"><x-icon name="trash" />Delete</button>
                    </form>
                </div>
            </section>
        </div>
    </div>
@endsection
