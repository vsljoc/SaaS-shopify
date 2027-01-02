{{-- Custom form: the owner's own questions (Types\CustomForm), sent like every site form (partials.lead-form). --}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $text = trim((string) $settings['text']);
    $beside = $settings['layout'] === 'beside' && ($heading !== '' || $text !== '');
@endphp
<section class="sf-section sf-sec-custom-form sf-contact-form {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Form"@endif>
    <div class="wrap sf-contact-form__grid{{ $beside ? '' : ' sf-contact-form__grid--stacked' }}">
        @if ($heading !== '' || $text !== '')
            <div class="sf-contact-form__intro">
                @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                @if ($text !== '')<p class="sf-contact__text sf-pre"{!! $ctx->edit('text') !!}>{{ $text }}</p>@endif
            </div>
        @endif
        <div class="sf-contact-form__card">
            @include('sites.sections.partials.lead-form', ['form' => $data['form'], 'submit' => trim((string) $settings['submit_label']) ?: 'Send'])
        </div>
    </div>
</section>
