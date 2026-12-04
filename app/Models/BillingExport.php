<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BillingExport extends Model
{
    // Een export heeft alleen een aanmaakdatum.
    public const UPDATED_AT = null;

    protected $fillable = ['billing_client_id', 'request_key'];

    // De facturatiecliënt die deze export heeft aangevraagd.
    public function client(): BelongsTo
    {
        return $this->belongsTo(BillingClient::class, 'billing_client_id');
    }

    // Alle zendingen die in deze export zijn opgenomen.
    public function items(): HasMany
    {
        return $this->hasMany(BillingExportItem::class, 'billing_export_id');
    }
}
