<?php

namespace App\Domein;

use App\Models\Pakket;
use App\Services\Shipments\TrackingCode;
use Ramsey\Uuid\Uuid;

final readonly class Verzendlabel
{
    public function __construct(
        public string $labelId,
        public string $qrCode,
        public string $pdfLocatie,
        public string $trackingCode,
    ) {}

    public static function vanPakket(Pakket $pakket): self
    {
        return new self(
            Uuid::uuid5($pakket->pakket_id, 'verzendlabel')->toString(),
            app(TrackingCode::class)->payload($pakket->tracking_code),
            route('shipments.label', $pakket->id),
            $pakket->tracking_code,
        );
    }

    public function qrAfbeelding(): string
    {
        return app(TrackingCode::class)->image($this->trackingCode);
    }
}
