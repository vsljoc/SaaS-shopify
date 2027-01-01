{{-- Which payment gateway, when there is a choice. Needs $ways (provider => name). --}}
@if (count($ways) > 1)
<fieldset class="field fieldset" data-ways><legend class="label">Pay with</legend>
    <div class="seg-radio">@foreach ($ways as $way => $label)<label><input type="radio" name="provider" value="{{ $way }}" @checked($loop->first)><span>{{ $label }}</span></label>@endforeach</div>
</fieldset>
@else
<input type="hidden" name="provider" value="{{ array_key_first($ways) }}">
@endif
