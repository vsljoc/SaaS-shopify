<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Tenant;
use App\Services\PaymentSettingsService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * One provider's settings. Errors go to an error bag named after the provider so the other
 * provider's form on the same page stays clean, and secrets are never flashed back.
 */
class UpdatePaymentSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $site = Tenant::query()->find($this->route('tenantId'));

        return $site !== null && ($this->user()?->can('manage', $site) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $provider = $this->input('provider');
        if (is_string($provider) && array_key_exists($provider, PaymentSettingsService::PROVIDERS)) {
            $this->errorBag = $provider;
        }
    }

    public function rules(): array
    {
        return [
            'provider' => ['required', Rule::in(array_keys(PaymentSettingsService::PROVIDERS))],
            'is_active' => ['nullable', 'boolean'],
            'is_test_mode' => ['nullable', 'boolean'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'api_secret' => ['nullable', 'string', 'max:500'],
            'webhook_secret' => ['nullable', 'string', 'max:500'],
            'client_version' => ['nullable', 'string', 'max:10', 'regex:/^\d{1,3}$/'],
            'webhook_username' => ['nullable', 'string', 'max:100'],
            'website_name' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9_]+$/'],
        ];
    }

    public function messages(): array
    {
        $tooLong = 'Keep it under 500 characters. It looks like more than the key was pasted.';

        return [
            'provider.required' => 'Choose one of the gateways shown.',
            'provider.in' => 'Choose one of the gateways shown.',
            'client_version.regex' => 'Enter the client version number from the PhonePe dashboard, like 1.',
            'website_name.regex' => 'Copy the website name from the Paytm dashboard, like DEFAULT.',
            'is_active.boolean' => 'Choose whether to offer this provider at checkout.',
            'is_test_mode.boolean' => 'Choose test or live mode.',
            'api_key.max' => $tooLong,
            'api_secret.max' => $tooLong,
            'webhook_secret.max' => $tooLong,
            '*.string' => 'Paste the key as text.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        if ($this->isPrecognitive()) {
            parent::failedValidation($validator);
        }
        throw new HttpResponseException(redirect()->to($this->getRedirectUrl())
            ->withErrors($validator, $this->errorBag)
            ->withInput($this->except(PaymentSettingsService::SECRETS)));
    }
}
