<?php

namespace App\Models;

use App\Models\Concerns\HeeftDomeinUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingExportItem extends Model
{
    use HeeftDomeinUuid;

    public function domeinUuidKolom(): string
    {
        return 'factuur_id';
    }

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime'];
    }

    // De zending is tevens de primaire sleutel, dus kan slechts één keer worden geëxporteerd.
    protected $primaryKey = 'shipment_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['shipment_id', 'billing_export_id'];

    protected $attributes = ['required_status' => 'afgeleverd'];

    // De facturatie-export waarin deze regel is opgenomen.
    public function export(): BelongsTo
    {
        return $this->belongsTo(BillingExport::class, 'billing_export_id');
    }

    // Het afgeleverde pakket waarop de exportregel betrekking heeft.
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }
}
