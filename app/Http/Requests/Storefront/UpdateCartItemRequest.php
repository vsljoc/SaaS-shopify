<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class UpdateCartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['quantity' => ['required', 'integer', 'min:0', 'max:99']];
    }

    public function messages(): array
    {
        return [
            'quantity.required' => 'Enter a quantity.',
            'quantity.integer' => 'Enter a whole number.',
            'quantity.min' => 'Enter a quantity.',
            'quantity.max' => 'Choose 99 or fewer.',
        ];
    }

    /** Errors are keyed to the line (items.{id}) so the cart shows them beside it. */
    protected function failedValidation(Validator $validator): void
    {
        throw ValidationException::withMessages([
            'items.'.$this->route('itemId') => $validator->errors()->first('quantity'),
        ])->redirectTo(route('storefront.cart'));
    }
}
