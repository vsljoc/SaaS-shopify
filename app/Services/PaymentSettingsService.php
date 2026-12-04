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
        'phonepe' => [
            'label' => 'PhonePe',
            'fields' => ['api_key' => 'Client ID', 'api_secret' => 'Client secret', 'webhook_secret' => 'Webhook password'],
            // Not secret: shown back on the page.
            'extra' => ['client_version' => 'Client version', 'webhook_username' => 'Webhook username'],
        ],
    ];

    private ?Tenant $site = null;

    public function __construct(
        private readonly PaymentSettingsRepository $settings,
        private readonly \App\Repositories\StoreSettingsRepository $store,
    ) {}

    /** Cash on delivery: on/off, fee and maximum order, in rupees for the form. */
    public function cod(User $actor, Tenant $site): array
    {
        $this->authorize($actor, $site);
        $cod = \App\Shipping\ShippingSettings::normaliseCod($this->store->read($site, \App\Shipping\ShippingSettings::COD_KEY) ?: null);

        return [
            'enabled' => $cod['enabled'],
            'fee' => $cod['fee_minor'] / 100,
            'max_order' => $cod['max_order_minor'] !== null ? $cod['max_order_minor'] / 100 : null,
        ];
    }

    /** @param array{enabled: bool, fee_minor: int, max_order_minor: ?int} $cod */
    public function saveCod(User $actor, Tenant $site, array $cod): void
    {
        $this->authorize($actor, $site);
        $this->store->write($site, \App\Shipping\ShippingSettings::COD_KEY, \App\Shipping\ShippingSettings::normaliseCod($cod));
    }

    /** @return array<string, array<string, mixed>> one summary per provider, without secrets */
    public function overview(User $actor, Tenant $site): array
    {
        $this->authorize($actor, $site);
        $this->site = $site;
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
        $this->site = $site;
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
            if (isset(self::PROVIDERS[$provider]['extra'])) {
                $extra = is_array($setting->extra) ? $setting->extra : [];
                foreach (array_keys(self::PROVIDERS[$provider]['extra']) as $field) {
                    if (array_key_exists($field, $data) && $data[$field] !== null) {
                        $extra[$field] = trim((string) $data[$field]);
                    }
                }
                $setting->extra = $extra;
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
            'extra_fields' => self::PROVIDERS[$provider]['extra'] ?? [],
            'extra' => array_intersect_key(is_array($setting?->extra) ? $setting->extra : [], self::PROVIDERS[$provider]['extra'] ?? []),
            // Paste this into the provider's dashboard so payments confirm even if the shopper closes the tab.
            'webhook_url' => $this->site?->publicUrl('/webhooks/payments/'.$provider),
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
