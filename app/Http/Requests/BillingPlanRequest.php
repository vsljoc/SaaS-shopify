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
}
