@extends('layouts.booking')
@section('title', $page->title)
@section('content')
<div class="bk-card">
    @if (($fromSite ?? null) && ! $embed)<a class="bk-back" href="{{ $fromSite['url'] }}"><x-icon name="arrow-left" />Back to {{ $fromSite['name'] }}</a>@endif
    @unless ($embed)
    <header class="bk-intro">
        <h1>{{ $page->title }}</h1>
        @if ($page->description)<p class="bk-desc">{{ $page->description }}</p>@endif
    </header>
    @endunless
    @if ($types->isEmpty())
        <p class="bk-empty">Nothing can be booked here right now. Please check back later.</p>
    @else
        <ul class="bk-types">
        @foreach ($types as $t)
            <li><a class="bk-type" href="{{ route('book.event', array_filter(['page' => $page->slug, 'type' => $t->slug, 'embed' => $embed ? 1 : null, 'site' => $site])) }}">
                <span class="bk-type__title">{{ $t->title }}</span>
                <span class="bk-type__meta">{{ implode(' / ', $t->durations) }} min · {{ \App\Models\Calendar\EventType::LOCATIONS[$t->location] }}@if($t->isGroup()) · group session @endif @if($t->isPaid()) · {{ $t->priceLabel() }} @endif</span>
                @if ($t->description)<span class="bk-type__desc">{{ \Illuminate\Support\Str::limit($t->description, 160) }}</span>@endif
                <x-icon name="arrow-right" />
            </a></li>
        @endforeach
        </ul>
    @endif
</div>
@endsection
