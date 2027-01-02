{{-- This browser's notifications (resources/js/platform.js). 'ask' => true: the card on Home, shown only while they are off and not put away. --}}
@php($ask = $ask ?? false)
@php($key = rescue(fn () => app(\App\Services\Push\WebPush::class)->publicKey(), '', false))
<div class="{{ $ask ? 'panel push-ask' : 'push-here' }}" data-push data-user="{{ auth()->id() }}" data-key="{{ $key }}" data-subscribe="{{ route('settings.push') }}" data-test="{{ route('settings.push.test') }}" data-sw="{{ asset('inbox-sw.js') }}" data-csrf="{{ csrf_token() }}" @if ($ask) data-push-ask hidden @endif>
    @if ($ask)<div><h2>Know it when it happens</h2><p class="hint">Get a notification on this device for a new order, booking, chat or message, also while {{ config('platform.name') }} is closed.</p></div>@endif
    <p data-push-state class="hint" role="status">{{ $ask ? '' : 'Checking whether this browser can show notifications…' }}</p>
    <div class="push-do">
        <button type="button" class="btn" data-push-on hidden>Turn on notifications</button>
        <button type="button" class="btn btn--secondary" data-push-test hidden>Send me a test</button>
        <button type="button" class="btn btn--ghost" data-push-off hidden>Turn off here</button>
        @if ($ask)<button type="button" class="btn btn--ghost" data-push-later>Not now</button>@endif
    </div>
</div>
