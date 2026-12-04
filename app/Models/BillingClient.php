<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\NewAccessToken;
use LogicException;

class BillingClient extends Authenticatable
{
    use HasApiTokens {
        createToken as private createSanctumToken;
    }

    protected $fillable = ['name'];

    protected $attributes = ['is_active' => true];

    // De activiteit van de koppeling is een boolean.
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    // Alle exports die door dit facturatiesysteem zijn aangevraagd.
    public function exports(): HasMany
    {
        return $this->hasMany(BillingExport::class, 'billing_client_id');
    }

    // Maak alleen voor een actieve koppeling een tijdelijk facturatietoken.
    public function createToken(
        string $name,
        array $abilities = ['billing:export'],
        ?DateTimeInterface $expiresAt = null,
    ): NewAccessToken {
        if (! $this->is_active) {
            throw new LogicException('Deze facturatiekoppeling is uitgeschakeld.');
        }

        if ($abilities !== ['billing:export']) {
            throw new LogicException('De facturatiekoppeling heeft alleen het recht billing:export.');
        }

        return $this->createSanctumToken($name, $abilities, $expiresAt ?? now()->addDay());
    }
}
