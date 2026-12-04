{{--
    The real e-mail the person is waiting for, drawn as an interface fragment.
    @include('auth.partials.mail-fragment', [
        'label' => 'accessible description', 'subject' => '...', 'to' => 'address or null',
        'lines' => [...], 'button' => '...', 'after' => [...],
    ])
--}}
<div class="mail-ui" data-ui role="img" aria-label="{{ $label }}">
    <div class="mail-ui__head">
        <p class="mail-ui__subject">{{ $subject }}</p>
        <p><span>From</span> {{ config('mail.from.name', config('platform.name')) }}</p>
        @if (! empty($to))<p><span>To</span> {{ $to }}</p>@endif
    </div>
    <div class="mail-ui__body">
        <p class="mail-ui__brand">{{ config('app.name') }}</p>
        <div class="mail-ui__card">
            <p class="mail-ui__hello">Hello!</p>
            @foreach ($lines as $line)<p>{{ $line }}</p>@endforeach
            <span class="mail-ui__btn">{{ $button }}</span>
            @foreach ($after as $line)<p>{{ $line }}</p>@endforeach
            <p>Regards,<br>{{ config('app.name') }}</p>
        </div>
    </div>
</div>
