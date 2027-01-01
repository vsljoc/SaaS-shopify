<x-mail::message>
# Reset your password

Hello {{ $name }},

Someone asked to reset the password of your {{ config('platform.name') }} account. If it was you, choose a new password with the button below. The link works for {{ $minutes }} minutes, once.

<x-mail::button :url="$url">
Choose a new password
</x-mail::button>

If you did not ask for this, ignore this email: your password stays as it is.

{{ config('platform.name') }}
</x-mail::message>
