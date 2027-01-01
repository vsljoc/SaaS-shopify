{{--
    What an AI app may do, on which sites and for how long (App\Http\Controllers\Concerns\ChecksMcpRights).
    @include('mcp.partials.rights', ['scopes' => rights to offer, 'sites' => the person's sites, 'who' => 'The key'])
--}}
@php($ticked = old('scopes', $errors->any() ? [] : \App\Services\Mcp\McpKeys::SUGGESTED))
<fieldset class="cal-fieldset"><legend class="label">What it may do</legend>
    @foreach (array_intersect_key(\App\Services\Mcp\McpKeys::SCOPES, array_flip(array_intersect($scopes, \App\Services\Mcp\McpKeys::offeredTo(auth()->user())))) as $s => [$label, $about])
        <label class="check"><input type="checkbox" name="scopes[]" value="{{ $s }}" @checked(in_array($s, (array) $ticked, true))> <span><strong>{{ $label }}</strong><br><span class="hint">{{ $about }}</span></span></label>
    @endforeach
    @error('scopes')<p class="error">{{ $message }}</p>@enderror
</fieldset>
<fieldset class="cal-fieldset"><legend class="label">Which sites</legend>
    <label class="check"><input type="radio" name="reach" value="all" @checked(old('reach', 'all') === 'all')> <span>All my sites, also new ones</span></label>
    @if ($sites !== [])
    <label class="check"><input type="radio" name="reach" value="some" @checked(old('reach') === 'some')> <span>Only these. {{ $who }} cannot start new sites then.</span></label>
    <div class="mcp-sites">
        @foreach ($sites as $s)
            <label class="check"><input type="checkbox" name="sites[]" value="{{ $s->id }}" @checked(in_array($s->id, (array) old('sites', []), true))> <span>{{ $s->store_name }} <span class="hint">{{ $s->platform_host }}</span></span></label>
        @endforeach
    </div>
    @endif
    @error('sites')<p class="error">{{ $message }}</p>@enderror
</fieldset>
<div class="field"><label class="label" for="mcp-days">Works for</label>
    <select class="input" id="mcp-days" name="days">@foreach (\App\Services\Mcp\McpKeys::DAYS as $days => $label)<option value="{{ $days }}" @selected((int) old('days', 90) === $days)>{{ $label }}</option>@endforeach</select>@error('days')<p class="error">{{ $message }}</p>@enderror</div>
<div class="field"><label class="label" for="mcp-password">Your password</label><input class="input" id="mcp-password" name="current_password" type="password" autocomplete="current-password" required>@error('current_password')<p class="error">{{ $message }}</p>@enderror</div>
