{{-- Markdown email. Every visitor value goes through $md() (Markdown signs escaped) and {{ }} (HTML escaped). --}}
<x-mail::message>
# {{ $kind === 'signup' ? 'Someone signed up' : ($kind === 'enquiry' ? 'A new enquiry' : ($kind === 'form' ? 'New answers to your form' : 'A new message')) }}

Someone used {{ $formTitle !== '' ? '“'.$md($formTitle).'”' : 'a form' }} on {{ $md($siteName) }}.

<x-mail::table>
| | |
|:--|:--|
@if ($name !== '')| Name | {{ $md($name) }} |
@endif
@if ($email !== '')| Email | {{ $md($email) }} |
@endif
@if ($phone !== '')| Phone | {{ $md($phone) }} |
@endif
@foreach ($fields as $label => $value)| {{ $md((string) $label) }} | {!! str_replace("\n", '<br>', e($md((string) $value))) !!} |
@endforeach
</x-mail::table>

@if ($message !== '')
<x-mail::panel>
{!! nl2br(e($md($message)), false) !!}
</x-mail::panel>
@endif

@if ($hasPhoto)
They attached a photo{{ $photoPath ? '; it is attached to this email.' : ($inboxUrl ? ': open the message in your inbox to see and download it.' : '. It is saved with the message.') }}

@endif
@if ($email !== '')
Reply to this email to answer {{ $name !== '' ? $md($name) : 'them' }}.
@endif

@if ($inboxUrl)
<x-mail::button :url="$inboxUrl">
Open in your inbox
</x-mail::button>
@endif
</x-mail::message>
