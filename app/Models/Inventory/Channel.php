<?php

declare(strict_types=1);

namespace App\Models\Inventory;

use App\Models\Tenant;
use App\Models\User;
use App\Platform\MarketplaceCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One place the seller sells: an own store, or an account on a marketplace. */
class Channel extends InventoryModel
{
    public const SITE = 'site';

    /** Connected; both numbers are shown and nothing is sent yet. */
    public const REVIEW = 'review';
    public const ACTIVE = 'active';
    public const PAUSED = 'paused';
    /** The marketplace refused the keys: the seller must act. */
    public const PROBLEM = 'problem';

    protected $table = 'inv_channels';

    protected $fillable = [
        'workspace_id', 'kind', 'name', 'tenant_id', 'credentials', 'access_token', 'token_expires_at', 'settings', 'status', 'last_error', 'failures',
        'next_try_at', 'counting_from', 'orders_checked_at', 'listings_read_at', 'synced_at', 'busy_until', 'queued_at', 'connected_by', 'removed_at', 'place_id',
        'price_rule', 'prices_on_at', 'price_error', 'price_failures', 'price_next_try_at',
    ];

    protected $attributes = ['status' => self::REVIEW, 'failures' => 0];

    protected $casts = [
        'place_id' => 'integer', 'credentials' => 'encrypted:array', 'access_token' => 'encrypted', 'settings' => 'array', 'failures' => 'integer',
        'token_expires_at' => 'immutable_datetime', 'next_try_at' => 'immutable_datetime', 'counting_from' => 'immutable_datetime',
        'orders_checked_at' => 'immutable_datetime', 'listings_read_at' => 'immutable_datetime', 'synced_at' => 'immutable_datetime',
        'busy_until' => 'immutable_datetime', 'queued_at' => 'immutable_datetime', 'removed_at' => 'immutable_datetime',
        'price_rule' => 'array', 'prices_on_at' => 'immutable_datetime', 'price_failures' => 'integer', 'price_next_try_at' => 'immutable_datetime',
    ];

    /** Keys are credentials: never in arrays, JSON or logs. */
    protected $hidden = ['credentials', 'access_token'];

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class, 'channel_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /** Who connected it. */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by');
    }

    public function scopeConnected(Builder $query): void
    {
        $query->whereNull('removed_at');
    }

    public function isSite(): bool
    {
        return $this->kind === self::SITE;
    }

    /** Works with files the seller uploads and downloads, because there is no open connection, or nobody signed in. */
    public function isByFile(): bool
    {
        return ! $this->isSite() && match (MarketplaceCatalog::find($this->kind)['by'] ?? null) {
            'file' => true, 'signin' => $this->setting('account') === null, default => false,
        };
    }

    /** The seller signed in at the marketplace; there are no keys to change. */
    public function isSignedIn(): bool
    {
        return ! $this->isByFile() && (in_array($this->kind, MarketplaceCatalog::bySignIn(), true) || $this->setting('by_app') === true);
    }

    /** The marketplace ends a listing for good when its number reaches 0. Nothing is sent before that is changed there. */
    public function losesSoldOut(): bool
    {
        return $this->setting('keeps_sold_out') === false;
    }

    /** The seller compared the prices and pressed start; while it is paused they wait like the stock. */
    public function sendsPrices(): bool
    {
        return $this->prices_on_at !== null && $this->isActive() && ! $this->isByFile();
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE && $this->removed_at === null;
    }

    public function kindLabel(): string
    {
        return $this->isSite() ? 'Your store' : (MarketplaceCatalog::find($this->kind)['label'] ?? $this->kind);
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return $this->settings[$key] ?? $default;
    }

    /** How far it is with its prices. @return array{0: string, 1: string} badge colour and words */
    public function priceState(): array
    {
        return match (true) {
            $this->isByFile() => ['', $this->price_rule === null ? 'By file, no rule yet' : 'By file'],
            $this->price_rule === null => ['', 'No rule yet'],
            ! $this->isActive() => ['', $this->status === self::REVIEW ? 'Start its stock first' : 'Waits for its stock'],
            $this->prices_on_at === null => ['info', 'Compare and start'],
            $this->price_error !== null => ['warn', 'Trying again'],
            default => ['ok', 'Sends your prices'],
        };
    }

    /** @return array{0: string, 1: string} badge colour and words */
    public function state(): array
    {
        return match ($this->status) {
            self::ACTIVE => $this->last_error ? ['warn', 'Trying again'] : ['ok', $this->isByFile() ? 'By file' : 'In step'],
            self::PAUSED => ['', 'Paused'],
            self::PROBLEM => ['bad', 'Needs attention'],
            default => ['info', 'Compare and start'],
        };
    }
}
