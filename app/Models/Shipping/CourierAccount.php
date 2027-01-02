<?php

declare(strict_types=1);

namespace App\Models\Shipping;

use App\Models\Tenant;
use App\Platform\CourierCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A seller's own account with a courier, used by one store. */
class CourierAccount extends ShippingModel
{
    public const ACTIVE = 'active';

    /** Connected, but the seller still has to choose where parcels are picked up. */
    public const SETUP = 'setup';

    public const PAUSED = 'paused';

    /** The courier refused the keys: only the seller can fix it. */
    public const PROBLEM = 'problem';

    protected $table = 'ship_accounts';

    protected $fillable = ['tenant_id', 'courier', 'name', 'credentials', 'access_token', 'token_expires_at', 'settings', 'status', 'last_error', 'hook_key', 'checked_at', 'connected_by', 'removed_at'];

    protected $attributes = ['status' => self::ACTIVE];

    protected $casts = ['credentials' => 'encrypted:array', 'access_token' => 'encrypted', 'settings' => 'array', 'token_expires_at' => 'immutable_datetime', 'checked_at' => 'datetime', 'removed_at' => 'datetime'];

    /** Keys are credentials: never in arrays, JSON or logs. */
    protected $hidden = ['credentials', 'access_token', 'hook_key'];

    public function site(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function parcels(): HasMany
    {
        return $this->hasMany(Parcel::class, 'account_id');
    }

    public function scopeConnected(Builder $q): void
    {
        $q->whereNull('removed_at');
    }

    public function key(string $name): string
    {
        return trim((string) ($this->credentials[$name] ?? ''));
    }

    public function setting(string $name, mixed $default = null): mixed
    {
        return $this->settings[$name] ?? $default;
    }

    /** One line of the pickup address: name, phone, address, city, state, pincode, email. */
    public function pickup(string $name): string
    {
        return trim((string) ($this->settings['pickup'][$name] ?? ''));
    }

    /** Only a pickup address: the account behind it is the platform's. */
    public function isOurs(): bool
    {
        return $this->courier === CourierCatalog::OURS;
    }

    public function isTest(): bool
    {
        return $this->setting('mode') === 'test';
    }

    public function label(): string
    {
        return CourierCatalog::find($this->courier)['label'] ?? $this->courier;
    }

    /** @return array{0: string, 1: string} badge colour and words */
    public function state(): array
    {
        return match ($this->status) {
            self::ACTIVE => $this->last_error ? ['warn', 'Trying again'] : ['ok', $this->isTest() ? 'Test mode' : 'Connected'],
            self::SETUP => ['warn', 'Choose a pickup place'],
            self::PAUSED => ['', 'Paused'],
            default => ['bad', 'Needs attention'],
        };
    }
}
