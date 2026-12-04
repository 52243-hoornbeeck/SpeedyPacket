<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TrafficIncident extends Model
{
    protected $table = 'traffic_reports';

    public $timestamps = false;

    protected $fillable = [
        'traffic_import_id',
        'source_key',
        'category',
        'road_name',
        'location_label',
        'description',
        'delay_seconds',
        'starts_at',
        'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'delay_seconds' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    // Een melding kan betrekking hebben op verschillende rayons.
    public function regions(): BelongsToMany
    {
        return $this->belongsToMany(
            Region::class,
            'traffic_report_regions',
            'traffic_report_id',
            'region_code',
            'id',
            'code',
        );
    }

    // Selecteer uitsluitend geldige meldingen uit de nieuwste verkeersimport.
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereIn('traffic_reports.id', function ($subquery): void {
            $subquery->select('traffic_report_id')->from('current_traffic');
        });
    }

    // Geef een naar boven afgeronde vertraging in minuten, indien bekend.
    public function delayMinutes(): ?int
    {
        return $this->delay_seconds === null
            ? null
            : (int) ceil($this->delay_seconds / 60);
    }
}
