@extends('layouts.admin', ['nav' => 'ai-usage'])
@section('title', 'AI credits & usage')
@section('content')
@php($credit = fn ($value) => \App\Services\Ai\AiCredits::display((int) $value))
<div class="page-head"><div><h1>AI credits &amp; usage</h1><p>What {{ $workspace->name }} has left, and what used it.</p></div><a class="btn" href="#buy">Buy AI credits</a></div>
@if($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif
<section class="sheet ai-settings">
    <form method="GET" class="ai-form-grid"><label>Workspace<select class="input" name="workspace">@foreach($workspaces as $w)<option value="{{ $w->id }}" @selected($w->id === $workspace->id)>{{ $w->name }}</option>@endforeach</select></label><button class="btn btn--secondary">Switch workspace</button></form>
    <div class="ai-stats"><div><span>Available credits</span><strong>{{ $credit($account->balance - $account->reserved) }}</strong></div><div><span>Reserved for requests</span><strong>{{ $credit($account->reserved) }}</strong></div><div><span>Total balance</span><strong>{{ $credit($account->balance) }}</strong></div></div>
    <p class="hint">Credits are shared by this workspace. {{ $manager ? 'You can see all workspace usage.' : 'You can see your own requests.' }} Times below use {{ config('app.timezone') }}. Credits are not a fixed number of messages.</p>
    <details><summary>Included, purchased and granted credits</summary><ul>@forelse($grants as $grant)<li>{{ ucfirst($grant->kind) }}: {{ $credit($grant->remaining) }} credits ({{ $credit($grant->reserved) }} reserved) · {{ $grant->expires_at ? 'Expires '.$grant->expires_at : 'No expiry' }}</li>@empty<li>No remaining grants or purchases.</li>@endforelse</ul></details>
</section>
@php($owns = (int) $workspace->owner_id === (int) auth()->id())
@php($rupees = intdiv($spendable, 100))
<section class="sheet" id="buy" data-job="Buy AI credits" data-job-note="For {{ $workspace->name }}, paid from your wallet" data-then="The amount leaves your wallet now|The credits are there straight away and do not run out" data-final @if ($errors->has('purchase')) data-job-open @endif>
    <h2 data-job-hide>Buy AI credits</h2>
    @if ($owns && ($purchase['enabled'] ?? false))
    @if ($rupees < 1)<x-needs :items="[['ok' => false, 'text' => 'Your wallet has nothing to spend above the security hold.', 'fix' => ['Add money', route('wallet.index').'#add-money']]]" />@endif
    <form method="POST" action="{{ route('ai.purchase') }}">@csrf
        <input type="hidden" name="workspace" value="{{ $workspace->id }}"><input type="hidden" name="reference" value="{{ \Illuminate\Support\Str::uuid() }}"><input type="hidden" name="expected_rate" value="{{ $purchase['credits_per_rupee'] }}">
        <div data-step="Amount">
        <div class="field"><label class="label" for="buy-rupees">How much?</label><div class="input-affix"><span class="affix">₹</span><input class="input" id="buy-rupees" type="number" inputmode="numeric" name="rupees" min="1" max="{{ max(1, min(100000, $rupees)) }}" value="{{ max(1, min(100, $rupees)) }}" required data-miss="How much would you like to spend?" data-high="{{ $rupees > 100000 ? '₹1,00,000 at most at once' : 'Your wallet has ₹'.number_format($rupees).' to spend' }}"></div>
            <p class="hint">₹1 buys {{ number_format($purchase['credits_per_rupee']) }} credits. Your wallet has ₹{{ number_format($rupees) }} to spend.</p></div>
        <label class="check"><input type="checkbox" name="confirm" value="1" required data-hush data-miss="Tick this to buy"> <span>I know that credits can't be turned back into money.</span></label>
        </div>
        <div class="form-actions"><button class="btn">Buy credits</button></div>
    </form>
    @else
    <x-needs :items="[['ok' => false, 'text' => $owns ? 'Buying credits is not switched on. The platform administrator can give you credits.' : 'Only the owner of this workspace can buy credits.']]" />
    @endif
</section>
<section class="sheet ai-settings"><h2>Request history</h2>
<p><a href="{{ route('ai.usage', array_merge(request()->only(['workspace','status','from','to']), ['workspace' => $workspace->id, 'export' => 1])) }}">Export filtered CSV (up to 5,000 requests)</a></p>
<form method="GET" class="ai-form-grid"><input type="hidden" name="workspace" value="{{ $workspace->id }}"><label>From<input class="input" type="date" name="from" value="{{ request('from') }}"></label><label>To<input class="input" type="date" name="to" value="{{ request('to') }}"></label><label>Status<select class="input" name="status"><option value="">All</option>@foreach(['completed','failed','running','reserved'] as $status)<option @selected(request('status') === $status)>{{ $status }}</option>@endforeach</select></label><button class="btn btn--secondary">Filter</button></form>
<div class="ai-table-wrap"><table class="ai-table"><thead><tr><th>When / who</th><th>Action / site / assistant</th><th>Model / status</th><th>Tokens in / cached / out</th><th>Credits</th><th>Details</th></tr></thead><tbody>
@forelse($requests as $item)<tr><td>{{ $item->created_at }}<br>{{ $item->action === 'chat.visitor' ? 'Website visitor' : $item->actor_name }}</td><td>{{ $item->action }}<br><small>{{ $item->deployment_id ?? $item->site_id ?? $item->assistant_id }}</small></td><td>{{ $item->model ?? '—' }}<br>{{ $item->status }}</td><td>{{ $item->input_tokens }} / {{ $item->cached_tokens }} / {{ $item->output_tokens }}</td><td>{{ $credit($item->charged) }} charged<br><small>{{ $credit($item->reserved) }} initially reserved</small></td><td><details><summary>Price &amp; reference</summary><code>{{ $item->id }}</code>@php($rates = json_decode($item->rates ?? '{}', true))@if(isset($rates['input_rate']))<p>Credits / million tokens: input {{ $credit($rates['input_rate']) }}, cached {{ $credit($rates['cached_rate']) }}, output {{ $credit($rates['output_rate']) }}. {{ $rates['scope'] }} price version {{ $rates['version'] }}.</p>@endif</details></td></tr>
@empty<tr><td colspan="6">No AI requests yet.</td></tr>@endforelse
</tbody></table></div>{{ $requests->links() }}</section>
@if($manager)<section class="sheet ai-settings"><h2>Balance history</h2><div class="ai-table-wrap"><table class="ai-table"><thead><tr><th>When</th><th>Type / reason</th><th>Change</th><th>Balance after</th></tr></thead><tbody>@forelse($ledger as $entry)<tr><td>{{ $entry->created_at }}</td><td>{{ $entry->kind }}<br>{{ $entry->reason }}</td><td>{{ $entry->delta < 0 ? '−' : '+' }}{{ $credit(abs($entry->delta)) }}</td><td>{{ $credit($entry->balance_after) }}</td></tr>@empty<tr><td colspan="4">No balance changes yet.</td></tr>@endforelse</tbody></table></div>{{ $ledger->links() }}</section>@endif
@endsection
