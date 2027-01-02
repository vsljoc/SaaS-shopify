{{--
    A site form that sends a message to the owner (design/notes/LEADS.md).
    Needs: $ctx, $section, $form (App\Site\Leads\LeadForm), $submit (button label).
    Optional: $hidden (name => value, sent with the form), $labels (field => label), $class, $inline.
    A custom form ($form->questions) asks its own questions (partials.form-question) instead.
    A form with choices ($form->choices) shows them as a list ("service"), choices2 as a
    second one ("option"); with askDate a date field.

    On a live page it posts to tenant.leads.store; in the editor, previews and template demos it is
    inert (data-sf-inert). Without script the server sends the visitor back here with a thank-you
    (session "lead_sent" = this section) or its errors (error bag "lead_<section id>").
    storefront.js sends it with fetch and swaps in the same thank-you line.
    The "website" field is a trap for bots: people never see it.
--}}
@php
    use App\Site\Leads\FormToken;

    $sid = (string) $section['id'];
    $action = $ctx->leadAction($sid);
    // Errors and the thank-you only exist on the live page (a demo or the editor has no session flash).
    $bag = $action && isset($errors) ? $errors->getBag('lead_'.$sid) : new Illuminate\Support\MessageBag();
    $sent = $action !== null && session('lead_sent') === $sid;
    $value = fn (string $key) => $bag->any() ? (string) old($key, '') : '';
    $labels = ($labels ?? []) + ['name' => 'Your name', 'email' => 'Email', 'phone' => 'Phone', 'message' => 'Message'];
    $types = ['name' => 'text', 'email' => 'email', 'phone' => 'tel'];
    $auto = ['name' => 'name', 'email' => 'email', 'phone' => 'tel'];
    $max = ['name' => 120, 'email' => 254, 'phone' => 40, 'message' => 2000];
    $fid = 'lf-'.$sid;
    // What the visitor was looking at (?about=, from the button they pressed): a choice of this form is
    // picked for them, anything else is shown and sent along.
    $asked = $form->takesAbout && ! $ctx->editing ? App\Site\Leads\LeadForm::about($ctx->query['about'] ?? '') : '';
    $picked = ['service' => App\Site\Leads\LeadForm::pick($asked, $form->choices), 'option' => App\Site\Leads\LeadForm::pick($asked, $form->choices2)];
    $about = $bag->any() ? App\Site\Leads\LeadForm::about(old('about', '')) : ($picked['service'] ?? $picked['option'] ?? null ? '' : $asked);
@endphp
<div class="sf-lead{{ empty($inline) ? '' : ' sf-lead--inline' }}" data-sf-lead>
    <p class="sf-lead__done" role="status" data-sf-lead-done @unless ($sent) hidden @endunless>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
        <span{!! $ctx->edit('success_text') !!}>{{ $form->successText }}</span>
    </p>
    @unless ($sent)
        <form class="sf-lead__form {{ $class ?? '' }}" method="post" action="{{ $action ?? '#' }}" @if ($form->askPhoto || collect($form->questions)->contains('type', 'photo')) enctype="multipart/form-data" @endif data-sf-lead-form @unless ($action) data-sf-inert @endunless @if ($bag->any()) data-sf-lead-errors @endif @if ($asked !== '') data-sf-asked @endif>
            @csrf
            <input type="hidden" name="{{ FormToken::FIELD }}" value="{{ FormToken::issue() }}">
            @foreach ($hidden ?? [] as $name => $v)<input type="hidden" name="{{ $name }}" value="{{ $v }}">@endforeach
            <div class="sf-hp" aria-hidden="true"><label>Leave this empty<input name="website" tabindex="-1" autocomplete="off"></label></div>
            @if ($about !== '')
                <p class="sf-lead__about" data-sf-about><span>About</span> <b>{{ $about }}</b><input type="hidden" name="about" value="{{ $about }}"><button type="button" hidden data-sf-about-off>Remove<span class="sr-only"> {{ $about }}</span></button></p>
            @endif
            @foreach ($form->questions as $q) @include('sites.sections.partials.form-question') @endforeach
            @foreach ($form->questions ? [] : App\Site\Leads\LeadForm::FIELDS as $field)
                @if ($field === 'message')
                    @foreach ([['service', $form->choices, $form->choiceLabel, 'form_choice_label'], ['option', $form->choices2, $form->choice2Label, 'form_choice2_label']] as [$pick, $options, $pickLabel, $pickField])
                        @continue ($options === [])
                        @php $err = $bag->first($pick); @endphp
                        <label class="sf-lead__field">
                            <span{!! $ctx->edit($pickField) !!}>{{ $pickLabel }}</span>
                            <select id="{{ $fid }}-{{ $pick }}" name="{{ $pick }}" @if ($err) aria-invalid="true" aria-describedby="{{ $fid }}-{{ $pick }}-err" @endif>
                                <option value="">Choose one</option>
                                @foreach ($options as $choice)<option value="{{ $choice }}" @selected(($bag->any() ? $value($pick) : $picked[$pick]) === $choice)>{{ $choice }}</option>@endforeach
                            </select>
                            <em class="sf-lead__err" id="{{ $fid }}-{{ $pick }}-err" data-sf-lead-err="{{ $pick }}" @unless ($err) hidden @endunless>{{ $err }}</em>
                        </label>
                    @endforeach
                    @if ($form->askPhoto)
                        @php $err = $bag->first('photo'); @endphp
                        <label class="sf-lead__field sf-lead__wide sf-lead__file">
                            <span><span{!! $ctx->edit('form_photo_label') !!}>{{ $form->photoLabel }}</span><small> (JPG, PNG or WebP, up to {{ App\Site\Leads\LeadForm::photoMaxLabel() }})</small></span>
                            <input id="{{ $fid }}-photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-sf-lead-photo data-max-kb="{{ App\Site\Leads\LeadForm::photoMaxKb() }}" data-max-label="{{ App\Site\Leads\LeadForm::photoMaxLabel() }}" @if ($err) aria-invalid="true" aria-describedby="{{ $fid }}-photo-err" @endif>
                            <img class="sf-lead__preview" alt="" hidden data-sf-lead-preview>
                            <em class="sf-lead__err" id="{{ $fid }}-photo-err" data-sf-lead-err="photo" @unless ($err) hidden @endunless>{{ $err }}</em>
                        </label>
                    @endif
                    @if ($form->askDate)
                        @php $err = $bag->first('date'); @endphp
                        <label class="sf-lead__field">
                            <span><span{!! $ctx->edit('form_date_label') !!}>{{ $form->dateLabel }}</span><small> (optional)</small></span>
                            <input id="{{ $fid }}-date" type="date" name="date" value="{{ $value('date') }}" @unless ($form->pastDates) min="{{ now()->format('Y-m-d') }}" @endunless @if ($err) aria-invalid="true" aria-describedby="{{ $fid }}-date-err" @endif>
                            <em class="sf-lead__err" id="{{ $fid }}-date-err" data-sf-lead-err="date" @unless ($err) hidden @endunless>{{ $err }}</em>
                        </label>
                    @endif
                @endif
                @continue (! $form->has($field))
                @php $err = $bag->first($field); @endphp
                <label class="sf-lead__field{{ $field === 'message' ? ' sf-lead__wide' : '' }}">
                    <span>{{ $labels[$field] }}@unless ($form->requires($field))<small> (optional)</small>@endunless</span>
                    @if ($field === 'message')
                        <textarea id="{{ $fid }}-{{ $field }}" name="message" rows="4" maxlength="{{ $max[$field] }}" @if ($form->requires($field)) required @endif @if ($err) aria-invalid="true" aria-describedby="{{ $fid }}-{{ $field }}-err" @endif>{{ $value($field) }}</textarea>
                    @else
                        <input id="{{ $fid }}-{{ $field }}" type="{{ $types[$field] }}" name="{{ $field }}" maxlength="{{ $max[$field] }}" autocomplete="{{ $auto[$field] }}" value="{{ $value($field) }}" @unless (empty($inline)) placeholder="{{ $labels[$field] }}" @endunless @if ($form->requires($field)) required @endif @if ($err) aria-invalid="true" aria-describedby="{{ $fid }}-{{ $field }}-err" @endif>
                    @endif
                    <em class="sf-lead__err" id="{{ $fid }}-{{ $field }}-err" data-sf-lead-err="{{ $field }}" @unless ($err) hidden @endunless>{{ $err }}</em>
                </label>
            @endforeach
            <div class="sf-lead__foot">
                <button class="sf-btn" type="submit"><span{!! $ctx->edit('submit_label') !!}>{{ $submit }}</span></button>
                <p class="sf-lead__error" role="alert" data-sf-lead-error @unless ($bag->has('form')) hidden @endunless>{{ $bag->first('form') }}</p>
            </div>
        </form>
    @endunless
</div>
