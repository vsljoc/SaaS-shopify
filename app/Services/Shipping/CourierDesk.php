<?php

declare(strict_types=1);

namespace App\Services\Shipping;

use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Models\Tenant;
use App\Models\User;
use App\Platform\CourierCatalog;
use App\Services\Shipping\Carriers\BharatShip;
use App\Services\Shipping\Carriers\CourierFailed;
use App\Services\ToolSwitches;
use App\Shipping\ParcelStates as S;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** The courier accounts of one store: connecting with the seller's own keys, changing and ending them. Keys are tried before they are saved. */
final class CourierDesk
{
    public const MOST = 10;

    public function __construct(private readonly ToolSwitches $tools, private readonly ParcelWork $work, private readonly OwnCourier $own) {}

    /** @return Collection<int, CourierAccount> */
    public function of(Tenant $site): Collection
    {
        return CourierAccount::query()->connected()->where('tenant_id', $site->getKey())->orderBy('id')->get();
    }

    public function find(Tenant $site, int $id): CourierAccount
    {
        return CourierAccount::query()->connected()->where('tenant_id', $site->getKey())->findOrFail($id);
    }

    /** What can be connected now. @return array<string, array<string, mixed>> */
    public function open(): array
    {
        return array_filter(CourierCatalog::all(), fn (string $key): bool => $this->tools->on('parcels.'.$key) && ($key !== CourierCatalog::OURS || $this->own->ready()), ARRAY_FILTER_USE_KEY);
    }

    /** @param array<string, mixed> $given validated by SaveCourierRequest */
    public function connect(User $actor, Tenant $site, string $courier, array $given): CourierAccount
    {
        if ($this->of($site)->count() >= self::MOST) {
            throw ValidationException::withMessages(['name' => 'A store can have up to '.self::MOST.' courier accounts. Disconnect one you don’t use.']);
        }
        if ($courier === CourierCatalog::OURS && $this->of($site)->contains('courier', $courier)) {
            throw ValidationException::withMessages(['name' => 'This store uses '.CourierCatalog::OURS_NAME.' already. Open it to change the pickup address.']);
        }
        $account = new CourierAccount(['tenant_id' => $site->getKey(), 'courier' => $courier, 'hook_key' => bin2hex(random_bytes(20)), 'connected_by' => $actor->getKey()]);

        return $this->save($account, $given, $given['keys'] ?? []);
    }

    /** A secret left empty stays as it is. @param array<string, mixed> $given */
    public function change(CourierAccount $account, array $given): CourierAccount
    {
        $account = $this->save($account, $given, array_filter($given['keys'] ?? [], 'filled') + Arr::where($account->credentials ?? [], fn ($v, $k): bool => CourierCatalog::find($account->courier)['fields'][$k]['type'] === 'password'));
        // News was not read while the keys were wrong.
        $account->status === CourierAccount::ACTIVE && $account->parcels()->whereIn('state', S::MOVING)->update(['next_at' => now(), 'failures' => 0]);

        return $account;
    }

    private function save(CourierAccount $account, array $given, array $keys): CourierAccount
    {
        $courier = CourierCatalog::find($account->courier);
        $settings = [
            'mode' => ($courier['test'] ?? false) && ($given['mode'] ?? 'live') === 'test' ? 'test' : 'live',
            'service' => $given['service'] ?? null, 'pickup' => $given['pickup'], 'box' => array_map('intval', $given['box']),
            'place' => $courier['place'] === 'list' ? ($given['place'] ?? $account->setting('place')) : ($given['place'] ?? null),
        ];
        $registered = $account->setting('pickup') == $given['pickup'] ? $account->setting('place') : null;
        $account->fill(['name' => trim((string) ($given['name'] ?? '')) ?: $courier['label'], 'credentials' => array_filter($keys, 'filled'), 'settings' => $settings, 'access_token' => null, 'token_expires_at' => null]);
        $this->attempt(fn () => CourierCatalog::carrier($account->courier)->check($account), $account, array_key_first($courier['fields']) ?? 'name');
        $places = [];
        if ($courier['place'] === 'list') {
            $places = $this->attempt(fn (): array => CourierCatalog::carrier($account->courier)->places($account), $account, 'name');
            // One place needs no question; a place that is gone there can't be used.
            $settings['place'] = count($places) === 1 ? $places[0]['id'] : (in_array($settings['place'], array_column($places, 'id'), true) ? $settings['place'] : null);
        }
        if ($courier['place'] === 'ours') {
            // An address can't be changed there, so a changed one is registered as a new one.
            $settings['place'] = $registered ?? $this->attempt(fn (): string => app(BharatShip::class)->register($account, (string) Tenant::query()->whereKey($account->tenant_id)->value('store_name')), $account, 'name');
        }
        $was = $account->status;
        $account->fill(['settings' => $settings, 'status' => $courier['place'] === 'list' && blank($settings['place']) ? CourierAccount::SETUP : ($account->exists && $was === CourierAccount::PAUSED ? $was : CourierAccount::ACTIVE), 'last_error' => null, 'checked_at' => now()])->save();

        return $account;
    }

    /** @return list<array{id: string, name: string, pincode: string}> */
    public function places(CourierAccount $account): array
    {
        return CourierCatalog::find($account->courier)['place'] === 'list' ? $this->attempt(fn (): array => CourierCatalog::carrier($account->courier)->places($account), $account, 'place') : [];
    }

    public function choosePlace(CourierAccount $account, string $id): void
    {
        if (! in_array($id, array_column($this->places($account), 'id'), true)) {
            throw ValidationException::withMessages(['place' => 'This pickup place is not in your courier account any more. Choose another one.']);
        }
        $account->update(['settings' => ['place' => $id] + ($account->settings ?? []), 'status' => $account->status === CourierAccount::SETUP ? CourierAccount::ACTIVE : $account->status]);
    }

    public function pause(CourierAccount $account, bool $on): void
    {
        $from = $on ? CourierAccount::PAUSED : CourierAccount::ACTIVE;
        if ($account->status === $from) {
            $account->update(['status' => $on ? CourierAccount::ACTIVE : CourierAccount::PAUSED]);
        }
    }

    public function disconnect(CourierAccount $account): void
    {
        $open = $account->parcels()->live()->whereNotIn('state', S::CLOSED)->count();
        if ($open > 0) {
            throw ValidationException::withMessages(['account' => $open.' '.($open === 1 ? 'parcel is' : 'parcels are').' still under way with it, and could not be followed any more. Pause it instead: then nothing new is sent with it.']);
        }
        // The keys go at once; the finished parcels keep the account's name.
        $account->update(['removed_at' => now(), 'credentials' => [], 'access_token' => null, 'token_expires_at' => null, 'status' => CourierAccount::PAUSED]);
    }

    private function attempt(callable $do, CourierAccount $account, string $field): mixed
    {
        try {
            return $do();
        } catch (CourierFailed $e) {
            throw ValidationException::withMessages([$field === 'name' || $field === 'place' ? $field : 'keys.'.$field => $this->work->clean($e->getMessage(), $account)]);
        }
    }
}
