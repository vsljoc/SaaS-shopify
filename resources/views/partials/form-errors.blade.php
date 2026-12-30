{{-- Everything that stopped a save, at the top of the form it belongs to. Needs $form (the form's "_form" value); null is a form without one. --}}
@if ($errors->any() && old('_form') === $form)
<div class="alert alert--bad" role="alert" data-form-errors>
    @if (count($errors->all()) === 1)
        {{ $errors->first() }}
    @else
        <ul>@foreach (array_unique($errors->all()) as $message)<li>{{ $message }}</li>@endforeach</ul>
    @endif
</div>
@endif
