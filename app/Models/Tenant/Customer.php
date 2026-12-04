<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Customer extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'phone', 'marketing_opt_in'];

    /** Same as the PostgreSQL grammar's format, so dates still cast after tenancy ends. */
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'marketing_opt_in' => 'boolean',
            'deleted_at' => 'datetime',
        ];
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function defaultAddress(): ?CustomerAddress
    {
        return $this->addresses()->where('is_default', true)->first()
            ?? $this->addresses()->first();
    }

    /** Saved addresses, the default first, then the newest. */
    public function orderedAddresses(): \Illuminate\Database\Eloquent\Collection
    {
        return $this->addresses()->orderByDesc('is_default')->orderByDesc('updated_at')->orderByDesc('id')->get();
    }

    /** A short fingerprint of the password hash: sessions made before a password change stop working. */
    public function sessionFingerprint(): string
    {
        return substr(hash('sha256', (string) $this->getAuthPassword()), 0, 32);
    }
}
