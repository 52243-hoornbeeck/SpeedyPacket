<?php

namespace App\Domein;

use App\Enums\PakketStatus;
use App\Models\StatusWijziging;

final readonly class Retour
{
    public function __construct(
        public string $retourId,
        public ?string $reden,
        public PakketStatus $retourStatus,
        public string $pdfLocatie,
    ) {}

    public static function vanWijziging(StatusWijziging $wijziging): self
    {
        return new self(
            $wijziging->wijziging_id, $wijziging->details, PakketStatus::from($wijziging->status_code),
            route('shipments.return', $wijziging->shipment_id),
        );
    }
}
