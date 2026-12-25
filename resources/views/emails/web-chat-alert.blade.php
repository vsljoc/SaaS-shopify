<p>Hello,</p>
@if ($kind === 'person')
<p>{{ $who }} is chatting on {{ $deployment }} and would like a person to reply.</p>
@else
<p>{{ $who }} wrote again on {{ $deployment }}.</p>
@endif
@if ($preview !== '')
<blockquote style="margin:12px 0;padding:8px 12px;border-left:3px solid #075b50;white-space:pre-wrap">{{ $preview }}</blockquote>
@endif
<p><a href="{{ $link }}"><strong>Open the chat</strong></a></p>
<p style="color:#52616b;font-size:13px">The first person who replies gets the chat, and the AI stops answering it.</p>
