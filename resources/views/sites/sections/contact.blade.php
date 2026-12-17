{{--
    Contact: the email (or the phone) set as the biggest line, in each template's voice.
      modern     dark band, short lead, the address large, an inverted button
      editorial  a centred line, the address in italic accent
      business   a framed panel: heading and text left, the address and a button right
      creative   a small lead, then the address as the largest line on the page
    Phone, address and a map link sit underneath when filled. $data: email, tel (validated), form.
    With the form on (Types\Contact::leadForm) every template uses one layout: the heading, text and
    ways to reach you on one side, the form on the other (partials.lead-form, design/notes/LEADS.md).
--}}
@php
    use App\Site\Sections\SectionView as V;

    $t = V::tpl($ctx);
    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $text = trim((string) $settings['text']);
    $email = $data['email'];
    $tel = $data['tel'];
    $phone = trim((string) $settings['phone']);
    $address = trim((string) $settings['address']);
    $map = $ctx->href($settings['map_link']);
    // The big line: the email, or the phone when there is no email.
    $lineHref = $email ? 'mailto:'.$email : $tel;
    $lineText = $email ?: ($tel ? $phone : null);
    $lineField = $email ? (V::email($settings['email']) === $email ? 'email' : null) : 'phone';
    $button = filled($settings['button_label']) && $lineHref ? $settings['button_label'] : null;
    $labelled = $heading !== '' ? ' aria-labelledby="'.e($id).'-title"' : ' aria-label="Contact"';
    $more = ($email && $tel) || $address !== '' || $map;
@endphp
@if ($data['form'])
    @php
        $defaultBg = match ($t) { 'editorial' => 'surface', 'modern' => 'ink', default => '' };
    @endphp
    <section class="sf-section sf-sec-contact sf-contact-form {{ V::background($settings['background'], $defaultBg) }}" id="{{ $id }}"{!! $labelled !!}>
        <div class="wrap sf-contact-form__grid">
            <div class="sf-contact-form__intro">
                @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                @if ($text !== '')<p class="sf-contact__text sf-pre"{!! $ctx->edit('text') !!}>{{ $text }}</p>@endif
                @if ($lineText)<a class="sf-contact-form__line" href="{{ $lineHref }}"{!! $lineField ? $ctx->edit($lineField) : '' !!}>{{ $lineText }}</a>@endif
                @if ($more) @include('sites.sections.partials.contact-details') @endif
            </div>
            <div class="sf-contact-form__card">
                @include('sites.sections.partials.lead-form', [
                    'form' => $data['form'],
                    'submit' => trim((string) ($settings['submit_label'] ?? '')) ?: 'Send message',
                ])
            </div>
        </div>
    </section>
@elseif ($t === 'editorial')
    <section class="sf-section sf-sec-contact sf-contact {{ V::background($settings['background'], 'surface') }}" id="{{ $id }}"{!! $labelled !!}>
        <div class="wrap">
            @if ($heading !== '')<{{ $tag }} class="display tpl-ed-contact__title" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
            @if ($text !== '')<p class="sf-contact__text"{!! $ctx->edit('text') !!}>{{ $text }}</p>@endif
            @if ($lineText)<a class="sf-contact__line" href="{{ $lineHref }}"{!! $lineField ? $ctx->edit($lineField) : '' !!}>{{ $lineText }}</a>@endif
            @if ($more) @include('sites.sections.partials.contact-details') @endif
        </div>
    </section>
@elseif ($t === 'business')
    <section class="sf-section sf-sec-contact {{ V::background($settings['background']) }}" id="{{ $id }}"{!! $labelled !!}>
        <div class="wrap">
            <div class="tpl-biz-contact">
                <div>
                    @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                    @if ($text !== '')<p class="sf-pre"{!! $ctx->edit('text') !!}>{{ $text }}</p>@endif
                </div>
                <div class="tpl-biz-contact__act">
                    @if ($lineText)<a class="sf-contact__line" href="{{ $lineHref }}"{!! $lineField ? $ctx->edit($lineField) : '' !!}>{{ $lineText }}</a>@endif
                    @if ($button)<a class="sf-btn" href="{{ $lineHref }}"><span{!! $ctx->edit('button_label') !!}>{{ $button }}</span></a>@endif
                    @if ($more) @include('sites.sections.partials.contact-details') @endif
                </div>
            </div>
        </div>
    </section>
@elseif ($t === 'creative')
    <section class="sf-section sf-sec-contact tpl-cr-contact {{ V::background($settings['background']) }}" id="{{ $id }}"{!! $labelled !!}>
        <div class="wrap">
            @if ($heading !== '')<{{ $tag }} id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
            @if ($text !== '')<p class="sf-contact__text"{!! $ctx->edit('text') !!}>{{ $text }}</p>@endif
            @if ($lineText)<a class="sf-contact__line display" href="{{ $lineHref }}"{!! $lineField ? $ctx->edit($lineField) : '' !!}>{{ $lineText }}</a>@endif
            @if ($more) @include('sites.sections.partials.contact-details') @endif
        </div>
    </section>
@else
    <section class="sf-section sf-sec-contact sf-contact {{ V::background($settings['background'], 'ink') }}" id="{{ $id }}"{!! $labelled !!}>
        <div class="wrap">
            <div>
                @if ($heading !== '')<{{ $tag }} class="sf-h2 display tpl-contact__lead" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                @if ($text !== '')<p class="sf-contact__text"{!! $ctx->edit('text') !!}>{{ $text }}</p>@endif
                @if ($lineText)<a class="sf-contact__line" href="{{ $lineHref }}"{!! $lineField ? $ctx->edit($lineField) : '' !!}>{{ $lineText }}</a>@endif
                @if ($more) @include('sites.sections.partials.contact-details') @endif
            </div>
            @if ($button)<a class="sf-btn tpl-btn-invert" href="{{ $lineHref }}"><span{!! $ctx->edit('button_label') !!}>{{ $button }}</span></a>@endif
        </div>
    </section>
@endif
