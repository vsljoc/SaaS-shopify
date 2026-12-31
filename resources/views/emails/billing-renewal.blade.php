<p>Hello,</p>
@if ($kind === 'reminder')
<p>The <strong>{{ $plan }}</strong> plan for {{ $workspace }} renews on {{ $date }} for <strong>{{ $amount }}</strong> from your wallet. Your wallet does not have that much above the security hold yet.</p>
<p>Add money before then to keep your plan without a break.</p>
@elseif ($kind === 'failed')
<p>We tried to renew the <strong>{{ $plan }}</strong> plan for {{ $workspace }} ({{ $amount }}), but your wallet does not have enough above the security hold.</p>
<p>We will try again every hour until {{ $date }}. After that the plan ends and its features stop.</p>
@elseif ($kind === 'stopped')
<p>The <strong>{{ $plan }}</strong> plan for {{ $workspace }} will not renew automatically, because the plan is no longer offered or the workspace has a new owner. It ends on {{ $date }}. Choose a plan to continue.</p>
@else
<p>The <strong>{{ $plan }}</strong> plan for {{ $workspace }} renewed until {{ $date }}. We took <strong>{{ $amount }}</strong> from your wallet.</p>
@endif
@if ($link)
<p><a href="{{ $link }}"><strong>Open billing</strong></a></p>
@endif
