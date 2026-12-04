<?php

namespace App\Models;

use App\Models\Concerns\HeeftDomeinUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notificatie extends Model
{
    use HeeftDomeinUuid;

    protected $table = 'notificaties';
    protected $primaryKey = 'notificatie_id';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $fillable = ['pakket_id', 'onderwerp', 'verzonden_op'];

    public function domeinUuidKolom(): string
    {
        return 'notificatie_id';
    }

    protected function casts(): array
    {
        return ['verzonden_op' => 'datetime'];
    }

    public function pakket(): BelongsTo
    {
        return $this->belongsTo(Pakket::class, 'pakket_id', 'pakket_id');
    }
}
