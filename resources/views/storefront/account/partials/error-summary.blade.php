{{-- Error summary for one settings form. $bag (MessageBag), $form (id prefix), $verb ("change your email"), $focus (bool). --}}
@if ($bag->any())
    @php($fieldCount = count($bag->keys()))
    <div class="sf-alert sf-alert--bad sfc-errors" id="{{ $form }}-error-summary" role="alert" tabindex="-1" aria-labelledby="{{ $form }}-error-title">
        <h3 id="{{ $form }}-error-title">Check {{ $fieldCount }} {{ \Illuminate\Support\Str::plural('field', $fieldCount) }} to {{ $verb }}</h3>
        <ul>
            @foreach ($bag->keys() as $field)
                <li><a href="#{{ $form }}-{{ $field }}">{{ $bag->first($field) }}</a></li>
            @endforeach
        </ul>
    </div>
@endif
