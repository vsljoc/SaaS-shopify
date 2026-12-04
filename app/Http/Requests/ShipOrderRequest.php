<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Shipping\Couriers;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Mark as shipped: courier, tracking number and tracking address. */
class ShipOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'courier' => ['required', Rule::in(array_keys(Couriers::LIST))],
            'courier_other' => ['nullable', 'required_if:courier,other', 'string', 'max:60'],
            'tracking_number' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9 \-\/]+$/'],
            'tracking_url' => ['nullable', 'string', 'max:500', 'url:https'],
        ];
    }

    public function messages(): array
    {
        return [
            'courier.*' => 'Choose the courier.',
            'courier_other.required_if' => 'Enter the courier\'s name.',
            'courier_other.max' => 'Keep the courier\'s name to 60 characters.',
            'tracking_number.regex' => 'Use letters, numbers, spaces and hyphens only.',
            'tracking_number.max' => 'Keep the tracking number to 60 characters.',
            'tracking_url.*' => 'Enter the tracking page address, starting with https://.',
        ];
    }
}
