<?php

namespace App\Services\Shipments;

use App\Models\Region;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class RegionResolver
{
    private const PROVINCES = [
        'PV20' => 'GR', 'PV21' => 'FR', 'PV22' => 'DR', 'PV23' => 'OV',
        'PV24' => 'FL', 'PV25' => 'GE', 'PV26' => 'UT', 'PV27' => 'NH',
        'PV28' => 'ZH', 'PV29' => 'ZE', 'PV30' => 'NB', 'PV31' => 'LI',
    ];

    private const CA_SHA256 = 'f1407d974c5ed87d544bd931a278232e13925177e239fca370619aba63c757b4';

    public function resolve(string $postcode, int $number, ?string $fallbackCode = null, bool $fallbackConfirmed = false): RegionResolution
    {
        $postcode = strtoupper(preg_replace('/\s+/', '', $postcode));
        try {
            // Alleen een daadwerkelijk door PDOK gevonden provincie wordt gecachet, nooit een handmatige keuze.
            $code = Cache::remember('speedy:region:'.$postcode.':'.$number, now()->addDays(7), fn (): string => $this->lookup($postcode, $number));
            return new RegionResolution(Region::findOrFail($code), 'pdok');
        } catch (PostcodeServiceUnavailable) {
            $region = $fallbackCode !== null && $fallbackConfirmed ? Region::find($fallbackCode) : null;
            if (! $region) {
                throw ValidationException::withMessages([
                    'fallback_region_code' => 'PDOK is tijdelijk niet bereikbaar. Open bij de ontvanger de noodprocedure, kies de juiste provincie en bevestig de keuze. Je ingevulde gegevens blijven behouden.',
                ]);
            }
            return new RegionResolution($region, 'handmatig');
        }
    }

    private function lookup(string $postcode, int $number): string
    {
        // Bij een korte storing hoeft een tweede formulierinzending niet opnieuw op een time-out te wachten.
        if (Cache::get('speedy:pdok:unavailable')) {
            throw new PostcodeServiceUnavailable;
        }

        $configuredCa = ini_get('curl.cainfo') ?: ini_get('openssl.cafile');
        $bundledCa = resource_path('certs/cacert.pem');
        $validBundle = is_readable($bundledCa) && hash_file('sha256', $bundledCa) === self::CA_SHA256;
        $ca = $configuredCa && is_readable($configuredCa) ? $configuredCa : ($validBundle ? $bundledCa : true);
        $options = ['verify' => $ca];
        // De gewone Windows-vertrouwensketen blijft eveneens geldig waar libcurl dit ondersteunt.
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA') && defined('CURLOPT_SSL_OPTIONS')) {
            $options['curl'] = [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA];
        }

        try {
            // Verstuur geen naam, straat, e-mailadres of andere klantgegevens naar de openbare adres-API.
            $response = Http::acceptJson()->withOptions($options)->withoutRedirecting()->connectTimeout(4)->timeout(8)->get(
                'https://api.pdok.nl/bzk/locatieserver/search/v3_1/free',
                ['q' => $postcode.' '.$number, 'fq' => 'type:adres', 'rows' => 50, 'fl' => 'postcode,huisnummer,provinciecode'],
            );
        } catch (ConnectionException $error) {
            $code = preg_match('/cURL error (\d+)/i', $error->getMessage(), $match) ? (int) $match[1] : null;
            $this->unavailable('verbinding', $code);
        }
        if (! $response->successful()) {
            $this->unavailable('http', $response->status());
        }
        $docs = $response->json('response.docs');
        if (! is_array($docs)) {
            $this->unavailable('antwoord');
        }

        $matches = collect($docs)->filter(fn ($address) => is_array($address)
                && strtoupper(str_replace(' ', '', (string) ($address['postcode'] ?? ''))) === $postcode
                && (int) ($address['huisnummer'] ?? 0) === $number)
            ->map(fn (array $address) => self::PROVINCES[strtoupper((string) ($address['provinciecode'] ?? ''))] ?? null)
            ->filter()->unique()->values();

        // Een bereikbaar PDOK dat het adres niet herkent, is geen storing: accepteer dan geen onbevestigde gok.
        if ($matches->count() !== 1) {
            throw ValidationException::withMessages(['recipient_postcode' => 'PDOK kon dit adres niet eenduidig vinden. Controleer de postcode en het huisnummer.']);
        }
        return $matches->first();
    }

    private function unavailable(string $kind, ?int $code = null): never
    {
        // Alleen technische foutcategorieën loggen, niet de adresquery.
        Log::warning('PDOK-postcodecontrole niet bereikbaar.', ['type' => $kind, 'code' => $code]);
        Cache::put('speedy:pdok:unavailable', true, now()->addSeconds(30));
        throw new PostcodeServiceUnavailable;
    }
}
