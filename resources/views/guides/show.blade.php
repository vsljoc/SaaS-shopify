{{-- The steps of one feature. A step is done when the data shows it; the one to do next has the button. --}}
@extends('layouts.admin')
@section('title', $guide['label'].' · Setup guide')
@php($at = $guide['next']['title'] ?? null)
@section('content')
    <div class="page-head">
        <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('guides.index') }}">Setup guide</a><span aria-hidden="true">/</span><span aria-current="page">{{ $guide['label'] }}</span></nav>
        <div><h1>{{ $guide['title'] }}</h1><p>{{ $guide['finished'] ? 'Every step is done.' : $guide['done'].' of '.$guide['all'].' steps done'.($guide['works'] ? '. It works already; the rest makes it better.' : '.') }}</p></div>
        <div class="page-head__actions"><a class="btn btn--secondary" href="{{ $guide['url'] }}">Open {{ $guide['label'] }}</a></div>
    </div>
    <div class="guide">
        <ol class="guide__steps">
            @foreach ($guide['steps'] as $step)
                <li @class(['is-'.$step['state'], 'is-next' => $step['title'] === $at]) @if ($step['title'] === $at) aria-current="step" @endif>
                    <span class="guide__dot" aria-hidden="true">@if ($step['state'] === 'done')<x-icon name="check" />@else{{ $loop->iteration }}@endif</span>
                    <div><strong>{{ $step['title'] }}</strong><p>{{ $step['text'] }}</p></div>
                    @if ($step['state'] === 'done')<span class="badge badge--ok">Done</span>@elseif ($step['state'] === 'try')<span class="badge">Try it yourself</span>@endif
                    @if ($step['url'] && $step['state'] !== 'done')<a class="btn {{ $step['title'] === $at ? '' : 'btn--secondary' }} btn--sm" href="{{ $step['url'] }}">{{ $step['state'] === 'try' ? 'Open' : 'Do this' }}<span class="sr-only">: {{ $step['title'] }}</span></a>@endif
                </li>
            @endforeach
        </ol>
        <aside class="guide__ready" aria-labelledby="ready-h"><h2 id="ready-h">Have this ready</h2><ul role="list">@foreach ($guide['ready'] as $thing)<li><x-icon name="check" />{{ $thing }}</li>@endforeach</ul></aside>
    </div>
@endsection
