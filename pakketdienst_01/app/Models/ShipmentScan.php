<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentScan extends Model
{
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
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'scanned_at' => 'datetime',
        ];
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
