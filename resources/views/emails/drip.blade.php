@foreach (preg_split('/\R\s*\R/', trim($text)) as $part)
<p>{!! nl2br(e($part)) !!}</p>
@endforeach
@if ($link)
<p><a href="{{ $link }}"><strong>{{ $button }}</strong></a></p>
@endif
<p>{{ config('platform.name') }}<br><small>You get this email because you have an account with us.</small></p>
