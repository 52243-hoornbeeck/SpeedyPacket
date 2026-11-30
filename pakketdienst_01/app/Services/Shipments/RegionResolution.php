<?php

namespace App\Services\Shipments;

use App\Models\Region;

final readonly class RegionResolution
{
    public function __construct(public Region $region, public string $source) {}

    public function isManual(): bool
    {
        return $this->source === 'handmatig';
    }
}
