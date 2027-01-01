<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Mail;
use App\Mail\AccountPasswordReset;
use App\Services\AccountPasswords;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, MustVerifyEmailTrait;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'plan',
        'addons',
        'city',
        'state',
        'country',
        'postal_code'
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'two_step_on_at' => 'datetime',
        'suspended_at' => 'datetime',
        'password' => 'hashed',
        'addons' => 'array', // Cast JSON to array automatically
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_step_secret',
        'two_step_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** @param string $token */
    public function sendPasswordResetNotification($token): void
    {
        Mail::to($this->email)->send(new AccountPasswordReset($this->name, route('password.reset', ['token' => $token, 'email' => $this->email]), AccountPasswords::minutes()));
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }
    public function isAdmin(): bool
    {
        return in_array($this->role, ['admin', 'customer_owner'], true);
    }
    public function isGuest(): bool
    {
        return $this->role === 'guest';
    }

    public function hasPermission(string $feature): bool
    {
        if ($this->isSuperAdmin()) return true;
        // Logic to check if $feature exists in 'plan' or 'addons'
        return in_array($feature, $this->addons ?? []);
    }
}
