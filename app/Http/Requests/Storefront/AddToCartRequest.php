<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /cart/add: product_id, variant_id (required by CartService when the product has options;
 * empty means the Default variant of a product without options), quantity (1–99, default 1).
 */
class AddToCartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer'],
            'variant_id' => ['nullable', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
        ];
    }

    public function messages(): array
    {
        return [
            'product_id.required' => 'This piece is no longer available.',
            'product_id.integer' => 'This piece is no longer available.',
            'variant_id.integer' => 'That choice is not available for this piece.',
            'quantity.min' => 'Choose at least 1.',
            'quantity.max' => 'Choose 99 or fewer.',
            'quantity.integer' => 'Enter a whole number.',
        ];
    }

    public function variantId(): ?int
    {
        $value = $this->input('variant_id');

        return $value === null || $value === '' ? null : (int) $value;
    }
}
