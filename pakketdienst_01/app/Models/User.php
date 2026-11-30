<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected $attributes = ['account_role' => 'klant', 'is_active' => true];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => Str::lower(trim($value)));
    }

    public function sentShipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'sender_id');
    }

    public function receivedShipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'recipient_id');
    }

    public function hasRole(string $role): bool
    {
        return $this->is_active && $this->account_role === $role;
    }

    public function hasConfirmedTwoFactorAuthentication(): bool
    {
        return $this->two_factor_confirmed_at !== null
            && filled($this->two_factor_secret)
            && filled($this->two_factor_recovery_codes);
    }
}
