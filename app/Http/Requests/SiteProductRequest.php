<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SiteProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $site = Tenant::query()->find($this->route('tenantId'));
        return $site !== null && $site->site_type === 'ecommerce'
            && $this->user()?->can('manage', $site) === true;
    }

    /**
     * Accept a price typed the way people write it ("1,450", "₹1,450.50", "1,00,000"): drop the
     * rupee sign and thousands commas that sit between digits. The string still goes through the
     * strict regex below and the controller's integer-paise conversion; nothing becomes a float.
     */
    protected function prepareForValidation(): void
    {
        $price = $this->input('price');
        if (! is_string($price)) {
            return;
        }
        $clean = trim($price);
        $clean = trim((string) preg_replace('/\A(?:₹|rs\.?|inr)\s*/iu', '', $clean));
        // Indian (1,00,000) or international (100,000) grouping only, so "1,45" is not read as 145.
        if (preg_match('/\A[0-9]{1,3}(?:(?:,[0-9]{2})*|(?:,[0-9]{3})*),[0-9]{3}(?:\.[0-9]+)?\z/', $clean) === 1) {
            $clean = str_replace(',', '', $clean);
        }
        $this->merge(['price' => $clean]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:4000'],
            'price' => ['required', 'regex:/\A(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,2})?\z/'],
            'stock_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Give the product a name.',
            'name.max' => 'Keep the name to 160 characters.',
            'description.required' => 'Write a short description.',
            'description.max' => 'Keep the description to 4,000 characters.',
            'price.required' => 'Enter a price in rupees.',
            'price.regex' => 'Enter the price in rupees, like 1450 or 1,450.50, with at most 2 decimal places.',
            'stock_quantity.required' => 'Enter how many are in stock. Use 0 if none are ready.',
            'stock_quantity.integer' => 'Enter stock as a whole number.',
            'stock_quantity.min' => 'Stock can\'t be below 0.',
            'stock_quantity.max' => 'Stock can be at most 1,000,000.',
            'status.required' => 'Choose Draft or Published.',
            'status.in' => 'Choose Draft or Published.',
            'image.image' => 'Choose a JPG, PNG or WebP picture.',
            'image.mimes' => 'Choose a JPG, PNG or WebP picture.',
            'image.max' => 'Choose a picture that is 5 MB or smaller.',
            'image.uploaded' => 'The picture did not upload. Try again with a file of 5 MB or less.',
        ];
    }

    public function attributes(): array
    {
        return ['stock_quantity' => 'stock', 'image' => 'picture'];
    }
}
