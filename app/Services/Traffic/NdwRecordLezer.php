<?php

namespace App\Services\Traffic;

use App\Models\Wegafsluiting;
use Carbon\CarbonImmutable;
use DOMElement;
use DOMNode;
use DOMXPath;

class NdwRecordLezer
{
    private const XSI = 'http://www.w3.org/2001/XMLSchema-instance';

    public function __construct(private NdwVildLocaties $vild) {}

    /**
     * Werkzaamheden en bijbehorende verkeersmaatregelen kunnen in
     * verschillende records van dezelfde planningmelding staan.
     * Gebruik de openbare omschrijving daarvan alleen als zoekcontext,
     * nooit als bewijs dat een specifieke weg is afgesloten.
     */
    public function leesPlanningSituatie(DOMXPath $xpath, DOMElement $situatie, int &$herkendeMaatregelen): array
    {
        $rows = [];
        $context = [];
        foreach ($xpath->query('./*[local-name()="situationRecord"]', $situatie) ?: [] as $record) {
            $herkend = false;
            $rows += $this->lees($xpath, $record, $situatie->getAttribute('id'), true, $herkend);
            $herkendeMaatregelen += (int) $herkend;
            $type = strtolower($record->getAttributeNS(self::XSI, 'type'));
            if (str_contains($type, 'roadworks') || str_contains($type, 'constructionworks') || str_contains($type, 'maintenanceworks')) {
                $context = array_merge($context, $this->waarden($xpath, $record, [
                    'publicComment', 'generalPublicComment', 'situationRecordDescription',
                ]));
                foreach ($xpath->query('./*[local-name()="locationReference" or local-name()="groupOfLocations"]', $record) ?: [] as $location) {
                    $context = array_merge($context, $this->waarden($xpath, $location, [
                        'roadName', 'roadNumber', 'streetName', 'locationDescription', 'locationName',
                    ]));
                }
            }
        }
        $contextText = mb_substr(implode(' · ', array_unique($context)), 0, 1000);
        if ($contextText !== '') {
            foreach ($rows as &$row) {
                if ($row['road_name'] === null) {
                    $row['description'] = mb_substr($row['description'], 0, 900).' | Bijbehorende NDW-werkzaamheden (context, geen exacte locatie): '.$contextText;
                }
            }
            unset($row);
        }

        return $rows;
    }

    /** Een DATEX II-record kan meerdere wegbenamingen bevatten. */
    public function lees(DOMXPath $xpath, DOMElement $record, string $parentId, bool $planning = false, ?bool &$herkend = null): array
    {
        $type = strtolower($record->getAttributeNS(self::XSI, 'type'));
        $management = strtolower($this->tekst($xpath, $record, [
            'roadOrCarriagewayOrLaneManagementType', 'generalNetworkManagementType',
            'networkManagementType', 'roadManagementType',
        ]) ?? '');
        $constriction = strtolower($this->tekst($xpath, $record, ['trafficConstrictionType']) ?? '');
        $validity = strtolower($this->tekst($xpath, $record, ['validityStatus']) ?? '');
        $knownType = str_contains($type, 'roadorcarriagewayorlanemanagement') || str_contains($type, 'generalnetworkmanagement');
        $closure = str_contains($management, 'clos')
            || in_array($management, ['bridgeopening', 'rollingroadblock'], true)
            || in_array($constriction, ['roadblocked', 'carriagewayblocked', 'laneblocked', 'roadclosed', 'carriagewayclosed', 'laneclosed'], true);
        $herkend = $closure;
        if (in_array($validity, ['suspended', 'inactive', 'cancelled', 'canceled'], true)
            || str_contains($management, 'cleared') || str_contains($management, 'opened')) {
            return [];
        }
        // De planningsfeed bevat ook gewone werkzaamheden en evenementen.
        // Alleen een aangeduide afsluitingsmaatregel wordt gebruikt.
        if (! $closure && ! (! $planning && $knownType && $management === '')) {
            return [];
        }

        $starts = $this->tijd($xpath, $record, ['overallStartTime', 'startTime']);
        $ends = $this->tijd($xpath, $record, ['overallEndTime', 'endTime']);
        if ($planning && ($ends?->isPast() || ($starts && $starts->greaterThan(CarbonImmutable::now()->addDays(7))))) {
            return [];
        }

        // Gebruik publieke opmerkingen; een intern contact of omleidingsadvies
        // wordt niet als naam van de afgesloten weg aangenomen.
        $comments = $this->waarden($xpath, $record, ['publicComment', 'generalPublicComment', 'situationRecordDescription']);
        $description = implode(' · ', $comments);
        if ($description === '') {
            $description = $planning ? 'Afsluiting volgens de planning van de wegbeheerder.' : 'Afsluiting gemeld in de openbare NDW-feed.';
        }
        $names = [];
        $locationTexts = [];
        $labels = [];
        // DATEX II v3: locationReference, v2: groupOfLocations.
        // Alleen de locatie van dit record, niet de alternatieve route.
        $locations = $xpath->query('./*[local-name()="locationReference" or local-name()="groupOfLocations" or local-name()="location"]', $record);
        foreach ($locations ?: [] as $location) {
            foreach ($this->waarden($xpath, $location, ['roadNumber', 'roadName', 'streetName', 'roadReferenceName', 'roadwayName']) as $value) {
                $this->voegWegToe($names, $value, 'ndw-wegnaam');
                $locationTexts[] = $value;
            }
            foreach ($this->waarden($xpath, $location, [
                'locationDescription', 'locationName', 'roadsideReferencePointDescription',
                'administrativeArea', 'townName', 'municipalityName', 'cityName',
                'predefinedLocationName', 'pointName', 'firstName', 'secondName',
                'roadDestination', 'roadsideReferencePointName',
            ]) as $value) {
                $locationTexts[] = $value;
                $labels[] = $value;
            }
            // VILD is uitsluitend de officiële, lokaal ingelezen NDW-locatietabel.
            foreach ($this->vild->zoek($xpath, $location) as $referentie) {
                foreach ($referentie['wegen'] as $name) {
                    $this->voegWegToe($names, $name, 'ndw-vild');
                    $locationTexts[] = $name;
                }
                foreach ($referentie['labels'] as $label) {
                    $locationTexts[] = $label;
                    $labels[] = $label;
                }
            }
            // Zichtbaar maken dat er een locatiereferentie is, ook zonder vertaling.
            foreach ($this->waarden($xpath, $location, ['specificLocation']) as $code) {
                if (ctype_digit($code)) {
                    $labels[] = 'Alert-C '.$code;
                }
            }
        }
        foreach ($locationTexts as $tekst) {
            if (preg_match_all('/\b[ANS]\s*\d{1,4}\b/iu', $tekst, $matches)) {
                foreach ($matches[0] as $match) {
                    $key = Wegafsluiting::wegSleutel($match);
                    if (! isset($names[$key])) {
                        $this->voegWegToe($names, $key, 'ndw-locatietekst');
                    }
                }
            }
        }
        $locationText = implode(' · ', array_unique($locationTexts));
        $locationLabel = implode(' · ', array_unique($labels));
        if ($locationLabel === '') {
            $locationLabel = $locationText !== '' ? $locationText : 'NDW geeft geen leesbare straat- of locatieomschrijving.';
        }

        $id = $record->getAttribute('id') ?: hash('sha256', $record->ownerDocument->saveXML($record));
        $recordKey = hash('sha256', $parentId.'|'.$id);
        $resultaat = [];
        foreach ($names ?: ['' => ['name' => null, 'source' => null]] as $key => $weg) {
            $sourceKey = hash('sha256', $parentId.'|'.$id.'|'.$key);
            $resultaat[$sourceKey] = [
                'source_key' => $sourceKey,
                'record_key' => $recordKey,
                'region_code' => null,
                'road_name' => $weg['name'],
                'road_key' => $weg['name'] === null ? null : $key,
                'road_source' => $weg['source'],
                'location_label' => mb_substr($locationLabel, 0, 240),
                'location_text' => mb_substr($locationText, 0, 3000),
                'description' => mb_substr($description, 0, 2000),
                'starts_at' => $starts,
                'ends_at' => $ends,
            ];
        }

        return $resultaat;
    }

    private function voegWegToe(array &$names, string $name, string $source): void
    {
        $key = Wegafsluiting::wegSleutel($name);
        if ($key !== '' && ! isset($names[$key])) {
            $names[$key] = ['name' => mb_substr($name, 0, 120), 'source' => $source];
        }
    }

    /** Lees naamvelden en hun eventuele meertalige waarden zonder teksten samen te plakken. */
    private function waarden(DOMXPath $xpath, DOMNode $node, array $velden): array
    {
        $result = [];
        $voorwaarden = implode(' or ', array_map(fn ($veld) => 'local-name()="'.$veld.'"', $velden));
        foreach ($xpath->query('.//*['.$voorwaarden.'] | .//@*['.$voorwaarden.']', $node) ?: [] as $value) {
            $values = $value instanceof DOMElement ? $xpath->query('.//*[local-name()="value"]', $value) : null;
            $keuzes = $values && $values->length > 0 ? $values : [$value];
            foreach ($keuzes as $keuze) {
                $text = trim(preg_replace('/\s+/u', ' ', $keuze->textContent) ?? '');
                if ($text !== '') {
                    $result[] = $text;
                }
            }
        }
        return array_values(array_unique($result));
    }

    private function tekst(DOMXPath $xpath, DOMNode $node, array $velden): ?string
    {
        // Volg de opgegeven prioriteit, bijvoorbeeld overallStartTime voor startTime.
        foreach ($velden as $veld) {
            $waarden = $this->waarden($xpath, $node, [$veld]);
            if ($waarden !== []) {
                return $waarden[0];
            }
        }
        return null;
    }

    public function tijd(DOMXPath $xpath, DOMNode $node, array $velden): ?CarbonImmutable
    {
        return $this->leesTijd($this->tekst($xpath, $node, $velden));
    }

    public function leesTijd(?string $value): ?CarbonImmutable
    {
        if ($value === null || ! preg_match('/^\d{4}-\d{2}-\d{2}T/', $value)) {
            return null;
        }
        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (\Throwable) {
            return null;
        }
    }
}

