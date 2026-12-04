<?php

namespace App\Models;

use App\Enums\AfleverLocatie;
use App\Enums\PakketStatus;
use App\Models\Concerns\HeeftDomeinUuid;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StatusWijziging extends Model
{
    use HeeftDomeinUuid;

    public function domeinUuidKolom(): string
    {
        return 'wijziging_id';
    }

    public function pakketStatus(): ?PakketStatus
    {
        return PakketStatus::tryFrom($this->status_code);
    }

    // De bestaande tabel bevat scans en overige statusgebeurtenissen.
    protected $table = 'shipment_events';

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [
        'shipment_id',
        'status_code',
        'actor_id',
        'entry_method',
        'location_label',
        'details',
        'occurred_at',
        'scanned_at',
        'delivery_location_kind',
        'signature_png',
    ];

    // Handtekeningen zijn nooit onderdeel van JSON- of API-uitvoer.
    protected $hidden = ['signature_png'];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'scanned_at' => 'datetime',
            'signature_png' => 'encrypted',
        ];
    }

    public function afleverLocatie(): ?AfleverLocatie
    {
        return AfleverLocatie::tryFrom($this->delivery_location_kind ?? '')
            ?? ($this->status_code === 'afgeleverd_buren' ? AfleverLocatie::BUREN : null);
    }

    public function heeftHandtekening(): bool
    {
        return filled($this->getRawOriginal('signature_png'));
    }

    // scanned_at is een alias voor de echte kolom occurred_at.
    protected function scannedAt(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->occurred_at,
            set: fn ($value): array => ['occurred_at' => $this->fromDateTime($value)],
        );
    }

    // Het pakket waarvan de status is vastgelegd.
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }

    // De geregistreerde stap uit de vaste statustabel.
    public function status(): BelongsTo
    {
        return $this->belongsTo(ShipmentStatus::class, 'status_code', 'code');
    }

    // De gebruiker die de handeling heeft uitgevoerd.
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
