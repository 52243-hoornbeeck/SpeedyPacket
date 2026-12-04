<?php

namespace App\Services\Traffic;

use App\Models\TrafficIncident;
use Illuminate\Support\Collection;

class VerkeersService
{
    public function haalWegafsluitingenOp(string $regioCode): Collection
    {
        // Verkeersmeldingen worden alleen getoond als er werkelijk gegevens zijn ingelezen.
        return TrafficIncident::current()->whereHas('regions', fn ($query) => $query->where('regions.code', $regioCode))
            ->orderByDesc('delay_seconds')->limit(10)->get();
    }
}
