<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Verkeersimport extends Model
{
    protected $table = 'wegafsluiting_imports';

    public $timestamps = false;

    protected $fillable = ['source', 'published_at', 'imported_at', 'record_count', 'unknown_road_count'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'imported_at' => 'datetime', 'record_count' => 'integer', 'unknown_road_count' => 'integer'];
    }
}
