<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Region extends Model
{
    protected $primaryKey = 'code';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $fillable = ['code', 'name', 'sorting_bin'];

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'recipient_region_code', 'code');
    }
}
