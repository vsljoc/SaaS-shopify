@php
    $off = \App\Services\Push\Alerts::off((int) $user->id);
    $chats = rescue(fn () => app(\App\Services\Ai\ChatTeams::class)->settings((int) $user->id)['push'], true);
    $tools = app(\App\Services\ToolSwitches::class);
    $kinds = array_filter(\App\Services\Push\Alerts::KINDS, fn ($k, $key) => ($k[2] === null || $tools->on($k[2])) && ($key !== 'platform' || $user->isSuperAdmin()), ARRAY_FILTER_USE_BOTH);
@endphp
<section data-page="notifications" class="settings__row" id="notifications" aria-labelledby="s-push">
    <div class="settings__label">
        <h2 id="s-push">Notifications</h2>
        <p>On your phone or computer when something happens, also while {{ config('platform.name') }} is closed. Turn them on once on each device.</p>
    </div>
    <div class="settings__panel">
        @include('common.partials.push')
        <form method="POST" action="{{ route('settings.notifications') }}" class="push-kinds">
            @csrf
            @method('PUT')
            <fieldset><legend class="label">Tell me about</legend>
                @if ($tools->on('inbox'))
                    <label class="check"><input type="checkbox" name="on[]" value="chats" @checked($chats)><span><b>Chats that need a person</b><small>A visitor asks for a person or writes to you</small></span></label>
                @endif
                @foreach ($kinds as $key => [$label, $about])
                    <label class="check"><input type="checkbox" name="on[]" value="{{ $key }}" @checked(! in_array($key, $off, true))><span><b>{{ $label }}</b><small>{{ $about }}</small></span></label>
                @endforeach
            </fieldset>
            <div class="form-actions form-actions--end"><button class="btn btn--secondary" type="submit">Save choices</button></div>
        </form>
    </div>
</section>
