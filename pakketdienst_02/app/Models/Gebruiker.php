<?php

namespace App\Models;

use App\Enums\Gebruikersrol;
use App\Models\Concerns\HeeftDomeinUuid;
use DateTimeInterface;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\NewAccessToken;
use LogicException;

abstract class Gebruiker extends Authenticatable implements MustVerifyEmail
{
    use HeeftDomeinUuid;

    protected $table = 'users';

    public function domeinUuidKolom(): string
    {
        return 'gebruiker_id';
    }

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    use HasApiTokens {
        createToken as private createSanctumToken;
    }

    // Alleen gewone profielvelden zijn vrij toewijsbaar.
    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected $attributes = [
        'account_role' => 'klant',
        'is_active' => true,
    ];

    // Laravel hasht nieuwe wachtwoorden en zet datums en booleans om.
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    // De database verwacht een e-mailadres in kleine letters.
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => Str::lower(trim($value)),
        );
    }

    // Het toegewezen rayon van een koerier.
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'courier_region_code', 'code');
    }

    // Pakketten die deze gebruiker heeft aangemeld.
    public function sentShipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'sender_id');
    }

    // Pakketten die aan dit geverifieerde ontvangersaccount zijn gekoppeld.
    public function receivedShipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'recipient_id');
    }

    // Pakketten die deze koerier moet of moest bezorgen.
    public function assignedShipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'courier_id');
    }

    // Statusgebeurtenissen die deze gebruiker heeft geregistreerd.
    public function shipmentScans(): HasMany
    {
        return $this->hasMany(ShipmentScan::class, 'actor_id');
    }

    // Controleer de rol van een ingeschakelde gebruiker.
    public function hasRole(string $role): bool
    {
        return $this->is_active && $this->account_role === $role;
    }

    public function rol(): ?Gebruikersrol
    {
        return Gebruikersrol::tryFrom($this->account_role);
    }

    public function isVerzenderVan(Pakket $pakket): bool
    {
        return $this->hasRole(Gebruikersrol::KLANT->value) && (int) $pakket->sender_id === (int) $this->id;
    }

    public function tweeFactorActief(): bool
    {
        return $this->hasConfirmedTwoFactorAuthentication();
    }

    // Alleen een bevestigde 2FA-instelling geldt als voltooid.
    public function hasConfirmedTwoFactorAuthentication(): bool
    {
        return $this->two_factor_confirmed_at !== null
            && filled($this->two_factor_secret)
            && filled($this->two_factor_recovery_codes);
    }

    // De database vereist voor ieder API-token een vervaldatum.
    public function createToken(
        string $name,
        array $abilities = [],
        ?DateTimeInterface $expiresAt = null,
    ): NewAccessToken {
        if (! $this->is_active) {
            throw new LogicException('Dit account is uitgeschakeld.');
        }

        return $this->createSanctumToken($name, $abilities, $expiresAt ?? now()->addDay());
    }
}
