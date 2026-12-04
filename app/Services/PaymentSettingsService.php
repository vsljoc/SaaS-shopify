<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\Tenant\PaymentGatewaySetting;
use App\Models\User;
use App\Repositories\PaymentSettingsRepository;
use Illuminate\Validation\ValidationException;

/**
 * A store's Razorpay and Stripe keys. Secrets go in encrypted and never come back out: the page
 * only learns whether each one is saved. An empty field keeps the saved value, and a provider
 * cannot be switched on or put in live mode without its key and secret.
 *
 * Checkout does not use these settings yet (it runs the mock gateway), and the page says so.
 */
class PaymentSettingsService
{
    public const SECRETS = ['api_key', 'api_secret', 'webhook_secret'];

    public const PROVIDERS = [
        'razorpay' => [
            'label' => 'Razorpay',
            'fields' => ['api_key' => 'Key ID', 'api_secret' => 'Key secret', 'webhook_secret' => 'Webhook secret'],
        ],
        'stripe' => [
            'label' => 'Stripe',
            'fields' => ['api_key' => 'Publishable key', 'api_secret' => 'Secret key', 'webhook_secret' => 'Webhook signing secret'],
        ],
    ];

    public function __construct(private readonly PaymentSettingsRepository $settings) {}

    /** @return array<string, array<string, mixed>> one summary per provider, without secrets */
    public function overview(User $actor, Tenant $site): array
    {
        $this->authorize($actor, $site);
        $saved = $this->settings->all($site);
        $summaries = [];
        foreach (array_keys(self::PROVIDERS) as $provider) {
            $summaries[$provider] = $this->summary($provider, $saved[$provider] ?? null);
        }

        return $summaries;
    }

    /**
     * @param  array<string, mixed>  $data  validated UpdatePaymentSettingsRequest data
     * @return array<string, mixed> the provider's summary after saving
     *
     * @throws ValidationException when the provider is switched on or set live without its keys
     */
    public function save(User $actor, Tenant $site, array $data): array
    {
        $this->authorize($actor, $site);
        $provider = (string) $data['provider'];

        return $this->settings->withSetting($site, $provider, function (PaymentGatewaySetting $setting) use ($provider, $data): array {
            $setting->is_active = (bool) ($data['is_active'] ?? false);
            $setting->is_test_mode = (bool) ($data['is_test_mode'] ?? true);
            foreach (self::SECRETS as $field) {
                $value = trim((string) ($data[$field] ?? ''));
                if ($value !== '') {
                    $setting->{$field} = $value;
                }
            }

            if ($setting->is_active || ! $setting->is_test_mode) {
                $missing = [];
                $reason = ! $setting->is_test_mode ? 'live mode' : 'checkout';
                foreach (['api_key', 'api_secret'] as $field) {
                    if (! $this->isSaved($setting, $field)) {
                        $missing[$field] = 'Add the '.mb_strtolower(self::PROVIDERS[$provider]['fields'][$field]).' before turning on '.$reason.'.';
                    }
                }
                if ($missing !== []) {
                    throw ValidationException::withMessages($missing)->errorBag($provider);
                }
            }

            $this->settings->save($setting);

            return $this->summary($provider, $setting);
        });
    }

    private function summary(string $provider, ?PaymentGatewaySetting $setting): array
    {
        $saved = [];
        foreach (self::SECRETS as $field) {
            $saved[$field] = $setting !== null && $this->isSaved($setting, $field);
        }

        return [
            'provider' => $provider,
            'label' => self::PROVIDERS[$provider]['label'],
            'fields' => self::PROVIDERS[$provider]['fields'],
            'is_active' => (bool) ($setting?->is_active ?? false),
            'is_test_mode' => (bool) ($setting?->is_test_mode ?? true),
            'saved' => $saved,
            'saved_count' => count(array_filter($saved)),
            'updated_at' => $setting?->exists ? $setting->updated_at : null,
        ];
    }

    /** Reads the stored (encrypted) value without decrypting it. */
    private function isSaved(PaymentGatewaySetting $setting, string $field): bool
    {
        return filled($setting->getAttributes()[$field] ?? null);
    }

    private function authorize(User $actor, Tenant $site): void
    {
        abort_unless($site->site_type === 'ecommerce', 404);
        abort_unless($actor->can('manage', $site), 403);
    }
}
