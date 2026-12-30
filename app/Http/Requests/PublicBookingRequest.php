<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Calendar\EventType;
use App\Services\Calendar\Clock;
use App\Services\Calendar\Questions;
use Illuminate\Foundation\Http\FormRequest;

class PublicBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private EventType|false|null $type = false;

    /** The meeting type in the address; the controller answers 404 when there is none. */
    private function type(): ?EventType
    {
        return $this->type === false ? $this->type = EventType::query()->where(['slug' => (string) $this->route('type'), 'is_active' => true])
            ->whereIn('workspace_id', \App\Models\Calendar\BookingPage::query()->where('slug', (string) $this->route('page'))->select('workspace_id'))->first() : $this->type;
    }

    public function attributes(): array
    {
        return Questions::names($this->type());
    }

    public function rules(): array
    {
        return Questions::rules($this->type()) + [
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
            'answers.*.required' => 'Please answer :attribute.',
            'answers.*.in' => 'Choose one of the answers for :attribute.',
            'website.prohibited' => 'Your request could not be sent. Please try again.',
            'phone.regex' => 'Enter a phone number using digits, spaces and + ( ) -.',
        ];
    }
}
