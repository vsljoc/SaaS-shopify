{{-- After a refused save: what was typed, for resources/js/platform.js to put back into the form whose hidden "_form" field matches. --}}
@if ($errors->any() && old('_form'))
@php($typed = collect(session()->getOldInput())->except(['_token', '_method', 'consent', 'confirm', 'password'])->all())
<script type="application/json" data-old-input>{!! \Illuminate\Support\Js::encode($typed) !!}</script>
@endif
