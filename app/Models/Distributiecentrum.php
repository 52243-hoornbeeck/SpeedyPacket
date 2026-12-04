<?php

namespace App\Models;

use App\Models\Concerns\HeeftDomeinUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Distributiecentrum extends Model
{
    use HeeftDomeinUuid;

    protected $table = 'distributiecentra';
    protected $primaryKey = 'centrum_id';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = ['naam', 'locatie', 'type', 'region_code'];

    public function domeinUuidKolom(): string
    {
        return 'centrum_id';
    }

    public function sorteerlanen(): HasMany
    {
        return $this->hasMany(Sorteerlaan::class, 'distributiecentrum_id', 'centrum_id');
    }
}
