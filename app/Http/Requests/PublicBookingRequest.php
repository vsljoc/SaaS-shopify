<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\Calendar\Clock;
use Illuminate\Foundation\Http\FormRequest;

class PublicBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'start' => ['required', 'date_format:Y-m-d\TH:i:s\Z'],
            'duration' => ['required', 'integer', 'min:5', 'max:720'],
            'tz' => ['required', 'string', 'max:64', fn ($attr, $value, $fail) => Clock::isValidZone((string) $value) || $fail('Choose a valid time zone.')],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+()\-\s]{6,32}$/'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'request_id' => ['required', 'uuid'],
            // Left empty by people; bots that fill every field are turned away.
            'website' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'website.prohibited' => 'Your request could not be sent. Please try again.',
            'phone.regex' => 'Enter a phone number using digits, spaces and + ( ) -.',
        ];
    }
}
