{{-- Every feature with how far its setup is (App\Services\SetupGuides). --}}
@extends('layouts.admin')
@section('title', 'Setup guide')
@php
    $done = count(array_filter($guides, fn (array $g): bool => $g['works']));
    uasort($guides, fn (array $a, array $b): int => [$a['works'], $a['done'] === 0] <=> [$b['works'], $b['done'] === 0]);
@endphp
@section('content')
    <div class="page-head"><div><h1>Setup guide</h1><p>{{ $guides === [] ? 'Guides appear here once you have a tool to set up.' : $done.' of '.count($guides).' features work'.($site ? ' for '.$site->store_name : '').'. Open one to see each step.' }}</p></div></div>
    @if ($guides !== [])
        <div class="table-wrap"><table class="table table--stack">
            <thead><tr><th scope="col">Feature</th><th scope="col">Steps</th><th scope="col">Next</th><th scope="col">State</th><th scope="col" class="r"><span class="sr-only">Open</span></th></tr></thead>
            <tbody>
                @foreach ($guides as $g)
                    <tr>
                        <td data-label="Feature"><span class="guide-name"><x-shell-icon :name="$g['icon']" /><span><strong>{{ $g['label'] }}</strong><small>{{ $g['title'] }}</small></span></span></td>
                        <td class="nowrap" data-label="Steps">{{ $g['done'] }} of {{ $g['all'] }}</td>
                        <td data-label="Next">{{ $g['next']['title'] ?? 'Nothing left' }}</td>
                        <td data-label="State"><span class="badge {{ $g['works'] ? 'badge--ok' : ($g['done'] ? 'badge--warn' : '') }}">{{ $g['finished'] ? 'Done' : ($g['works'] ? 'Works' : ($g['done'] ? 'Started' : 'Not started')) }}</span></td>
                        <td class="r"><a class="btn btn--secondary btn--sm" href="{{ route('guides.show', $g['key']) }}">{{ $g['works'] ? 'Open' : ($g['done'] ? 'Continue' : 'Start') }}<span class="sr-only">: {{ $g['label'] }}</span></a></td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
@endsection
