<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Account settings: change password. Errors go to their own bag so they show on the password
 * panel only, not on the profile form above it.
 */
class UpdatePasswordRequest extends FormRequest
{
    protected $errorBag = 'password';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            // A check before saving never says whether the current password is right: that could be used to guess it.
            'current_password' => ['required', ...($this->isPrecognitive() ? [] : ['current_password'])],
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->letters()->numbers()->symbols()],
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.required' => 'Enter your current password.',
            'current_password.current_password' => 'That is not your current password.',
            'password.required' => 'Enter a new password.',
            'password.confirmed' => 'The two new passwords do not match.',
            'password.min' => 'Use at least 8 characters.',
            // Failures raised inside the Password rule use these rule names.
            'password.mixed' => 'Use both upper and lower case letters.',
            'password.letters' => 'Include at least one letter.',
            'password.numbers' => 'Add at least one number.',
            'password.symbols' => 'Add at least one symbol, such as ! or #.',
        ];
    }
}
