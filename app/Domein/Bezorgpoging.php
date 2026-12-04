<?php

namespace App\Domein;

use App\Enums\BezorgResultaat;
use App\Models\StatusWijziging;
use Carbon\CarbonInterface;

final readonly class Bezorgpoging
{
    public function __construct(
        public string $pogingId,
        public CarbonInterface $tijdstip,
        public BezorgResultaat $resultaat,
        public string $afleverlocatie,
        public ?string $opmerking,
    ) {}

    public static function vanWijziging(StatusWijziging $wijziging): self
    {
        return new self(
            $wijziging->wijziging_id, $wijziging->occurred_at, BezorgResultaat::from($wijziging->status_code),
            $wijziging->location_label, $wijziging->details,
        );
    }
}
