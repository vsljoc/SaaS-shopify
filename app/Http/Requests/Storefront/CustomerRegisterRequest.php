<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use Illuminate\Foundation\Http\FormRequest;

class CustomerRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
            // Same check as 'confirmed', keyed to the confirmation field so the error sits beside it.
            'password_confirmation' => ['required', 'string', 'same:password'],
            'phone' => ['nullable', 'string', 'max:20'],
            'redirect' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'full name'];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Enter your full name.',
            'email.required' => 'Enter your email address.',
            'email.email' => 'Enter an email address like name@example.com.',
            'password.required' => 'Choose a password.',
            'password.min' => 'Use at least 8 characters.',
            'password_confirmation.required' => 'Type the password again.',
            'password_confirmation.same' => "The passwords don't match. Type the same password twice.",
            '*.max' => 'The :attribute must be :max characters or fewer.',
        ];
    }
}
