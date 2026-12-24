{{-- Booking page fields. Needs $page (new or saved), $types and a unique $prefix for ids. Old input only refills the form that was sent. --}}
@php($mine = $page->exists ? old('_page') === (string) $page->id : old('_page') === 'new')
@php($v = fn ($field, $default = null) => $mine ? old($field, $default) : ($page->exists ? $page->{$field} : $default))
@php($chosen = array_map('intval', $mine ? old('event_types', []) : ($page->exists ? $page->eventTypes->pluck('id')->all() : $types->where('is_active', true)->pluck('id')->all())))
<input type="hidden" name="_page" value="{{ $page->exists ? $page->id : 'new' }}">
<div class="field-row">
    <div class="field"><label class="label" for="{{ $prefix }}-title">Page title</label><input class="input" id="{{ $prefix }}-title" name="title" value="{{ $v('title') }}" required maxlength="120" placeholder="Book a time with us"></div>
    <div class="field"><label class="label" for="{{ $prefix }}-slug">Page address</label>
        <div class="input-affix"><span class="affix">{{ preg_replace('#^https?://#', '', url('/book')) }}/</span><input class="input" id="{{ $prefix }}-slug" name="slug" value="{{ $v('slug') }}" required minlength="3" maxlength="60" pattern="[a-z0-9](?:[a-z0-9-]*[a-z0-9])?" placeholder="your-name"></div></div>
</div>
<div class="field"><label class="label" for="{{ $prefix }}-desc">Introduction <span class="opt">(optional)</span></label><textarea class="textarea" id="{{ $prefix }}-desc" name="description" rows="2" maxlength="2000">{{ $v('description') }}</textarea></div>
<fieldset class="cal-fieldset">
    <legend class="label">Meeting types on this page</legend>
    @foreach ($types as $t)
        <label class="check"><input type="checkbox" name="event_types[]" value="{{ $t->id }}" @checked(in_array($t->id, $chosen, true))> <span>{{ $t->title }} <span class="hint">{{ $t->is_hidden ? '· private link only, not listed' : '' }}{{ $t->is_active ? '' : '· off' }}</span></span></label>
    @endforeach
</fieldset>
<label class="check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($v('is_active', true))> <span>Page is live</span></label>
