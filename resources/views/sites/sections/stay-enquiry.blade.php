{{--
    Stay enquiry: the searched stay (place, dates, guests) as a summary card, then the enquiry form
    (with "form" on: partials.lead-form, design/notes/LEADS.md) and the email and WhatsApp buttons
    filled in with the search. Without a search it shows the "nothing searched" line and the
    change-search link.
--}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) ($settings['heading'] ?? ''));
    $search = $data['search'];
    $searched = $search->isSearch();
    $change = $ctx->href($settings['change_link'] ?? null);
    // Back to the search with the same values filled in.
    if ($change && $searched && ! str_contains($change, '#')) {
        $change .= (str_contains($change, '?') ? '&' : '?').http_build_query($search->toQuery());
    }
    $label = fn (string $key, string $fallback) => trim((string) ($settings[$key] ?? '')) ?: $fallback;
@endphp
<section class="sf-section sf-sec-enquiry {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Stay enquiry"@endif>
    <div class="wrap sf-enquiry">
        <div class="sf-enquiry__head">
            @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
            @if (filled($settings['text'] ?? ''))<p class="sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
        </div>

        <div class="sf-enquiry__card">
            @if ($searched)
                <dl class="sf-enquiry__facts">
                    @if ($search->destination !== '')<div><dt>Where</dt><dd>{{ $search->destination }}</dd></div>@endif
                    @if ($search->datesLabel())<div><dt>When</dt><dd>{{ $search->datesLabel() }}</dd></div>@endif
                    <div><dt>Who</dt><dd>{{ $search->guestsLabel() }}</dd></div>
                </dl>
            @else
                <p class="sf-enquiry__empty"{!! $ctx->edit('empty_text') !!}>{{ $label('empty_text', 'Search for a place and dates to start an enquiry.') }}</p>
            @endif

            @if ($searched && $data['form'])
                @include('sites.sections.partials.lead-form', [
                    'form' => $data['form'],
                    'submit' => $label('send_label', 'Send enquiry'),
                    'hidden' => $search->toQuery(),
                    'labels' => ['message' => 'Anything we should know?'],
                    'class' => 'sf-enquiry__form',
                ])
            @endif
            @if ($searched && ($data['mailto'] || $data['whatsapp']))
                <div class="sf-enquiry__actions{{ $data['form'] ? ' sf-enquiry__actions--alt' : '' }}">
                    @if ($data['form'])<span class="sf-enquiry__or">Or ask directly</span>@endif
                    @if ($data['mailto'])<a class="sf-btn{{ $data['form'] ? ' sf-btn--ghost' : '' }}" href="{{ $data['mailto'] }}"><span{!! $ctx->edit('email_label') !!}>{{ $label('email_label', 'Email us about this stay') }}</span></a>@endif
                    @if ($data['whatsapp'])<a class="sf-btn sf-btn--ghost" href="{{ $data['whatsapp'] }}" target="_blank" rel="noopener"><span{!! $ctx->edit('whatsapp_label') !!}>{{ $label('whatsapp_label', 'Ask on WhatsApp') }}</span></a>@endif
                </div>
            @elseif (! $searched && $ctx->editing)
                <p class="sf-enquiry__note">Visitors who search see their stay here, with {{ $data['form'] ? 'an enquiry form and ' : '' }}email and WhatsApp buttons.</p>
            @endif

            @if ($change)<a class="sf-enquiry__change" href="{{ $change }}"{!! $ctx->edit('change_label') !!}>{{ $label('change_label', 'Change search') }}</a>@endif
        </div>
    </div>
</section>
