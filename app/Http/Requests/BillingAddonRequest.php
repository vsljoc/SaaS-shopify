<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Billing\FeatureCatalog;
use App\Models\BillingAddon;
use App\Services\Billing\WalletBilling;
use App\Support\Rupees;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A new add-on, or changes to one. Prices are written in rupees, sizes like "10 GB". */
class BillingAddonRequest extends FormRequest
{
    /** In the form: an add-on that gives no feature is a service done by hand. */
    public const SERVICE = 'service';

    public function authorize(): bool
    {
        return $this->user()?->can('manage-billing-catalog') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $gives = (string) $this->input('gives');
        $set = ['amount' => FeatureCatalog::unit($gives) === FeatureCatalog::UNIT_BYTES ? FeatureCatalog::bytesFrom($this->input('amount')) : $this->input('amount')];
        foreach (['monthly', 'annual', 'once'] as $price) {
            $set[$price] = Rupees::normalize($this->input($price));
        }
        $this->merge($set);
    }

    public function rules(): array
    {
        $gives = (string) $this->input('gives');
        $once = $gives === self::SERVICE && $this->input('pay') === 'once';
        $money = ['string', 'regex:'.Rupees::PATTERN, 'not_regex:/\A0(?:\.0{1,2})?\z/'];

        return [
            'name' => ['required', 'string', 'max:120', Rule::unique(BillingAddon::class, 'name')->ignore($this->route('addon'))],
            'summary' => ['nullable', 'string', 'max:200'],
            'gives' => ['required', Rule::in([...FeatureCatalog::addable(), self::SERVICE])],
            'amount' => FeatureCatalog::unit($gives) !== null ? ['required', 'integer', 'min:1', 'max:1000000000000000'] : ['nullable'],
            'pay' => $gives === self::SERVICE ? ['required', Rule::in(['period', 'once'])] : ['nullable'],
            'monthly' => $once ? ['nullable'] : ['required', ...$money],
            'annual' => $once ? ['nullable'] : ['required', ...$money],
            'once' => $once ? ['required', ...$money] : ['nullable'],
            'most' => ['required', 'integer', 'min:1', 'max:1000'],
            'category' => ['nullable', Rule::in(WalletBilling::CATEGORIES)],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function ($validator): void {
            if ($validator->errors()->isEmpty() && $this->boolean('active') && ($why = app(\App\Services\Billing\PlanCosts::class)->addon($this->addon()))) {
                $validator->errors()->add('active', $why.' Or save it switched off.');
            }
        }];
    }

    public function messages(): array
    {
        $messages = [
            'name.required' => 'Write the name buyers will see.', 'name.unique' => 'You have an add-on with this name already. Buyers could not tell them apart.',
            'gives.required' => 'Choose what buyers get.', 'gives.in' => 'Choose what buyers get.',
            'amount.required' => 'Write how much one of it adds.', 'amount.integer' => 'Write a whole number, or a size like 10 GB for storage.', 'amount.min' => 'It has to add something.',
            'pay.required' => 'Choose how it is paid.',
            'most.required' => 'Write how many one site can have at most.', 'most.min' => 'At least 1.', 'most.max' => '1,000 at most.',
        ];
        foreach (['monthly' => 'for a month', 'annual' => 'for a year', 'once' => 'for it'] as $field => $time) {
            $messages[$field.'.required'] = "Write the price $time in rupees.";
            $messages[$field.'.regex'] = 'Write an amount like 99 or 99.50.';
            $messages[$field.'.not_regex'] = 'An add-on needs a price. What is free belongs in the plan.';
        }

        return $messages;
    }

    /** What the add-on is saved with. @return array<string, mixed> */
    public function addon(): array
    {
        $d = $this->validated();
        $service = $d['gives'] === self::SERVICE;
        $once = $service && $d['pay'] === 'once';
        $counted = ! $service && FeatureCatalog::unit($d['gives']) !== null;

        return [
            'name' => $d['name'], 'summary' => $d['summary'] ?? null, 'feature_key' => $service ? null : $d['gives'], 'amount' => $counted ? (int) $d['amount'] : null,
            'repeats' => ! $once, 'monthly_minor' => $once ? null : Rupees::toMinor($d['monthly']), 'annual_minor' => $once ? null : Rupees::toMinor($d['annual']), 'once_minor' => $once ? Rupees::toMinor($d['once']) : null,
            // What is on or off cannot be had twice.
            'most' => $service || $counted ? (int) $d['most'] : 1, 'category' => $d['category'] ?? null, 'active' => (bool) ($d['active'] ?? false),
        ];
    }
}
