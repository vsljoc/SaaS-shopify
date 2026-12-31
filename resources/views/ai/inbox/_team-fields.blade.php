{{-- A team's name, who is in it and whether visitors see it. Needs $team (null for a new one), $teams and $members. --}}
@php($key = $team?->id ?? 'new')
@php($mine = (string) old('team_id', 'new') === (string) $key && $errors->any())
<div class="field"><label class="label" for="team-name-{{ $key }}">Name</label>
<input class="input" id="team-name-{{ $key }}" name="name" maxlength="60" required data-miss="Give the team a name" data-taken="{{ $teams->where('id', '!=', $team?->id)->pluck('name')->values()->toJson() }}" value="{{ $mine ? old('name') : $team?->name }}" placeholder="Sales"></div>
<fieldset class="inbox-team-members"><legend>People</legend>
@foreach ($members as $m)
    <label><input type="checkbox" name="members[]" value="{{ $m->id }}" @checked(in_array((int) $m->id, $mine ? array_map('intval', (array) old('members', [])) : ($team?->member_ids ?? []), true))> {{ $m->name }}</label>
@endforeach
</fieldset>
<p class="hint">Without people, chats for this team go to everyone.</p>
<p><input type="hidden" name="public" value="0"><label><input type="checkbox" name="public" value="1" data-say="Visitors can choose it" @checked($mine ? old('public') : ($team?->public ?? true))> Visitors can choose this team when they ask for a person</label></p>
