<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Wegafsluiting extends Model
{
    protected $table = 'wegafsluitingen';

    public $timestamps = false;

    protected $fillable = [
        'import_id', 'source', 'source_key', 'region_code', 'road_name',
        'road_key', 'record_key', 'road_source', 'location_label', 'location_text',
        'description', 'starts_at', 'ends_at', 'is_current',
    ];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_current' => 'boolean'];
    }

    public function scopeActueel(Builder $query): Builder
    {
        return $query->where('is_current', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
    }

    public static function wegSleutel(string $weg): string
    {
        return mb_substr(self::zoekTekst($weg), 0, 120);
    }

    /** Zelfde schrijfwijze voor bijvoorbeeld Pluim-es, Pluim es en N 219. */
    public static function zoekTekst(string $tekst): string
    {
        $tekst = Str::upper($tekst);
        $tekst = trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $tekst) ?? '');

        return preg_replace('/\b([ANS])\s+(\d{1,4})\b/u', '$1$2', $tekst) ?? $tekst;
    }

    public static function bevatWeg(string $tekst, string $wegSleutel): bool
    {
        // Hele woorden: N219 mag niet als N2190 worden gevonden.
        return $wegSleutel !== '' && str_contains(' '.self::zoekTekst($tekst).' ', ' '.$wegSleutel.' ');
    }

    public function bronLabel(): string
    {
        return match ($this->source) {
            'demo' => 'DEMO · fictief',
            'ndw_planning' => 'NDW · planning',
            default => 'NDW · actueel',
        };
    }
}
