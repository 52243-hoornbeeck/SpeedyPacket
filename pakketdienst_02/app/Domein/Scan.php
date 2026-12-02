<?php

namespace App\Domein;

use App\Enums\ScanType;
use App\Models\StatusWijziging;
use Carbon\CarbonInterface;

final readonly class Scan
{
    public function __construct(
        public string $scanId,
        public string $gescandeCode,
        public CarbonInterface $tijdstip,
        public string $locatie,
        public ScanType $scanType,
    ) {}

    public static function vanWijziging(StatusWijziging $wijziging, string $trackingCode): self
    {
        return new self(
            $wijziging->wijziging_id, $trackingCode, $wijziging->occurred_at,
            $wijziging->location_label, ScanType::from($wijziging->entry_method),
        );
    }
}
