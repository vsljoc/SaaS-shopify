{{--
    The keys of one payment provider: switch, test or live, keys, webhook. Used for stores (admin/payment-settings) and
    for the platform (platform/gateways). Needs $provider, $p (its summary), $action (PUT), $check (POST, tries the keys),
    $first, $errors with a bag named after the provider; $payers ("Shoppers") and $place ("at checkout") name who pays where.
--}}
@php
    $bag = $errors->getBag($provider);
    $mine = old('provider') === $provider;
    $active = $mine ? (bool) old('is_active') : $p['is_active'];
    $testMode = $mine ? old('is_test_mode', '1') === '1' : $p['is_test_mode'];
    $c = \App\Payments\GatewayCopy::for($provider);
    $extras = $c['extra'] ?? [];
    $id = fn (string $field): string => $provider.'-'.str_replace(['_', '.'], '-', $field);
    // Fields in page order: keys, extras that sit with the keys, then the webhook block.
    $rows = [];
    foreach (array_diff_key($p['fields'], ['webhook_secret' => true]) as $field => $label) {
        $rows[] = ['kind' => 'secret', 'field' => $field, 'label' => $label];
    }
    foreach (['keys', 'hook'] as $where) {
        if ($where === 'hook') {
            $rows[] = ['kind' => 'hook'];
        }
        foreach ($extras as $key => $extra) {
            if ($extra['where'] === $where) {
                $rows[] = ['kind' => 'extra', 'field' => $key, 'name' => $key, 'key' => $key, 'extra' => ['label' => $p['extra_fields'][$key] ?? $extra['label']] + $extra];
            }
        }
    }
    if (isset($p['fields']['webhook_secret'])) {
        $rows[] = ['kind' => 'secret', 'field' => 'webhook_secret', 'label' => $p['fields']['webhook_secret']];
    }
    $labelFor = fn (string $field): ?string => $p['fields'][$field] ?? $p['extra_fields'][$field] ?? $extras[$field]['label'] ?? null;
    $keysNeeded = mb_strtolower($p['fields']['api_key'] ?? 'key').' and '.mb_strtolower($p['fields']['api_secret'] ?? 'secret');
    $webhookUrl = $p['webhook_url'] ?? null;
@endphp
<section class="settings__row" aria-labelledby="{{ $provider }}-h">
    <div class="settings__label">
        <h2 id="{{ $provider }}-h">{{ $p['label'] }}</h2>
        <p>{{ $c['about'] }}</p>
    </div>
    <div class="settings__panel">
        <form method="POST" action="{{ $action }}" data-dirty-guard>
            @csrf @method('PUT')
            <input type="hidden" name="provider" value="{{ $provider }}">

            @if ($bag->any())
                <div class="errors-summary" role="alert" style="margin-bottom:18px">
                    <p><strong>{{ $p['label'] }} settings were not saved.</strong></p>
                    <ul>
                        @foreach ($bag->keys() as $field)
                            <li>@if ($labelFor($field))<a href="#{{ $id($field) }}">{{ $labelFor($field) }}</a>: @endif{{ $bag->first($field) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="provider-state">
                @if ($p['saved_count'] === 0 && ! $p['is_active'])
                    <span class="badge badge--plain">Not set up</span>
                @else
                    <span class="badge {{ $p['is_test_mode'] ? ($p['is_active'] ? 'badge--warn' : 'badge--info') : 'badge--ok' }}">{{ $p['is_test_mode'] ? 'Test mode' : 'Live mode' }}</span>
                    <span class="badge badge--plain">{{ $p['saved_count'] }} of {{ count($p['fields']) }} keys saved</span>
                    <span class="badge badge--plain">{{ $p['is_active'] ? 'On' : 'Off' }} at checkout</span>
                @endif
            </div>

            <div class="switch-row">
                <div><label class="label" for="{{ $id('is_active') }}">Offer {{ $p['label'] }} at checkout</label><p class="hint" id="{{ $id('is_active') }}-hint">Needs the {{ $keysNeeded }}. {{ $payers }} see {{ $p['label'] }} as a way to pay.</p></div>
                <span class="switch"><input type="hidden" name="is_active" value="0"><input type="checkbox" id="{{ $id('is_active') }}" name="is_active" value="1" aria-describedby="{{ $id('is_active') }}-hint" @checked($active)><span></span></span>
            </div>
            @if ($bag->first('is_active'))<p class="error">{{ $bag->first('is_active') }}</p>@endif

            <fieldset class="field" aria-describedby="{{ $provider }}-mode-hint">
                <legend class="label">Mode</legend>
                <div class="seg-radio">
                    <label><input type="radio" name="is_test_mode" value="1" @if ($p['is_active'] && ! $p['is_test_mode']) data-warn-if='["1"]' data-warn="{{ $p['label'] }} takes real payments now. In test mode no money moves and nobody can really pay." @endif @checked($testMode)><span>Test</span></label>
                    <label><input type="radio" name="is_test_mode" value="0" @checked(! $testMode)><span>Live</span></label>
                </div>
                <p class="hint" id="{{ $provider }}-mode-hint">{{ $c['mode'] }} Live mode and checkout need the {{ $keysNeeded }}.</p>
            </fieldset>

            @foreach ($rows as $row)
                @if ($row['kind'] === 'hook')
                    <div class="hook">
                        <h3>Webhook</h3>
                        @if (filled($webhookUrl))
                            <p class="hint">{{ $c['hook'] }}</p>
                            <div class="field">
                                <label class="label" for="{{ $id('webhook_url') }}">Webhook address</label>
                                <div class="copy-field">
                                    <input class="input" id="{{ $id('webhook_url') }}" type="text" readonly value="{{ $webhookUrl }}" spellcheck="false">
                                    <button class="btn btn--secondary" type="button" data-copy="{{ $id('webhook_url') }}" data-no-pending hidden><svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="8.5" y="8.5" width="11" height="11" rx="2"/><path d="M15.5 8.5V6a1.5 1.5 0 0 0-1.5-1.5H6A1.5 1.5 0 0 0 4.5 6v8A1.5 1.5 0 0 0 6 15.5h2.5"/></svg><span data-copy-label>Copy</span><span class="sr-only"> webhook address</span></button>
                                </div>
                            </div>
                        @endif
                    @continue
                @endif
                @php
                    $field = $row['field'];
                    $fid = $id($field);
                    $err = $bag->first($field);
                @endphp
                @if ($row['kind'] === 'extra')
                    @php
                        $extra = $row['extra'];
                    @endphp
                    <div class="field">
                        <label class="label" for="{{ $fid }}">{{ $extra['label'] }}</label>
                        <input class="input" id="{{ $fid }}" name="{{ $row['name'] }}" type="text" @if ($field === 'client_version') pattern="[0-9]{1,3}" data-wrong="Only the version number, like 1" @endif @if ($extra['inputmode']) inputmode="{{ $extra['inputmode'] }}" @endif maxlength="{{ $extra['maxlength'] }}" autocomplete="off" spellcheck="false" value="{{ $mine ? (string) old($field, '') : (string) ($p['extra'][$row['key']] ?? '') }}" aria-describedby="{{ $err ? $fid.'-err ' : '' }}{{ $fid }}-hint" @if ($err) aria-invalid="true" @endif @if ($extra['style']) style="{{ $extra['style'] }}" @endif>
                        @if ($err)<p class="error" id="{{ $fid }}-err">{{ $err }}</p>@endif
                        <p class="hint" id="{{ $fid }}-hint">{{ $extra['hint'] }}</p>
                    </div>
                @else
                    @php
                        $type = $field === 'api_key' ? 'text' : 'password';
                        $optional = $field === 'webhook_secret' && $provider !== 'phonepe';
                    @endphp
                    <div class="field">
                        <label class="label" for="{{ $fid }}">{{ $row['label'] }}@if ($optional) <span class="opt">(optional)</span>@endif</label>
                        @if ($p['saved'][$field] ?? false)
                            <details class="secret" @if ($err) open @endif>
                                <summary><span class="secret__saved"><span class="secret__dots" aria-hidden="true">••••••••••••</span><span class="badge badge--ok">Saved</span></span><span class="secret__btn"><span class="when-closed">Replace key</span><span class="when-open">Keep saved key</span></span></summary>
                                <div class="secret__new">
                                    <input class="input" id="{{ $fid }}" name="{{ $field }}" type="{{ $type }}" autocomplete="off" spellcheck="false" maxlength="500" aria-describedby="{{ $err ? $fid.'-err ' : '' }}{{ $fid }}-hint" @if ($err) aria-invalid="true" @endif>
                                    @if ($err)<p class="error" id="{{ $fid }}-err">{{ $err }}</p>@endif
                                    <p class="hint" id="{{ $fid }}-hint">Paste the new value. Leave empty to keep the saved one.</p>
                                </div>
                            </details>
                        @else
                            <input class="input" id="{{ $fid }}" name="{{ $field }}" type="{{ $type }}" autocomplete="off" spellcheck="false" maxlength="500" @if (in_array($field, ['api_key', 'api_secret'], true)) data-need-if="is_active=1|is_test_mode=0" data-miss="{{ $p['label'] }} needs this before it is switched on or goes live" @endif @if (isset($c['placeholders'][$field])) placeholder="{{ $c['placeholders'][$field] }}" @endif aria-describedby="{{ $err ? $fid.'-err ' : '' }}{{ $fid }}-hint" @if ($err) aria-invalid="true" @endif>
                            @if ($err)<p class="error" id="{{ $fid }}-err">{{ $err }}</p>@endif
                            <p class="hint" id="{{ $fid }}-hint">{{ $field === 'webhook_secret' ? 'Not saved yet. '.$c['webhook'] : 'Not saved yet. Once saved, it is never shown again.' }}</p>
                        @endif
                    </div>
                @endif
            @endforeach
            </div>{{-- .hook --}}

            <div class="form-actions"><button class="btn {{ $first ? '' : 'btn--secondary' }}" type="submit">Save {{ $p['label'] }} settings</button></div>
        </form>
        @if (($p['saved']['api_key'] ?? false) && ($p['saved']['api_secret'] ?? false))
            <form method="POST" action="{{ $check }}" style="margin-top:12px">@csrf<button class="btn btn--secondary btn--sm" type="submit">Try the saved keys</button> <span class="hint">Asks {{ $p['label'] }} whether it knows them. No money moves.</span></form>
        @endif
    </div>
</section>
