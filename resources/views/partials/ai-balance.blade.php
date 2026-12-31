@auth
@tool('credits')
@php($aiWorkspace = $aiWorkspace ?? ($assistant->workspace_id ?? $shellSite->workspace_id ?? $site->workspace_id ?? $workspace->id ?? request('workspace')))
<a class="ai-balance" href="{{ route('ai.usage', array_filter(['workspace' => $aiWorkspace])) }}"
   data-ai-balance="{{ route('ai.balance', array_filter(['workspace' => $aiWorkspace])) }}" title="AI credits and usage history">
    <span>AI credits</span> <strong data-ai-available aria-live="polite">…</strong>
</a>
@endtool
@endauth
