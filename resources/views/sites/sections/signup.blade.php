{{--
    Sign-up: a heading, a line of text and an email box (Types\Signup, design/notes/LEADS.md).
    Centred, or text on the left and the form on the right.
--}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $eyebrow = trim((string) ($settings['eyebrow'] ?? ''));
    $text = trim((string) ($settings['text'] ?? ''));
    $note = trim((string) ($settings['note'] ?? ''));
    $split = ($settings['align'] ?? 'center') === 'split';
@endphp
<section class="sf-section sf-sec-signup sf-signup{{ $split ? ' sf-signup--split' : '' }} {{ V::background($settings['background'], 'surface') }}" id="{{ $id }}" aria-labelledby="{{ $id }}-title">
    <div class="wrap sf-signup__inner">
        <div class="sf-signup__head">
            @if ($eyebrow !== '')<p class="sf-eyebrow"{!! $ctx->edit('eyebrow') !!}>{{ $eyebrow }}</p>@endif
            <{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>
            @if ($text !== '')<p class="sf-signup__text sf-pre"{!! $ctx->edit('text') !!}>{{ $text }}</p>@endif
        </div>
        <div class="sf-signup__form">
            @include('sites.sections.partials.lead-form', [
                'form' => $data['form'],
                'submit' => trim((string) ($settings['submit_label'] ?? '')) ?: 'Sign up',
                'labels' => ['email' => 'Your email', 'name' => 'Your name'],
                'inline' => true,
            ])
            @if ($note !== '')<p class="sf-signup__note"{!! $ctx->edit('note') !!}>{{ $note }}</p>@endif
        </div>
    </div>
</section>
