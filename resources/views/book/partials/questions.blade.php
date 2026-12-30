{{-- The owner's own questions. Needs $questions; $enforce false when the owner books for someone. --}}
@foreach ($questions as $q)
    @php($name = 'answers['.$q['id'].']')
    @php($key = 'answers.'.$q['id'])
    @php($required = $q['required'] && ($enforce ?? true))
    <div class="field"><label class="label" for="bk-{{ $q['id'] }}">{{ $q['label'] }}@unless ($required) <span class="opt">(optional)</span>@endunless</label>
        @if ($q['type'] === 'long')
            <textarea class="textarea" id="bk-{{ $q['id'] }}" name="{{ $name }}" rows="3" maxlength="2000" @required($required) @error($key) aria-invalid="true" @enderror>{{ old($key) }}</textarea>
        @elseif ($q['type'] === 'text')
            <input class="input" id="bk-{{ $q['id'] }}" name="{{ $name }}" value="{{ old($key) }}" maxlength="300" @required($required) @error($key) aria-invalid="true" @enderror>
        @else
            <select class="select" id="bk-{{ $q['id'] }}" name="{{ $name }}" @required($required) @error($key) aria-invalid="true" @enderror><option value="">Choose…</option>@foreach ($q['type'] === 'yes_no' ? ['Yes', 'No'] : $q['options'] as $o)<option value="{{ $o }}" @selected(old($key) === $o)>{{ $o }}</option>@endforeach</select>
        @endif
        @error($key)<span class="error">{{ $message }}</span>@enderror
    </div>
@endforeach
