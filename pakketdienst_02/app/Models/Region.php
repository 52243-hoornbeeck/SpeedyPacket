<?php

namespace App\Models;

use App\Models\Concerns\HeeftDomeinUuid;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Region extends Model
{
    use HeeftDomeinUuid;

    protected $table = 'regions';

    public function domeinUuidKolom(): string
    {
        return 'laan_id';
    }

    public function distributiecentrum(): BelongsTo
    {
        return $this->belongsTo(Distributiecentrum::class, 'distributiecentrum_id', 'centrum_id');
    }

    public function provinciaalCentrum(): BelongsTo
    {
        return $this->belongsTo(Distributiecentrum::class, 'provinciaal_centrum_id', 'centrum_id');
    }

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['code', 'name', 'sorting_bin'];

    // De koeriers die aan dit rayon zijn toegewezen.
    public function couriers(): HasMany
    {
        return $this->hasMany(User::class, 'courier_region_code', 'code');
    }

    // Alle pakketten met een bestemmingsadres in dit rayon.
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'recipient_region_code', 'code');
    }

    // Verkeersmeldingen kunnen bij meerdere provincies horen.
    public function trafficIncidents(): BelongsToMany
    {
        return $this->belongsToMany(
            TrafficIncident::class,
            'traffic_report_regions',
            'region_code',
            'traffic_report_id',
            'code',
            'id',
        );
    }
}

