<?php

declare(strict_types=1);

namespace App\Models\Calendar;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One host's link to their Google or Outlook calendar, in one workspace. */
class Connection extends CalendarModel
{
    public const ACTIVE = 'active';
    public const NEEDS_RECONNECT = 'needs_reconnect';

    public const PROVIDERS = ['google' => 'Google Calendar', 'microsoft' => 'Outlook'];

    protected $table = 'cal_connections';

    protected $fillable = [
        'workspace_id', 'user_id', 'provider', 'account_email', 'access_token', 'refresh_token', 'token_expires_at',
        'status', 'check_busy', 'add_bookings', 'sync_token', 'full_synced_at', 'last_synced_at', 'last_error',
    ];

    protected $attributes = ['status' => self::ACTIVE, 'check_busy' => true, 'add_bookings' => true];

    protected $casts = [
        'access_token' => 'encrypted', 'refresh_token' => 'encrypted', 'sync_token' => 'encrypted',
        'token_expires_at' => 'immutable_datetime', 'full_synced_at' => 'immutable_datetime', 'last_synced_at' => 'immutable_datetime',
        'check_busy' => 'boolean', 'add_bookings' => 'boolean', 'user_id' => 'integer',
    ];

    /** Tokens are credentials: never in arrays, JSON or logs. */
    protected $hidden = ['access_token', 'refresh_token', 'sync_token'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    public function label(): string
    {
        return self::PROVIDERS[$this->provider] ?? $this->provider;
    }
}
