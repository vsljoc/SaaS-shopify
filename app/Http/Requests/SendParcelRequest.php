<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Shipping\CourierAccount;
use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Sending one order: which account, how heavy and how big, and the service when the seller chose one. */
final class SendParcelRequest extends FormRequest
{
    public const BOX = ['grams' => ['required', 'integer', 'min:1', 'max:50000'], 'length' => ['required', 'integer', 'min:1', 'max:200'], 'width' => ['required', 'integer', 'min:1', 'max:200'], 'height' => ['required', 'integer', 'min:1', 'max:200']];

    public function authorize(): bool
    {
        $site = Tenant::query()->find($this->route('tenantId'));

        return $site !== null && ($this->user()?->can('manage', $site) ?? false);
    }

    public function rules(): array
    {
        return self::BOX + ['account' => ['required', 'integer', Rule::exists(CourierAccount::class, 'id')->where('tenant_id', (string) $this->route('tenantId'))->whereNull('removed_at')], 'option' => ['nullable', 'string', 'max:60', 'regex:/^[\w .\-]+$/']];
    }

    public function messages(): array
    {
        return ['account.*' => 'Choose a courier account.', 'grams.*' => 'Enter the weight in grams, from 1 to 50000.', 'length.*' => 'Enter the length in cm, from 1 to 200.', 'width.*' => 'Enter the width in cm, from 1 to 200.',
            'height.*' => 'Enter the height in cm, from 1 to 200.', 'option.*' => 'Choose one of the services shown.'];
    }

    /** @return array{grams: int, length: int, width: int, height: int, option: ?string} */
    public function box(): array
    {
        // A service belongs to the account whose prices were shown; after changing the account it means nothing.
        $option = (string) $this->input('quoted') === (string) $this->validated('account') ? $this->validated('option') : null;

        return array_map('intval', $this->safe()->only(['grams', 'length', 'width', 'height'])) + ['option' => $option ?: null];
    }
}
