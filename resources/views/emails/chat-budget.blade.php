<p>Hello,</p>
@if ($kind === 'out')
<p>Your website chatbot <strong>{{ $bot }}</strong> has used its AI budget for this month: {{ $used }} of {{ $limit }} credits.</p>
<p>Visitors can still write. New questions now go straight to your team in the chat inbox, so please keep an eye on it. The AI answers again next month, or as soon as you raise the monthly cap.</p>
@else
<p>Your website chatbot <strong>{{ $bot }}</strong> has used {{ $used }} of its {{ $limit }} AI credits for this month (80%).</p>
<p>When the budget runs out, new questions go to your team instead of the AI. You can raise the monthly cap in the chatbot's settings.</p>
@endif
<p><a href="{{ $link }}"><strong>Open chatbot settings</strong></a></p>
