<?php

namespace App\Services\Shipments;

use App\Enums\AfleverLocatie;
use App\Models\Shipment;
use Illuminate\Validation\ValidationException;

class Bezorgbewijs
{
    /**
     * Het bewijs wordt pas opgeslagen nadat de workflow de rol en status
     * heeft gecontroleerd. De handtekening wordt versleuteld door het model.
     */
    public function maak(
        Shipment $pakket,
        ?string $huidig,
        string $handeling,
        ?string $locatieSoort,
        ?string $handtekening,
        ?string $details,
    ): array {
        if (! in_array($handeling, ShipmentWorkflow::DELIVERED, true)) {
            return [];
        }

        $locatie = match (true) {
            $handeling === 'afgeleverd_buren' => AfleverLocatie::BUREN,
            $huidig === 'naar_verzamelpunt' => AfleverLocatie::VERZAMELPUNT,
            default => AfleverLocatie::tryFrom($locatieSoort ?? 'adres'),
        };
        if ($locatie === null
            || ($handeling === 'afgeleverd' && $huidig !== 'naar_verzamelpunt'
                && ! in_array($locatie, [AfleverLocatie::ADRES, AfleverLocatie::BRIEVENBUS, AfleverLocatie::ANDERE_LOCATIE], true))) {
            throw ValidationException::withMessages(['delivery_location_kind' => 'Kies een toegestane afleverlocatie. Gebruik voor buren de aparte scanhandeling.']);
        }
        if ($locatie === AfleverLocatie::BRIEVENBUS && ($pakket->is_letterbox !== true || $pakket->signature_required === true)) {
            throw ValidationException::withMessages(['delivery_location_kind' => 'Bezorging in de brievenbus mag alleen bij een brievenbuspakket zonder verplichte handtekening.']);
        }
        if ($locatie === AfleverLocatie::ANDERE_LOCATIE && blank($details)) {
            throw ValidationException::withMessages(['details' => 'Vul de afgesproken andere afleverlocatie en reden in.']);
        }

        $png = $this->controleerHandtekening($handtekening);
        if ($pakket->signature_required === true && $png === null) {
            throw ValidationException::withMessages(['signature_data' => 'Dit pakket vereist een handtekening. Laat de ontvanger tekenen voordat je de aflevering registreert.']);
        }

        return [
            'delivery_location_kind' => $locatie->value,
            'signature_png' => $png,
        ];
    }

    private function controleerHandtekening(?string $waarde): ?string
    {
        if (blank($waarde)) {
            return null;
        }
        $prefix = 'data:image/png;base64,';
        if (! str_starts_with($waarde, $prefix) || strlen($waarde) > 160000) {
            throw ValidationException::withMessages(['signature_data' => 'De handtekening is niet geldig. Teken opnieuw.']);
        }
        $bytes = base64_decode(substr($waarde, strlen($prefix)), true);
        $image = $bytes !== false && strlen($bytes) <= 120000 ? @getimagesizefromstring($bytes) : false;
        if ($image === false || $image[2] !== IMAGETYPE_PNG || $image[0] < 2 || $image[1] < 2 || $image[0] > 900 || $image[1] > 400) {
            throw ValidationException::withMessages(['signature_data' => 'De handtekening heeft een ongeldig afbeeldingsformaat. Teken opnieuw.']);
        }

        // Bewaar uitsluitend de gevalideerde PNG-bytes als base64 in de
        // versleutelde databasekolom; nooit een URL of uitvoerbare code.
        return base64_encode($bytes);
    }
}
