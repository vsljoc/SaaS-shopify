<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Billing\FeatureCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BillingPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-billing-catalog') ?? false;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:80', 'regex:/\A[a-z0-9][a-z0-9-]*\z/'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(['ecommerce', 'dynamic_website'])],
            'version' => ['required', 'integer', 'min:1'],
            'active' => ['sometimes', 'boolean'],
            'prices' => ['required', 'array'],
            'prices.INR.monthly' => ['required', 'integer', 'min:0'],
            'prices.INR.annual' => ['required', 'integer', 'min:0'],
            'prices.USD.monthly' => ['required', 'integer', 'min:0'],
            'prices.USD.annual' => ['required', 'integer', 'min:0'],
            'features' => ['required', 'array', 'size:'.count(FeatureCatalog::KEYS)],
            'features.*.key' => ['required', Rule::in(FeatureCatalog::KEYS), 'distinct'],
            'features.*.enabled' => ['required', 'boolean'],
            'features.*.limit' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        $price = static fn (string $currency, string $interval, string $unit): array => [
            "prices.$currency.$interval.required" => "Enter the $currency $interval price in $unit. Use 0 for free.",
            "prices.$currency.$interval.integer" => "Enter the $currency $interval price as a whole number of $unit.",
            "prices.$currency.$interval.min" => "Prices can't be negative. Use 0 for free.",
        ];

        return [
            'code.required' => 'Enter a code, for example store-starter.',
            'code.max' => 'Keep the code to 80 characters.',
            'code.regex' => 'Use lowercase letters, numbers and hyphens, for example store-starter.',
            'name.required' => 'Enter the name site owners will see.',
            'name.max' => 'Keep the name to 120 characters.',
            'category.required' => 'Choose online stores or business websites.',
            'category.in' => 'Choose online stores or business websites.',
            'version.required' => 'Enter a version number.',
            'version.integer' => 'Enter the version as a whole number.',
            'version.min' => 'Versions start at 1.',
            'prices.required' => 'Enter all four prices.',
            'features.required' => 'Every version carries all catalogue features. Reload the page and try again.',
            'features.size' => 'Every version carries all catalogue features. Reload the page and try again.',
            'features.*.key.in' => 'This feature is not in the catalogue. Reload the page and try again.',
            'features.*.key.distinct' => 'A feature appears twice. Reload the page and try again.',
            'features.*.limit.integer' => 'Enter a whole number, or leave it empty for unlimited.',
            'features.*.limit.min' => 'Limits can’t be negative. Leave it empty for unlimited.',
        ] + $price('INR', 'monthly', 'paise') + $price('INR', 'annual', 'paise')
          + $price('USD', 'monthly', 'cents') + $price('USD', 'annual', 'cents');
    }

    public function attributes(): array
    {
        $attributes = [];
        foreach (FeatureCatalog::KEYS as $index => $key) {
            $attributes["features.$index.limit"] = FeatureCatalog::label($key).' limit';
        }

        return $attributes;
    }

    public function after(): array
    {
        return [function ($validator): void {
            foreach ((array) $this->input('features', []) as $index => $feature) {
                if (($feature['key'] ?? '') === 'ai.monthly_credits' && ! empty($feature['enabled'])
                    && (! isset($feature['limit']) || $feature['limit'] === '' || (int) $feature['limit'] > 9999999)) {
                    $validator->errors()->add("features.$index.limit", 'Monthly AI credits require a finite allowance from 0 to 9,999,999.');
                }
            }
        }];
    }
}
