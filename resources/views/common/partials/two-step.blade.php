{{-- Two-step sign-in in Account settings: off, being set up ($twoStepSecret), or on. --}}
@php
    $bag = $errors->twoStep;
    $codes = session('two_step_codes');
@endphp
<section class="settings__row" aria-labelledby="two-step" >
    <div class="settings__label">
        <h2 id="two-step">Two-step sign-in</h2>
        <p>Besides your password, a code from your phone. Nobody gets in with only your password.</p>
    </div>
    <div class="stack stack--tight">
        @if (session('two_step_needed'))<div class="alert alert--warn" role="alert"><x-icon name="alert" /><span><strong>Turn this on first.</strong> The platform screens can change everybody's sites, so they need two-step sign-in.</span></div>@endif
        @if ($codes)
            <div class="settings__panel" role="status">
                <h3>Keep these recovery codes</h3>
                <p>Each works once, when you don't have your phone. Print them or save them where only you can look. They are not shown again.</p>
                <ul class="two-step-codes">@foreach ($codes as $code)<li><code>{{ $code }}</code></li>@endforeach</ul>
            </div>
        @endif
        @if ($twoStepOn)
            <div class="settings__panel">
                <p><span class="badge badge--ok">On</span> since {{ $user->two_step_on_at->local()->format('j M Y') }}. {{ $twoStepLeft }} of 10 recovery codes left.</p>
                <form method="POST" action="{{ route('settings.two-step.codes') }}">
                    @csrf
                    <div class="field">
                        <label class="label" for="two-step-password">Your password</label>
                        @if ($bag->has('password'))<p class="error" id="two-step-password-error">{{ $bag->first('password') }}</p>@endif
                        <input class="input" type="password" id="two-step-password" name="password" autocomplete="current-password" required @if ($bag->has('password')) aria-invalid="true" aria-describedby="two-step-password-error" @endif>
                    </div>
                    <div class="form-actions form-actions--end">
                        <button class="btn btn--secondary" type="submit">New recovery codes</button>
                        <button class="btn btn--danger" type="submit" name="_method" value="DELETE" formaction="{{ route('settings.two-step.destroy') }}">Turn off</button>
                    </div>
                </form>
            </div>
        @elseif ($twoStepSecret)
            <form class="settings__panel" method="POST" action="{{ route('settings.two-step.confirm') }}">
                @csrf @method('PUT')
                <ol class="two-step-how">
                    <li>Install an authenticator app on your phone, such as Google Authenticator, Microsoft Authenticator or 2FAS.</li>
                    <li>In the app, add an account and scan this picture.
                        <div class="two-step-qr">{!! \App\Support\QrCode::svg(\App\Support\Totp::link($twoStepSecret, config('platform.name'), $user->email), 'The code to scan with your authenticator app') !!}</div>
                        <p class="hint">No camera? Type this key: <code>{{ implode(' ', str_split($twoStepSecret, 4)) }}</code></p></li>
                    <li>Type the six numbers the app shows now.</li>
                </ol>
                <div class="field">
                    <label class="label" for="two-step-code">Code</label>
                    @if ($bag->has('code'))<p class="error" id="two-step-code-error">{{ $bag->first('code') }}</p>@endif
                    <input class="input input--short" id="two-step-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required @if ($bag->has('code')) aria-invalid="true" aria-describedby="two-step-code-error" @endif>
                </div>
                <div class="form-actions form-actions--end"><button class="btn" type="submit">Turn on</button></div>
            </form>
        @else
            <form class="settings__panel" method="POST" action="{{ route('settings.two-step') }}">
                @csrf
                <div class="field">
                    <label class="label" for="two-step-password">Your password</label>
                    @if ($bag->has('password'))<p class="error" id="two-step-password-error">{{ $bag->first('password') }}</p>@endif
                    <input class="input" type="password" id="two-step-password" name="password" autocomplete="current-password" required @if ($bag->has('password')) aria-invalid="true" aria-describedby="two-step-password-error" @endif>
                </div>
                <div class="form-actions form-actions--end"><button class="btn btn--secondary" type="submit">Set it up</button></div>
            </form>
        @endif
    </div>
</section>
