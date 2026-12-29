@php($key = $team?->id ?? 'new')
<label for="team-name-{{ $key }}">Name</label>
<input class="input" id="team-name-{{ $key }}" name="name" maxlength="60" required value="{{ $team?->name }}" placeholder="Sales">
<p><input type="hidden" name="public" value="0"><label><input type="checkbox" name="public" value="1" @checked($team?->public ?? true)> Visitors can choose this team when they ask for a person</label></p>
<fieldset class="inbox-team-members"><legend>People</legend>
@foreach ($members as $m)
    <label><input type="checkbox" name="members[]" value="{{ $m->id }}" @checked(in_array((int) $m->id, $team?->member_ids ?? [], true))> {{ $m->name }}</label>
@endforeach
</fieldset>
