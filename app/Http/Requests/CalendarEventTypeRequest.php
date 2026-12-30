<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Calendar\EventType;
use App\Services\Calendar\Questions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CalendarEventTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['slug' => $this->filled('slug') ? strtolower(trim((string) $this->input('slug'))) : null]);
    }

    public function rules(): array
    {
        return [
            'workspace' => ['nullable', 'uuid'],
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'slug' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/'],
            'description' => ['nullable', 'string', 'max:2000'],
            'kind' => ['required', Rule::in(array_keys(EventType::KINDS))],
            'durations' => ['required', 'string', 'max:40', 'regex:/^\s*\d{1,3}(\s*,\s*\d{1,3}){0,5}\s*$/'],
            'slot_interval' => ['nullable', 'integer', 'min:5', 'max:720'],
            'schedule_id' => ['nullable', 'integer'],
            'location' => ['required', Rule::in(array_keys(EventType::LOCATIONS))],
            'location_details' => [
                'nullable', 'string', 'max:500',
                Rule::requiredIf(fn () => in_array($this->input('location'), ['custom_url', 'in_person'], true)),
                Rule::when($this->input('location') === 'custom_url', ['url:https']),
            ],
            'min_notice_minutes' => ['required', 'integer', 'min:0', 'max:43200'],
            'max_advance_days' => ['required', 'integer', 'min:1', 'max:365'],
            'buffer_before' => ['required', 'integer', 'min:0', 'max:720'],
            'buffer_after' => ['required', 'integer', 'min:0', 'max:720'],
            'max_per_day' => ['nullable', 'integer', 'min:1', 'max:100'],
            'max_per_week' => ['nullable', 'integer', 'min:1', 'max:500'],
            'seats' => ['nullable', 'integer', 'min:2', 'max:1000', Rule::requiredIf(fn () => $this->input('kind') === EventType::KIND_GROUP)],
            'max_reschedules' => ['required', 'integer', 'min:0', 'max:20'],
            'reminders' => ['nullable', 'array'],
            'reminders.*' => ['integer', 'in:'.implode(',', array_keys(\App\Models\Calendar\EventType::REMINDER_CHOICES))],
            'follow_up' => ['nullable', 'boolean'],
            'requires_approval' => ['nullable', 'boolean'],
            'is_hidden' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'hosts' => ['required', 'array', 'min:1', 'max:50'],
            'hosts.*' => ['integer'],
            'weights' => ['nullable', 'array'],
            'weights.*' => ['nullable', 'integer', 'min:1', 'max:10'],
            'price' => ['nullable', 'string', 'max:12'],
            'currency' => ['nullable', Rule::in(array_keys(\App\Services\Calendar\Payments\Money::CURRENCIES))],
            'refund_on_cancel' => ['nullable', 'boolean'],
            'questions' => ['nullable', 'array', 'max:'.Questions::MAX],
            'questions.*.label' => ['nullable', 'string', 'max:120'],
            'questions.*.type' => ['nullable', Rule::in(array_keys(Questions::TYPES))],
            'questions.*.options' => ['nullable', 'string', 'max:1000'],
            'questions.*.required' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'location_details.required' => 'Add the meeting link or the address.',
            'location_details.url' => 'The meeting link must start with https://.',
            'slug.regex' => 'Use lower-case letters, numbers and dashes for the link name.',
            'durations.regex' => 'List lengths in minutes separated by commas, such as "30, 60".',
            'seats.required' => 'Set how many people can join each session.',
            'hosts.required' => 'Choose who hosts these meetings.',
        ];
    }
}
