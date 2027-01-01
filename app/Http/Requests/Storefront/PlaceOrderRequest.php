<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth('storefront')->check();
    }

    /** A guest is sent to the store sign-in, then back to checkout. */
    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(redirect()->route('storefront.login', [
            'redirect' => route('storefront.checkout', [], false),
        ]));
    }

    public function rules(): array
    {
        return [
            'shipping_name' => ['required', 'string', 'max:255'],
            'shipping_phone' => ['required', 'string', 'max:20'],
            // Two lines at most 255 characters each (customer_addresses.line_1 and line_2).
            'shipping_address' => ['required', 'string', 'max:511'],
            'saved_address' => ['nullable', 'string', 'max:20'],
            'shipping_city' => ['required', 'string', 'max:100'],
            'shipping_state' => ['required', 'string', 'max:100'],
            'shipping_postal_code' => ['required', 'string', 'max:20'],
            'payment_method' => ['required', \Illuminate\Validation\Rule::in(['cod', ...\App\Models\Tenant\Order::ONLINE_METHODS, ...(app()->environment(['local', 'testing']) ? ['mock_gateway'] : [])])],
            'save_address' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'coupon' => ['nullable', 'string', 'max:40'],
        ];
    }

    public function attributes(): array
    {
        return [
            'shipping_name' => 'full name',
            'shipping_phone' => 'phone',
            'shipping_address' => 'address',
            'shipping_city' => 'city',
            'shipping_state' => 'state',
            'shipping_postal_code' => 'PIN code',
            'payment_method' => 'payment method',
            'notes' => 'order notes',
            'coupon' => 'code',
        ];
    }

    public function messages(): array
    {
        return [
            'shipping_name.required' => 'Enter the name for the delivery.',
            'shipping_phone.required' => 'Enter a phone number.',
            'shipping_address.required' => 'Enter the delivery address.',
            'shipping_city.required' => 'Enter a city.',
            'shipping_state.required' => 'Enter a state.',
            'shipping_postal_code.required' => 'Enter a PIN code.',
            'payment_method.required' => 'Choose how to pay.',
            'payment_method.in' => 'Choose how to pay.',
            '*.max' => 'The :attribute must be :max characters or fewer.',
        ];
    }
}
