{{-- One question of a custom form. Needs: $q (App\Site\Leads\Question), $ctx, $bag, $fid. --}}
@php
    $name = $q->name();
    $qid = $fid.'-'.$q->id;
    $err = $bag->first($name) ?: $bag->first($name.'.*');
    $was = $bag->any() ? old($name) : null;
    $text = is_scalar($was) ? (string) $was : '';
    $group = $q->type === 'several' || ($q->type === 'choice' && ! $q->asList);
    $describe = trim(($q->help !== '' ? $qid.'-help ' : '').($err ? $qid.'-err' : ''));
    $attrs = ($err ? ' aria-invalid="true"' : '').($describe !== '' ? ' aria-describedby="'.e($describe).'"' : '');
    $must = $q->required ? ' required' : '';
    $class = 'sf-lead__field'.($q->wide || $group || $q->type === 'agree' ? ' sf-lead__wide' : '');
@endphp
@if ($group)
    <fieldset class="{{ $class }} sf-lead__group"{!! $describe !== '' ? ' aria-describedby="'.e($describe).'"' : '' !!}>
        <legend><span{!! $ctx->edit('label', $q->index) !!}>{{ $q->label }}</span>@unless ($q->required)<small> (optional)</small>@endunless</legend>
        <div class="sf-lead__picks">
            @foreach ($q->options as $option)
                <label><input type="{{ $q->type === 'several' ? 'checkbox' : 'radio' }}" name="{{ $name }}{{ $q->type === 'several' ? '[]' : '' }}" value="{{ $option }}" @checked($q->type === 'several' ? in_array($option, (array) $was, true) : $text === $option)@if ($q->type === 'choice'){!! $must !!}@endif><span>{{ $option }}</span></label>
            @endforeach
        </div>
@elseif ($q->type === 'agree')
    <div class="{{ $class }}">
        <label class="sf-lead__tick"><input id="{{ $qid }}" type="checkbox" name="{{ $name }}" value="1" @checked($text === '1'){!! $must.$attrs !!}><span><span{!! $ctx->edit('label', $q->index) !!}>{{ $q->label }}</span></span></label>
@else
    <div class="{{ $class }}{{ $q->type === 'photo' ? ' sf-lead__file' : '' }}">
        <label for="{{ $qid }}"><span{!! $ctx->edit('label', $q->index) !!}>{{ $q->label }}</span>@if ($q->type === 'photo')<small> (JPG, PNG or WebP, up to {{ App\Site\Leads\LeadForm::photoMaxLabel() }})</small>@endif @unless ($q->required)<small> (optional)</small>@endunless</label>
        @switch ($q->type)
            @case('long')
                <textarea id="{{ $qid }}" name="{{ $name }}" rows="4" maxlength="3000"{!! $must.$attrs !!}>{{ $text }}</textarea>
                @break
            @case('choice')
                <select id="{{ $qid }}" name="{{ $name }}"{!! $must.$attrs !!}>
                    <option value="">Choose one</option>
                    @foreach ($q->options as $option)<option value="{{ $option }}" @selected($text === $option)>{{ $option }}</option>@endforeach
                </select>
                @break
            @case('photo')
                <input id="{{ $qid }}" type="file" name="{{ $name }}" accept="image/jpeg,image/png,image/webp" data-sf-lead-photo data-max-kb="{{ App\Site\Leads\LeadForm::photoMaxKb() }}" data-max-label="{{ App\Site\Leads\LeadForm::photoMaxLabel() }}"{!! $must.$attrs !!}>
                <img class="sf-lead__preview" alt="" hidden data-sf-lead-preview>
                @break
            @default
                @php
                    [$input, $extra] = match ($q->type) {
                        'name' => ['text', 'maxlength="120" autocomplete="name"'],
                        'email' => ['email', 'maxlength="254" autocomplete="email"'],
                        'phone' => ['tel', 'maxlength="40" autocomplete="tel"'],
                        'number' => ['number', 'step="any" inputmode="decimal"'],
                        'date' => ['date', 'min="1900-01-01" max="2099-12-31"'],
                        default => ['text', 'maxlength="300"'],
                    };
                @endphp
                <input id="{{ $qid }}" type="{{ $input }}" name="{{ $name }}" value="{{ $text }}" {!! $extra.$must.$attrs !!}>
        @endswitch
@endif
        @if ($q->help !== '')<small class="sf-lead__help" id="{{ $qid }}-help"{!! $ctx->edit('help', $q->index) !!}>{{ $q->help }}</small>@endif
        <em class="sf-lead__err" id="{{ $qid }}-err" data-sf-lead-err="{{ $name }}" @unless ($err) hidden @endunless>{{ $err }}</em>
@if ($group)
    </fieldset>
@else
    </div>
@endif
