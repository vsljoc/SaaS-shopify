{{-- The log of an order's parcels, newest first. Needs $log; $several when the order had more than one parcel. --}}
@php($several = $log->pluck('parcel_id')->unique()->count() > 1)
<ol class="timeline">
@foreach ($log as $line)
<li @class(['is-done' => $line->level === 'ok', 'is-failed' => $line->level === 'bad', 'is-now' => $loop->first && ! in_array($line->level, ['ok', 'bad'], true)])>
<div><strong>{{ $line->title }}</strong>
@if ($line->detail)<div>{{ $line->detail }}</div>@endif
<span>{{ $line->at->local()->format('j M Y, H:i') }}{{ $line->place ? ', '.$line->place : '' }}</span>
<small class="by">{{ $line->who ? 'By '.$line->who : ['courier' => 'Seen by the courier', 'money' => 'Wallet', 'asked' => 'By the system'][$line->kind] ?? 'By the system' }}{{ $several && $line->parcel ? ', parcel '.($line->parcel->awb ?: $line->parcel->reference) : '' }}</small></div>
</li>
@endforeach
</ol>
