{{--
    What has to be in order before a job can start, said before anything is typed. The job stays locked until it is.
    :items="[['ok' => bool, 'text' => 'What is missing, or what is there', 'fix' => ['Label', url]]]"
--}}
@props(['items' => []])
@php($open = count(array_filter($items, fn ($i) => ! $i['ok'])))
@if ($items !== [])
<div {{ $attributes->class(['needs', 'needs--ok' => $open === 0]) }} role="note">
    <b>{{ $open ? 'First fix '.$open.' '.\Illuminate\Support\Str::plural('thing', $open) : 'Everything it needs is there' }}</b>
    <ul role="list">
        @foreach ($items as $i)
            <li class="{{ $i['ok'] ? 'is-ok' : 'is-bad' }}"><x-icon :name="$i['ok'] ? 'check' : 'alert'" /><span>{{ $i['text'] }}</span>@if (! $i['ok'] && ($i['fix'] ?? null))<a class="btn btn--secondary btn--sm" href="{{ $i['fix'][1] }}">{{ $i['fix'][0] }}</a>@endif</li>
        @endforeach
    </ul>
</div>
@endif
