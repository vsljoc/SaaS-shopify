{{-- Fields of a coupon. Needs $c (App\Models\Tenant\Coupon, maybe new), $mine (show old input and errors here?). --}}
@use('App\Support\Rupees')
@php
    $id = 'c'.($c->id ?? 'n');
    $v = fn (string $k, $saved) => $mine ? old($k, $saved) : $saved;
    $kind = $v('kind', $c->kind ?? 'percent');
@endphp
@if ($mine && $errors->any())<div class="alert alert--bad" role="alert" style="margin-bottom:16px">{{ $errors->first() }}</div>@endif
<input type="hidden" name="_coupon" value="{{ $c->id ?? 'new' }}">
<div class="field"><label class="label" for="{{ $id }}-code">Code</label><input class="input" id="{{ $id }}-code" name="code" value="{{ $v('code', $c->code) }}" required maxlength="30" autocapitalize="characters" spellcheck="false" placeholder="WELCOME10"><p class="hint">What shoppers type. Small and capital letters count the same.</p></div>
<fieldset class="fieldset field"><legend class="label">It gives</legend><div class="choices">
    @foreach (\App\Models\Tenant\Coupon::KINDS as $k => $label)<label class="choice choice--radio"><input type="radio" name="kind" value="{{ $k }}" @checked($kind === $k) data-kind><span class="choice__title">{{ $label }}</span></label>@endforeach
</div></fieldset>
<div class="field-row" data-for="percent"><div class="field"><label class="label" for="{{ $id }}-percent">Percent</label><input class="input" id="{{ $id }}-percent" name="percent" type="number" min="1" max="100" value="{{ $v('percent', $c->kind === 'percent' ? $c->value : '') }}"></div>
    <div class="field"><label class="label" for="{{ $id }}-max">At most <span class="opt">(rupees, optional)</span></label><input class="input" id="{{ $id }}-max" name="max" inputmode="decimal" value="{{ $v('max', Rupees::forInput($c->max_minor)) }}"></div></div>
<div class="field" data-for="amount"><label class="label" for="{{ $id }}-amount">Amount in rupees</label><input class="input" id="{{ $id }}-amount" name="amount" inputmode="decimal" value="{{ $v('amount', $c->kind === 'amount' ? Rupees::forInput($c->value) : '') }}"></div>
<div class="field"><label class="label" for="{{ $id }}-min">For orders from <span class="opt">(rupees, optional)</span></label><input class="input" id="{{ $id }}-min" name="min_order" inputmode="decimal" value="{{ $v('min_order', $c->min_order_minor ? Rupees::forInput($c->min_order_minor) : '') }}"></div>
<div class="field-row"><div class="field"><label class="label" for="{{ $id }}-from">First day <span class="opt">(optional)</span></label><input class="input" type="date" id="{{ $id }}-from" name="starts_on" value="{{ $v('starts_on', $c->starts_on ? substr((string) $c->starts_on, 0, 10) : '') }}"></div>
    <div class="field"><label class="label" for="{{ $id }}-to">Last day <span class="opt">(optional)</span></label><input class="input" type="date" id="{{ $id }}-to" name="ends_on" value="{{ $v('ends_on', $c->ends_on ? substr((string) $c->ends_on, 0, 10) : '') }}"></div></div>
<div class="field"><label class="label" for="{{ $id }}-uses">How many orders can use it <span class="opt">(optional)</span></label><input class="input" type="number" min="1" id="{{ $id }}-uses" name="max_uses" value="{{ $v('max_uses', $c->max_uses) }}"></div>
<label class="check"><input type="hidden" name="once_each" value="0"><input type="checkbox" name="once_each" value="1" @checked($v('once_each', $c->once_each))> <span>Only once for each customer</span></label>
