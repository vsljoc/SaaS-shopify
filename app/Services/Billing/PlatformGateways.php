<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\PlatformGateway;
use App\Models\User;
use App\Payments\GatewayException;
use App\Payments\Gateways;
use App\Payments\PaymentGateway;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The payment accounts customers pay the platform with, entered under Platform → Payment gateways. Razorpay keys of the
 * server's settings file (RAZORPAY_*) go on working until Razorpay is saved there.
 *
 * On the live site a gateway in test mode is offered to the platform owner alone: a test payment moves no money, so
 * nobody else may fill a wallet with one.
 */
final class PlatformGateways
{
    /** @return Collection<string, PlatformGateway> by provider, in the order of the screen */
    public function all(): Collection
    {
        $saved = PlatformGateway::query()->get()->keyBy('provider');
        $out = collect();
        foreach (array_keys(Gateways::PROVIDERS) as $provider) {
            $row = $saved->get($provider) ?? $this->fromFile($provider);
            if ($row) {
                $out[$provider] = $row;
            }
        }

        return $out;
    }

    /** The ones this person can pay with now. @return Collection<string, PlatformGateway> */
    public function for(?User $user): Collection
    {
        return $this->all()->filter(fn (PlatformGateway $g): bool => $g->is_active && filled($g->api_key) && filled($g->api_secret)
            && (! $g->is_test_mode || ! app()->environment('production') || ($user?->isSuperAdmin() ?? false)));
    }

    /** Whether or not it is switched on: payments that were started still arrive. @throws GatewayException */
    public function gateway(string $provider): PaymentGateway
    {
        return self::make($this->all()->get($provider) ?? throw new GatewayException('This way of paying is not available right now.'));
    }

    public static function make(PlatformGateway $g): PaymentGateway
    {
        return Gateways::make($g->provider, (string) $g->api_key, (string) $g->api_secret, $g->webhook_secret, (bool) $g->is_test_mode, (array) $g->extra);
    }

    /** @param array<string, mixed> $data validated input; an empty secret keeps the saved one */
    public function save(User $actor, string $provider, array $data): PlatformGateway
    {
        $row = PlatformGateway::query()->firstOrNew(['provider' => $provider]);
        if (! $row->exists && ($file = $this->fromFile($provider))) {
            $row->fill($file->only(Gateways::SECRETS));
        }
        $row->is_active = (bool) ($data['is_active'] ?? false);
        $row->is_test_mode = (bool) ($data['is_test_mode'] ?? true);
        foreach (array_keys(Gateways::PROVIDERS[$provider]['fields']) as $field) {
            if (($value = trim((string) ($data[$field] ?? ''))) !== '') {
                $row->{$field} = $value;
            }
        }
        $extra = (array) $row->extra;
        foreach (array_keys(Gateways::PROVIDERS[$provider]['extra'] ?? []) as $field) {
            $extra[$field] = trim((string) ($data[$field] ?? ''));
        }
        $row->extra = $extra;
        $problems = [];
        foreach (['api_key', 'api_secret'] as $field) {
            if (($row->is_active || ! $row->is_test_mode) && blank($row->{$field})) {
                $problems[$field] = 'Add the '.mb_strtolower(Gateways::PROVIDERS[$provider]['fields'][$field]).' before you switch '.Gateways::label($provider).' on.';
            }
        }
        if ($problems === [] && $wrong = Gateways::wrongMode($provider, $row->api_key, $row->api_secret, $row->is_test_mode)) {
            $problems[$provider === 'stripe' ? 'api_secret' : 'api_key'] = $wrong;
        }
        if ($problems !== []) {
            throw ValidationException::withMessages($problems)->errorBag($provider);
        }
        $row->updated_by = $actor->id;
        $row->save();

        return $row;
    }

    /** For the screen, without secrets. @return array<string, array<string, mixed>> */
    public function overview(): array
    {
        $all = $this->all();
        $out = [];
        foreach (Gateways::PROVIDERS as $provider => $about) {
            $row = $all->get($provider);
            $saved = array_map(static fn (string $field): bool => filled($row?->{$field}), array_combine(array_keys($about['fields']), array_keys($about['fields'])));
            $out[$provider] = [
                'provider' => $provider, 'label' => $about['label'], 'fields' => $about['fields'], 'extra_fields' => $about['extra'] ?? [],
                'extra' => array_intersect_key((array) $row?->extra, $about['extra'] ?? []),
                'is_active' => (bool) $row?->is_active, 'is_test_mode' => (bool) ($row?->is_test_mode ?? true),
                'saved' => $saved, 'saved_count' => count(array_filter($saved)), 'from_file' => $row !== null && ! $row->exists,
                'webhook_url' => route('platform.webhooks.receive', $provider),
            ];
        }

        return $out;
    }

    private function fromFile(string $provider): ?PlatformGateway
    {
        $keys = $provider === 'razorpay' ? (array) config('platform_billing.razorpay') : [];
        if (blank($keys['key_id'] ?? null) || blank($keys['key_secret'] ?? null)) {
            return null;
        }

        return new PlatformGateway(['provider' => $provider, 'is_active' => true, 'is_test_mode' => str_starts_with((string) $keys['key_id'], 'rzp_test_'),
            'api_key' => $keys['key_id'], 'api_secret' => $keys['key_secret'], 'webhook_secret' => $keys['webhook_secret'] ?? null, 'extra' => []]);
    }
}
