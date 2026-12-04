<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use App\Shipping\IndianStates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A saved address (design/notes/ACCOUNT.md §2). */
class SaveAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'postal_code' => is_string($this->input('postal_code')) ? preg_replace('/\s+/', '', $this->input('postal_code')) : $this->input('postal_code'),
            'state' => IndianStates::canonical(is_string($this->input('state')) ? $this->input('state') : null) ?? $this->input('state'),
        ]);
    }

    public function rules(): array
    {
        return [
            'label' => ['required', Rule::in(['home', 'work', 'other'])],
            'label_other' => ['nullable', 'required_if:label,other', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+() \-]{7,20}$/'],
            'line_1' => ['required', 'string', 'max:255'],
            'line_2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', Rule::in(IndianStates::LIST)],
            'postal_code' => ['required', 'regex:/^\d{6}$/'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'label.*' => 'Choose Home, Work or Other.',
            'label_other.required_if' => 'Give this address a name, like "Mom\'s place".',
            'label_other.max' => 'Keep the name to 40 characters.',
            'name.required' => 'Enter the name of the person receiving the parcel.',
            'phone.required' => 'Enter a phone number for the courier.',
            'phone.regex' => 'Enter a phone number, like +91 98201 44617.',
            'line_1.required' => 'Enter the house or flat number, building and street.',
            'city.required' => 'Enter the city.',
            'state.*' => 'Choose a state from the list.',
            'postal_code.*' => 'Enter a 6-digit PIN code.',
        ];
    }

    /** @return array{label: string, name: string, phone: string, line_1: string, line_2: ?string, city: string, state: string, postal_code: string, is_default: bool} */
    public function address(): array
    {
        $d = $this->validated();

        return [
            'label' => $d['label'] === 'other' ? trim((string) $d['label_other']) : $d['label'],
            'name' => trim($d['name']),
            'phone' => trim($d['phone']),
            'line_1' => trim($d['line_1']),
            'line_2' => isset($d['line_2']) && trim($d['line_2']) !== '' ? trim($d['line_2']) : null,
            'city' => trim($d['city']),
            'state' => $d['state'],
            'postal_code' => $d['postal_code'],
            'is_default' => $this->boolean('is_default'),
        ];
    }
}
