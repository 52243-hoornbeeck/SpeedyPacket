<?php

namespace App\Domein;

use App\Enums\PakketStatus;
use App\Models\Pakket;
use Carbon\CarbonInterface;
use Ramsey\Uuid\Uuid;

final readonly class Facturatie
{
    public function __construct(
        public string $factuurId,
        public PakketStatus $status,
        public ?CarbonInterface $verwerktOp,
        public bool $geexporteerd,
    ) {}

    public static function vanPakket(Pakket $pakket): self
    {
        $export = $pakket->billingExportItem;

        return new self(
            $export?->factuur_id ?? Uuid::uuid5($pakket->pakket_id, 'facturatie')->toString(),
            $export?->confirmed_at !== null ? PakketStatus::GEFACTUREERD : PakketStatus::FACTUREERBAAR,
            $export?->confirmed_at, $export !== null,
        );
    }
}
