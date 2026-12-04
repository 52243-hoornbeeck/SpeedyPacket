<?php

namespace App\Services\Traffic;

use DOMNode;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Optionele vertaling van Alert-C-locaties met de officiële NDW-VILD-tabel.
 * Geen GPS, geocoding of andere verkeersdienst. Zonder passende tabel
 * wordt een locatiecode nooit aan een willekeurige weg gekoppeld.
 */
class NdwVildLocaties
{
    private array $tabellen = [];

    public function zoek(DOMXPath $xpath, DOMNode $location): array
    {
        $resultaat = [];
        foreach ($xpath->query('.//*[local-name()="alertCLinear" or local-name()="alertCPoint"]', $location) ?: [] as $reference) {
            $veld = fn (string $naam): string => trim($xpath->evaluate('string(.//*[local-name()="'.$naam.'"][1])', $reference));
            $country = strtoupper($veld('alertCLocationCountryCode'));
            $version = $veld('alertCLocationTableNumber').'.'.strtoupper($veld('alertCLocationTableVersion'));
            if (! in_array($country, ['8', 'D'], true) || ! preg_match('/^\d{1,2}\.\d{1,3}\.[A-Z]$/D', $version)) {
                continue;
            }

            $table = $this->tabel($version);
            if ($table === []) {
                continue;
            }
            foreach ($xpath->query('.//*[local-name()="specificLocation"]', $reference) ?: [] as $node) {
                $code = trim($node->textContent);
                if (! ctype_digit($code) || ! isset($table[(int) $code])) {
                    continue;
                }
                $row = $table[(int) $code];
                $roads = array_values(array_filter([$row[0], $row[1]]));
                // Een punt kan alleen via zijn eigen lineaire referentie
                // een wegaanduiding erven, niet van een nabijgelegen punt.
                $lin = $row[4];
                $seen = [(int) $code => true];
                for ($depth = 0; $depth < 8 && isset($table[$lin]) && ! isset($seen[$lin]) && $lin > 0 && $roads === []; $depth++) {
                    $seen[$lin] = true;
                    $parent = $table[$lin];
                    $roads = array_values(array_filter([$parent[0], $parent[1]]));
                    $lin = $parent[4];
                }
                $resultaat[] = [
                    'wegen' => $roads,
                    'labels' => array_values(array_filter([$row[2], $row[3]])),
                ];
            }
        }

        return $resultaat;
    }

    private function tabel(string $version): array
    {
        if (! array_key_exists($version, $this->tabellen)) {
            // Beperk geheugenverbruik. De twee gebruikelijke versies kunnen
            // tijdens één import naast elkaar voorkomen.
            if (count($this->tabellen) >= 2) {
                $this->tabellen = [];
            }
            $this->tabellen[$version] = [];
            $bestand = storage_path('app/private/ndw/VILD'.$version.'.zip');
            if (is_file($bestand) && filesize($bestand) <= 60 * 1024 * 1024) {
                try {
                    $this->tabellen[$version] = $this->leesZip($bestand, $version);
                } catch (\Throwable) {
                    // Andere NDW-meldingen blijven bruikbaar bij een ontbrekende
                    // of ongeldige optionele locatietabel.
                }
            }
        }

        return $this->tabellen[$version];
    }

    public function leesZip(string $bestand, string $version): array
    {
        $archive = new ZipArchive;
        if ($archive->open($bestand, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('VILD-bestand kan niet worden geopend.');
        }
        try {
            // Lees alleen DBF-records rechtstreeks uit het archief, geen extractie.
            for ($i = 0; $i < $archive->numFiles; $i++) {
                $stat = $archive->statIndex($i);
                if (! $stat || ! str_ends_with(strtolower($stat['name']), '.dbf') || $stat['size'] > 64 * 1024 * 1024) {
                    continue;
                }
                $stream = $archive->getStreamIndex($i);
                if (! is_resource($stream)) {
                    continue;
                }
                try {
                    $table = $this->leesDbf($stream, $version);
                    if ($table !== []) {
                        return $table;
                    }
                } finally {
                    fclose($stream);
                }
            }
            throw new RuntimeException('Geen VILD-locatietabel met de juiste versie gevonden.');
        } finally {
            $archive->close();
        }
    }

    /** dBase4: vaste veldbreedtes, locatienummer 0 bevat de tabelversie. */
    private function leesDbf($stream, string $version): array
    {
        $header = $this->leesBytes($stream, 32);
        $count = unpack('V', substr($header, 4, 4))[1];
        $headerSize = unpack('v', substr($header, 8, 2))[1];
        $rowSize = unpack('v', substr($header, 10, 2))[1];
        if ($count < 1 || $count > 70000 || $headerSize < 33 || $headerSize > 8192
            || $rowSize < 2 || $rowSize > 8192 || $count * $rowSize > 64 * 1024 * 1024) {
            return [];
        }
        $descriptors = $this->leesBytes($stream, $headerSize - 32);
        $fields = [];
        $offset = 1; // verwijderingsmarkering
        for ($position = 0; $position + 32 <= strlen($descriptors) && $descriptors[$position] !== "\x0d"; $position += 32) {
            $field = substr($descriptors, $position, 32);
            $name = strtoupper(rtrim(substr($field, 0, 11), "\0 "));
            $length = ord($field[16]);
            if ($length === 0 || $offset + $length > $rowSize) {
                return [];
            }
            $fields[$name] = [$offset, $length];
            $offset += $length;
        }
        foreach (['LOC_NR', 'ROADNUMBER', 'ROADNAME', 'FIRST_NAME', 'SECND_NAME', 'LIN_REF'] as $required) {
            if (! isset($fields[$required])) {
                return [];
            }
        }
        $table = [];
        $versionFound = false;
        for ($i = 0; $i < $count; $i++) {
            $record = $this->leesBytes($stream, $rowSize);
            if ($record[0] !== ' ') {
                continue;
            }
            $read = function (string $field) use ($fields, $record): string {
                [$offset, $length] = $fields[$field];
                $value = trim(substr($record, $offset, $length), " \0");
                return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
            };
            $code = $read('LOC_NR');
            if (! ctype_digit($code) || (int) $code > 65535) {
                continue;
            }
            $id = (int) $code;
            if ($id === 0) {
                $versionFound = strtoupper($read('FIRST_NAME')) === $version;
                if (! $versionFound) {
                    return [];
                }
                continue;
            }
            $table[$id] = [
                $read('ROADNUMBER'), $read('ROADNAME'), $read('FIRST_NAME'),
                $read('SECND_NAME'), (int) $read('LIN_REF'),
            ];
        }

        return $versionFound ? $table : [];
    }

    private function leesBytes($stream, int $length): string
    {
        $data = '';
        while (strlen($data) < $length) {
            $chunk = fread($stream, $length - strlen($data));
            if ($chunk === false || $chunk === '') {
                throw new RuntimeException('Onvolledig VILD DBF-bestand.');
            }
            $data .= $chunk;
        }
        return $data;
    }
}

