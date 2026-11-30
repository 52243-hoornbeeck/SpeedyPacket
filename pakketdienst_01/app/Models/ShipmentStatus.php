<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    public function scans(): HasMany
    {
        return $this->hasMany(ShipmentScan::class, 'status_code', 'code');
    }
}
