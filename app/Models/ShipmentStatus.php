<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Query\Builder;

class ShipmentStatus extends Model
{
    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['code', 'step_no', 'label'];

    protected function casts(): array
    {
        return ['step_no' => 'integer'];
    }

    // De gebeurtenissen waarbij deze status is vastgelegd.
    public function scans(): HasMany
    {
        return $this->hasMany(ShipmentScan::class, 'status_code', 'code');
    }

    // Alleen pakketten waarvan dit de actuele bezorgstatus is.
    public function shipments(): HasManyThrough
    {
        return $this->hasManyThrough(
            Shipment::class,
            ShipmentScan::class,
            'status_code',
            'id',
            'code',
            'shipment_id',
        )->whereExists(function (Builder $query): void {
            $query->selectRaw('1')
                ->from('shipment_progress')
                ->whereColumn('shipment_progress.shipment_id', 'shipment_events.shipment_id')
                ->whereColumn('shipment_progress.status_code', 'shipment_events.status_code');
        });
    }
}
