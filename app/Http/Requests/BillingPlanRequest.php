<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Billing\FeatureCatalog;
use App\Models\BillingPlan;
use App\Repositories\BillingPlanRepository;
use App\Support\Rupees;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new plan, or changes to one. The form asks for prices as people write them ("amounts", in rupees and dollars) and for
 * sizes like "2 GB"; "prices" in paise and cents and sizes in bytes are accepted as well. Code and kind of site are asked
 * only for a new plan: a plan keeps them.
 */
class BillingPlanRequest extends FormRequest
{
    private const CURRENCIES = ['INR' => 'rupee', 'USD' => 'dollar'];

    public function authorize(): bool
    {
        return $this->user()?->can('manage-billing-catalog') ?? false;
    }

    private function editing(): ?BillingPlan
    {
        $plan = $this->route('plan');

        return $plan instanceof BillingPlan ? $plan : null;
    }

    protected function prepareForValidation(): void
    {
        $features = $this->input('features');
        if (is_array($features)) {
            foreach ($features as $i => $feature) {
                if (is_array($feature) && FeatureCatalog::unit((string) ($feature['key'] ?? '')) === FeatureCatalog::UNIT_BYTES) {
                    $features[$i]['limit'] = FeatureCatalog::bytesFrom($feature['limit'] ?? null);
                }
            }
            $this->merge(['features' => $features]);
        }
        $amounts = $this->input('amounts');
        if (! is_array($amounts)) {
            return;
        }
        foreach (array_keys(self::CURRENCIES) as $currency) {
            foreach (['monthly', 'annual'] as $interval) {
                $typed = $amounts[$currency][$interval] ?? null;
                $amounts[$currency][$interval] = Rupees::normalize(is_string($typed) && $currency === 'USD' ? ltrim(trim($typed), '$ ') : $typed);
            }
        }
        $this->merge(['amounts' => $amounts]);
    }

    /** What the plan is saved with: the checked answers, with every price in paise or cents. */
    public function plan(): array
    {
        $data = $this->validated();
        foreach ($data['amounts'] ?? [] as $currency => $set) {
            foreach ($set as $interval => $amount) {
                $data['prices'][$currency][$interval] = Rupees::toMinor((string) $amount);
            }
        }
        unset($data['amounts']);

        return $data;
    }

    public function rules(): array
    {
        $typed = is_array($this->input('amounts'));
        $prices = [];
        foreach (array_keys(self::CURRENCIES) as $currency) {
            foreach (['monthly', 'annual'] as $interval) {
                $prices += $typed
                    ? ["amounts.$currency.$interval" => ['required', 'string', 'regex:'.Rupees::PATTERN]]
                    : ["prices.$currency.$interval" => ['required', 'integer', 'min:0']];
            }
        }
        $own = $this->editing() ? [] : [
            'code' => ['required', 'string', 'max:80', 'regex:/\A[a-z0-9][a-z0-9-]*\z/'],
            'category' => ['required', Rule::in(array_keys(\App\Services\Billing\WalletBilling::KINDS))],
            'version' => ['sometimes', 'integer', 'min:1'],
        ];

        return $prices + $own + [
            'name' => ['required', 'string', 'max:120'],
            'summary' => ['nullable', 'string', 'max:200'],
            'highlighted' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
            'prices' => $typed ? ['prohibited'] : ['required', 'array'],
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

        $amounts = [];
        foreach (self::CURRENCIES as $currency => $word) {
            foreach (['monthly' => 'month', 'annual' => 'year'] as $interval => $time) {
                $amounts["amounts.$currency.$interval.required"] = "Write the price for a $time in {$word}s, or 0 for free.";
                $amounts["amounts.$currency.$interval.regex"] = $currency === 'INR' ? 'Write an amount like 499 or 499.50.' : 'Write an amount like 9 or 9.50.';
            }
        }

        return $amounts + [
            'code.required' => 'Enter a code, for example store-starter.',
            'code.max' => 'Keep the code to 80 characters.',
            'code.regex' => 'Use lowercase letters, numbers and hyphens, for example store-starter.',
            'name.required' => 'Enter the name site owners will see.',
            'name.max' => 'Keep the name to 120 characters.',
            'summary.max' => 'Keep the line under the name to 200 characters.',
            'category.required' => 'Choose what the plan is for.',
            'category.in' => 'Choose what the plan is for.',
            'version.integer' => 'Enter the version as a whole number.',
            'version.min' => 'Versions start at 1.',
            'prices.required' => 'Enter all four prices.',
            'features.required' => 'Every plan carries all catalogue features. Reload the page and try again.',
            'features.size' => 'Every plan carries all catalogue features. Reload the page and try again.',
            'features.*.key.in' => 'This feature is not in the catalogue. Reload the page and try again.',
            'features.*.key.distinct' => 'A feature appears twice. Reload the page and try again.',
            'features.*.limit.integer' => 'Write a whole number, or a size like 2 GB for storage. Leave it empty for no limit.',
            'features.*.limit.min' => 'Limits can’t be negative. Leave it empty for no limit.',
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
            $code = $this->input('code');
            $category = $this->input('category');
            if (! $this->editing() && is_string($code) && isset(\App\Services\Billing\WalletBilling::KINDS[$category])) {
                $there = BillingPlan::query()->where(['code' => $code, 'category' => $category])->whereNull('deleted_at')->max('version');
                if ($there !== null) {
                    $validator->errors()->add('code', BillingPlanRepository::taken((int) $there, $code, $category));
                }
            }
            foreach ((array) $this->input('features', []) as $index => $feature) {
                if (($feature['key'] ?? '') === 'ai.monthly_credits' && ! empty($feature['enabled'])
                    && (! isset($feature['limit']) || $feature['limit'] === '' || (int) $feature['limit'] > 9999999)) {
                    $validator->errors()->add("features.$index.limit", 'Monthly AI credits require a finite allowance from 0 to 9,999,999.');
                }
            }
            if ($validator->errors()->isNotEmpty() || ! $this->boolean('active')) {
                return;
            }
            // Nothing that would lose money goes on sale. Switched off it can be saved and worked on.
            $on = collect($this->input('features'))->filter(fn ($f): bool => filter_var($f['enabled'] ?? false, FILTER_VALIDATE_BOOL))->mapWithKeys(fn ($f): array => [$f['key'] => isset($f['limit']) && $f['limit'] !== '' ? (int) $f['limit'] : null])->all();
            $typed = is_array($this->input('amounts'));
            $price = fn (string $interval): int => $typed ? Rupees::toMinor((string) $this->input("amounts.INR.$interval")) : (int) $this->input("prices.INR.$interval");
            if ($why = app(\App\Services\Billing\PlanCosts::class)->refusal($on, ['monthly' => $price('monthly'), 'annual' => $price('annual')])) {
                $validator->errors()->add('active', $why.' Or save it switched off.');
            }
        }];
    }
}
