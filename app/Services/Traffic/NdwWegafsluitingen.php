<?php

namespace App\Services\Traffic;

use App\Models\Verkeersimport;
use App\Models\Wegafsluiting;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use XMLReader;

class NdwWegafsluitingen
{
    public const URL = 'https://opendata.ndw.nu/tijdelijke_verkeersmaatregelen_afsluitingen.xml.gz';

    public const PLANNING_URL = 'https://opendata.ndw.nu/planningsfeed_wegwerkzaamheden_en_evenementen.xml.gz';

    private const MAX_XML_BYTES = 20 * 1024 * 1024;

    private const MAX_PLANNING_BYTES = 384 * 1024 * 1024;

    // De landelijke planning bevat tienduizenden records. Geef uitsluitend
    // deze verwerking extra tijd, binnen de 300 seconden van het importslot.
    private const PLANNING_TIME_LIMIT = 240;

    private const RETRY_KEY = 'speedy:ndw-retry-until';

    public function __construct(private NdwRecordLezer $lezer) {}

    public function vernieuw(): Verkeersimport
    {
        $lock = Cache::lock('speedy:ndw-import', 300);
        if (! $lock->get()) {
            throw new NdwFeedFout('Er wordt al een verkeersupdate uitgevoerd, of een afgebroken import wordt nog vrijgegeven. Wacht maximaal vijf minuten en probeer opnieuw.');
        }

        try {
            $bytes = $this->download(self::URL, 5 * 1024 * 1024, 15);
            $xml = str_starts_with($bytes, "\x1f\x8b") ? @gzdecode($bytes, self::MAX_XML_BYTES) : $bytes;
            if (! is_string($xml)) {
                throw new RuntimeException('Het verkeersbestand kan niet worden geopend.');
            }
            $parsed = $this->lees($xml);

            // Vervang uitsluitend de huidige NDW-snapshot als de hele import
            // is gelukt. Eerdere gegevens en demomeldingen blijven behouden.
            return DB::transaction(function () use ($parsed): Verkeersimport {
                $import = Verkeersimport::create([
                    'source' => 'ndw',
                    'published_at' => $parsed['published_at'],
                    'imported_at' => now(),
                    'record_count' => count($parsed['records']),
                    'unknown_road_count' => count(array_filter($parsed['records'], fn ($rij) => $rij['road_key'] === null)),
                ]);
                foreach ($parsed['records'] as $record) {
                    $key = $record['source_key'];
                    unset($record['source_key']);
                    Wegafsluiting::updateOrCreate(['source' => 'ndw', 'source_key' => $key], $record + [
                        'import_id' => $import->id,
                        'is_current' => true,
                    ]);
                }
                $this->deactiveerOudeImport($import);

                return $import;
            }, 3);
        } finally {
            $lock->release();
        }
    }

    /**
     * Lokale wegafsluitingen komen vaak in de afzonderlijke planningsfeed
     * voor. Verwerk dit grotere bestand record voor record van schijf.
     */
    public function vernieuwPlanning(?string $lokaalBestand = null): Verkeersimport
    {
        $lock = Cache::lock('speedy:ndw-import', 300);
        if (! $lock->get()) {
            throw new NdwFeedFout('Er wordt al een verkeersupdate uitgevoerd, of een afgebroken import wordt nog vrijgegeven. Wacht maximaal vijf minuten en probeer opnieuw.');
        }
        $xmlBestand = null;
        $vorigeTijdslimiet = (int) ini_get('max_execution_time');
        $tijdslimietVerlengd = false;
        try {
            // De webserver heeft standaard een limiet van 30 seconden.
            // Op Windows telt ook de tijd voor netwerk en database mee.
            // De CLI is normaal onbeperkt; daar veranderen we niets aan.
            if ($vorigeTijdslimiet > 0 && $vorigeTijdslimiet < self::PLANNING_TIME_LIMIT) {
                if (! function_exists('set_time_limit') || ! set_time_limit(self::PLANNING_TIME_LIMIT)) {
                    throw new NdwFeedFout('Deze webserver kan de extra importtijd niet toestaan. Gebruik in CMD: artisan speedy:wegplanning.');
                }
                $tijdslimietVerlengd = true;
            }
            if ($lokaalBestand !== null) {
                // Alleen de lokale Artisan-opdracht geeft een bestand door,
                // zodat hetzelfde officiële bestand offline getest kan worden.
                $pad = realpath($lokaalBestand);
                if ($pad === false || ! is_file($pad) || ! is_readable($pad) || filesize($pad) > 28 * 1024 * 1024) {
                    throw new NdwFeedFout('Kies een gedownload NDW-planningsbestand van maximaal 28 MB (.xml.gz).');
                }
                $bytes = file_get_contents($pad);
                if (! is_string($bytes) || $bytes === '') {
                    throw new NdwFeedFout('Het lokale NDW-planningsbestand kan niet worden gelezen.');
                }
            } else {
                $bytes = $this->download(self::PLANNING_URL, 28 * 1024 * 1024, 75);
            }
            $xmlBestand = $this->naarXmlBestand($bytes);
            unset($bytes);
            return DB::transaction(fn (): Verkeersimport => $this->importeerPlanning($xmlBestand));
        } finally {
            try {
                if ($xmlBestand !== null && is_file($xmlBestand)) {
                    unlink($xmlBestand);
                }
            } finally {
                try {
                    $lock->release();
                } finally {
                    // Alleen deze import krijgt vier minuten; behoud de
                    // oorspronkelijke PHP-tijdslimiet voor de rest van de app.
                    if ($tijdslimietVerlengd) {
                        set_time_limit($vorigeTijdslimiet);
                    }
                }
            }
        }
    }

    private function download(string $url, int $maxBytes, int $timeout): string
    {
        if (($until = $this->wachtTot()) !== null) {
            throw new NdwFeedFout('NDW heeft tijdelijk te veel aanvragen ontvangen (429). Probeer opnieuw na '.$until->timezone('Europe/Amsterdam')->format('d-m H:i').'.');
        }
        // Vaste, gedocumenteerde HTTPS-bronnen. Een route of klantadres
        // wordt nooit aan de verkeersdienst meegestuurd.
        $bundle = resource_path('certs/cacert.pem');
        $ca = ini_get('curl.cainfo') ?: ini_get('openssl.cafile');
        $verify = $ca && is_readable($ca) ? $ca : (is_readable($bundle) ? $bundle : true);
        $options = [
            'verify' => $verify,
            'decode_content' => false,
            'progress' => static function ($total, $downloaded) use ($maxBytes): void {
                if ($total > $maxBytes || $downloaded > $maxBytes) {
                    throw new RuntimeException('De openbare verkeersfeed is te groot.');
                }
            },
        ];
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA') && defined('CURLOPT_SSL_OPTIONS')) {
            $options['curl'] = [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA];
        }
        $response = Http::withOptions($options)->withoutRedirecting()->connectTimeout(6)->timeout($timeout)->get($url);
        if ($response->status() === 429) {
            // Respecteer de door NDW aangegeven wachttijd. Geen automatische
            // retries of uitwijk naar andere servers als de bron ons afremt.
            $retryAfter = trim($response->header('Retry-After'));
            if (ctype_digit($retryAfter)) {
                $seconds = max(60, (int) $retryAfter);
            } else {
                $date = $retryAfter !== '' ? strtotime($retryAfter) : false;
                $seconds = $date === false ? 600 : max(60, $date - now()->timestamp);
            }
            $until = CarbonImmutable::now()->addSeconds($seconds);
            Cache::put(self::RETRY_KEY, $until->timestamp, $until);
            throw new NdwFeedFout('NDW heeft tijdelijk te veel aanvragen ontvangen (429). Probeer opnieuw na '.$until->timezone('Europe/Amsterdam')->format('d-m H:i').'.');
        }
        $bytes = $response->body();
        if (! $response->successful() || $bytes === '' || strlen($bytes) > $maxBytes) {
            throw new NdwFeedFout('De openbare NDW-feed is tijdelijk niet beschikbaar.');
        }

        return $bytes;
    }

    public function wachtTot(): ?CarbonImmutable
    {
        $timestamp = (int) Cache::get(self::RETRY_KEY, 0);

        return $timestamp > now()->timestamp ? CarbonImmutable::createFromTimestampUTC($timestamp) : null;
    }

    public function lees(string $xml): array
    {
        if (strlen($xml) > self::MAX_XML_BYTES || stripos($xml, '<!DOCTYPE') !== false) {
            throw new RuntimeException('Ongeldig of te groot verkeersbestand.');
        }
        $document = new DOMDocument;
        $vorige = libxml_use_internal_errors(true);
        try {
            $valid = $document->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($vorige);
        }
        if (! $valid || $document->doctype !== null) {
            throw new RuntimeException('Het NDW-bestand is geen leesbare XML.');
        }

        $xpath = new DOMXPath($document);
        $published = $this->lezer->tijd($xpath, $document, ['publicationTime']);
        $situations = $xpath->query('//*[local-name()="situationRecord"]');
        if ($situations === false || ($situations->length === 0 && $published === null)) {
            throw new RuntimeException('Het NDW-bericht heeft een onbekende structuur. De vorige import blijft behouden.');
        }

        $records = [];
        foreach ($situations as $record) {
            if ($record instanceof DOMElement) {
                $parentId = $record->parentNode instanceof DOMElement ? $record->parentNode->getAttribute('id') : '';
                $records += $this->lezer->lees($xpath, $record, $parentId);
            }
        }
        if ($situations->length > 0 && $records === []) {
            throw new RuntimeException('De NDW-afsluitingen konden niet betrouwbaar worden gelezen. De vorige import blijft behouden.');
        }

        return ['published_at' => $published, 'records' => array_values($records)];
    }

    private function naarXmlBestand(string $bytes): string
    {
        $xmlBestand = tempnam(sys_get_temp_dir(), 'speedy-ndw-xml-');
        if ($xmlBestand === false) {
            throw new RuntimeException('Tijdelijk verkeersbestand kan niet worden gemaakt.');
        }
        $gzBestand = null;
        $in = false;
        $uit = false;
        try {
            if (! str_starts_with($bytes, "\x1f\x8b")) {
                if (file_put_contents($xmlBestand, $bytes) !== strlen($bytes)) {
                    throw new RuntimeException('Tijdelijk verkeersbestand kan niet worden opgeslagen.');
                }
                return $xmlBestand;
            }

            $gzBestand = tempnam(sys_get_temp_dir(), 'speedy-ndw-gz-');
            if ($gzBestand === false || file_put_contents($gzBestand, $bytes) !== strlen($bytes)) {
                throw new RuntimeException('Het ontvangen verkeersbestand kan niet worden opgeslagen.');
            }
            $in = gzopen($gzBestand, 'rb');
            $uit = fopen($xmlBestand, 'wb');
            if ($in === false || $uit === false) {
                throw new RuntimeException('Het ontvangen verkeersbestand kan niet worden uitgepakt.');
            }
            $totaal = 0;
            while (! gzeof($in)) {
                $chunk = gzread($in, 65536);
                if ($chunk === false || ($chunk === '' && ! gzeof($in))) {
                    throw new RuntimeException('Onleesbaar gecomprimeerd verkeersbestand.');
                }
                $totaal += strlen($chunk);
                if ($totaal > self::MAX_PLANNING_BYTES || fwrite($uit, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException('Het uitgepakte verkeersbestand is te groot of kan niet worden opgeslagen.');
                }
            }
            return $xmlBestand;
        } catch (\Throwable $error) {
            if (is_resource($uit)) {
                fclose($uit);
                $uit = false;
            }
            unlink($xmlBestand);
            throw $error;
        } finally {
            if (is_resource($in)) {
                gzclose($in);
            }
            if (is_resource($uit)) {
                fclose($uit);
            }
            if (is_string($gzBestand) && is_file($gzBestand)) {
                unlink($gzBestand);
            }
        }
    }

    private function importeerPlanning(string $xmlBestand): Verkeersimport
    {
        $reader = new XMLReader;
        $vorige = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (! $reader->open($xmlBestand, null, LIBXML_NONET | LIBXML_COMPACT)) {
                throw new RuntimeException('Onleesbaar NDW-planningsbestand.');
            }

            $import = Verkeersimport::create([
                'source' => 'ndw_planning',
                'published_at' => null,
                'imported_at' => now(),
                'record_count' => 0,
                'unknown_road_count' => 0,
            ]);
            $batch = [];
            $published = null;
            $seen = 0;
            $seenRecords = 0;
            $herkendeMaatregelen = 0;
            $hasNode = $reader->read();
            while ($hasNode) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) {
                    throw new RuntimeException('Ongeldig NDW-planningsbestand.');
                }
                if ($reader->nodeType !== XMLReader::ELEMENT) {
                    $hasNode = $reader->read();
                    continue;
                }
                if ($reader->localName === 'publicationTime' && $published === null) {
                    $published = $this->lezer->leesTijd(trim($reader->readString()));
                } elseif ($reader->localName === 'situation') {
                    $seen++;
                    $doc = new DOMDocument;
                    $situatie = $reader->expand($doc);
                    if (! $situatie instanceof DOMElement) {
                        throw new RuntimeException('Een NDW-planningmelding is onleesbaar.');
                    }
                    $doc->appendChild($situatie);
                    $xpath = new DOMXPath($doc);
                    $seenRecords += $xpath->query('./*[local-name()="situationRecord"]', $situatie)->length;
                    foreach ($this->lezer->leesPlanningSituatie($xpath, $situatie, $herkendeMaatregelen) as $key => $rij) {
                        $batch[$key] = $rij + ['source' => 'ndw_planning', 'import_id' => $import->id, 'is_current' => true];
                        if (count($batch) >= 100) {
                            $this->schrijfBatch($batch);
                            $batch = [];
                        }
                    }
                    // De uitgeklapte situatie is al verwerkt: sla haar
                    // onderliggende XML-nodes over tijdens het streamen.
                    $hasNode = $reader->next();
                    continue;
                }
                $hasNode = $reader->read();
            }
            foreach (libxml_get_errors() as $error) {
                if ($error->level >= LIBXML_ERR_ERROR) {
                    throw new RuntimeException('Het NDW-planningsbestand is onvolledig of onleesbaar.');
                }
            }
            if ($published === null || ($seen > 0 && $seenRecords === 0)) {
                throw new RuntimeException('Onbekende NDW-planningsstructuur.');
            }
            if ($seenRecords > 0 && $herkendeMaatregelen === 0) {
                throw new NdwFeedFout('Geen afsluitingsmaatregelen in de ontvangen planning herkend.');
            }

            $this->schrijfBatch($batch);
            $query = Wegafsluiting::where('source', 'ndw_planning')->where('import_id', $import->id);
            $import->update([
                'published_at' => $published,
                'record_count' => (clone $query)->count(),
                'unknown_road_count' => (clone $query)->whereNull('road_key')->count(),
            ]);
            $this->deactiveerOudeImport($import);

            return $import->refresh();
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($vorige);
        }
    }

    private function schrijfBatch(array $batch): void
    {
        if ($batch === []) {
            return;
        }
        DB::table('wegafsluitingen')->upsert(array_values($batch), ['source', 'source_key'], [
            'record_key', 'region_code', 'road_name', 'road_key', 'road_source',
            'location_label', 'location_text', 'description', 'starts_at', 'ends_at', 'import_id', 'is_current',
        ]);
    }

    private function deactiveerOudeImport(Verkeersimport $import): void
    {
        Wegafsluiting::where('source', $import->source)
            ->where(fn ($query) => $query->whereNull('import_id')->orWhere('import_id', '<>', $import->id))
            ->update(['is_current' => false]);
    }
}
