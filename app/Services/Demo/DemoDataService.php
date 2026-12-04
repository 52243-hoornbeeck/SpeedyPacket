<?php

namespace App\Services\Demo;

use App\Models\Region;
use App\Models\Shipment;
use App\Models\ShipmentScan;
use App\Models\User;
use App\Models\Verkeersimport;
use App\Models\Wegafsluiting;
use App\Services\Shipments\ShipmentWorkflow;
use App\Services\Shipments\TrackingCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DemoDataService
{
    public function __construct(private ShipmentWorkflow $workflow, private TrackingCode $tracking) {}

    public function maak(): array
    {
        if (! app()->environment('local', 'testing') || (app()->environment('local') && config('mail.default') !== 'log')) {
            throw new RuntimeException('Demodata mag alleen in de lokale testomgeving met de logmailer worden aangemaakt.');
        }

        return DB::transaction(function (): array {
            $region = Region::find('UT');
            if (! $region) {
                throw new RuntimeException('Het voorbeeldrayon Utrecht ontbreekt.');
            }
            $nieuweAccounts = [];
            $accounts = [];
            foreach ([
                'sender' => ['Voorbeeld verzender', 'demo-verzender@speedypackage.test', 'klant', null],
                'recipient' => ['Voorbeeld ontvanger', 'demo-ontvanger@speedypackage.test', 'klant', null],
                'depot' => ['Voorbeeld distributie', 'demo-depot@speedypackage.test', 'distributie', null],
                'courier' => ['Voorbeeld chauffeur', 'demo-chauffeur@speedypackage.test', 'koerier', 'UT'],
            ] as $key => [$name, $email, $role, $rayon]) {
                $user = User::where('email', $email)->first();
                if ($user) {
                    if (! $user->hasRole($role) || ! $user->hasVerifiedEmail() || $user->courier_region_code !== $rayon) {
                        throw new RuntimeException('Een bestaand demoaccount is gewijzigd. Gebruik een passend testaccount; er worden geen accounts overschreven.');
                    }
                } else {
                    $password = bin2hex(random_bytes(16));
                    $user = new User(['name' => $name, 'email' => $email, 'password' => Hash::make($password)]);
                    $user->forceFill(['account_role' => $role, 'courier_region_code' => $rayon, 'is_active' => true, 'email_verified_at' => now()])->save();
                    $nieuweAccounts[] = ['email' => $email, 'password' => $password];
                }
                $accounts[$key] = $user;
            }

            // De demo bevat meerdere herkenbare situaties; er worden geen
            // bestaande zendingen gewijzigd of echte ontvangers benaderd.
            $cases = [
                ['01', 'klaar_voor_ophalen', false, true, []],
                ['02', 'onderweg_ontvanger', true, false, []],
                ['03', 'onderweg_ontvanger', false, true, []],
                ['04', 'onderweg_ontvanger', false, false, [['niet_thuis', 'courier', 'DEMO: ontvanger niet thuis', null]]],
                ['05', 'binnengekomen', false, false, [
                    ['beschadigd', 'depot', 'DEMO: fictieve schade', null],
                    ['retour_aangemeld', 'depot', 'DEMO: retour wegens schade', null],
                    ['retour_distributie', 'depot', 'DEMO: retourtransport', null],
                    ['retour_ontvangen', 'depot', 'DEMO: retour ontvangen', null],
                ]],
                ['06', 'gesorteerd', false, false, []],
                ['07', 'onderweg_ontvanger', false, false, [['afgeleverd', 'courier', 'DEMO: andere afgesproken testlocatie', 'andere_locatie']]],
                ['08', 'onderweg_ontvanger', false, false, [
                    ['niet_thuis', 'courier', 'DEMO: ontvanger afwezig', null],
                    ['afgeleverd_buren', 'courier', 'DEMO: fictief buuradres', null],
                ]],
            ];

            $normal = [
                ['wordt_ingepakt', 'sender'], ['klaar_voor_ophalen', 'sender'],
                ['opgehaald', 'courier'], ['binnengekomen', 'depot'],
                ['dc_geregistreerd', 'depot'], ['gesorteerd', 'depot'],
                ['klaar_voor_transport', 'depot'], ['onderweg_provincie', 'depot'],
                ['bij_provincie', 'depot'], ['regionaal_gesorteerd', 'depot'],
                ['klaar_voor_bezorging', 'depot'], ['met_koerier', 'courier'],
                ['onderweg_ontvanger', 'courier'],
            ];
            $created = 0;
            foreach ($cases as [$id, $target, $letterbox, $signature, $extras]) {
                $demoKey = 'examen-p09-'.$id;
                if (Shipment::where('demo_key', $demoKey)->exists()) {
                    continue;
                }

                $shipment = new Shipment([
                    'sender_name' => 'DEMO Verzender', 'sender_street' => 'Fictieve teststraat',
                    'sender_house_number' => 1, 'sender_postcode' => '3511AA', 'sender_city' => 'Utrecht',
                    'recipient_name' => 'DEMO Ontvanger '.$id, 'recipient_email' => $accounts['recipient']->email,
                    'recipient_street' => 'Fictieve demonstratielaan', 'recipient_house_number' => (int) $id,
                    'recipient_postcode' => '3511AA', 'recipient_city' => 'Utrecht',
                    'weight_grams' => $letterbox ? 150 : 850, 'length_cm' => 25, 'width_cm' => 15,
                    'height_cm' => $letterbox ? 2 : 12, 'package_type' => $letterbox ? 'envelop' : 'doos',
                    'is_letterbox' => $letterbox, 'signature_required' => $signature,
                ]);
                $shipment->forceFill([
                    'sender_id' => $accounts['sender']->id, 'recipient_id' => $accounts['recipient']->id,
                    'courier_id' => $accounts['courier']->id, 'recipient_region_code' => $region->code,
                    'region_resolution' => 'handmatig', 'tracking_code' => $this->tracking->generate(),
                    'demo_key' => $demoKey,
                ])->save();
                ShipmentScan::create([
                    'shipment_id' => $shipment->id, 'status_code' => 'aangemeld',
                    'actor_id' => $accounts['sender']->id, 'entry_method' => 'web', 'location_label' => 'DEMO · digitaal aangemeld',
                    'details' => 'Fictieve testzending; geen echt klantadres.', 'occurred_at' => now(),
                ]);

                foreach ($normal as [$operation, $actor]) {
                    $this->workflow->record($accounts[$actor], $shipment->tracking_code, $operation, 'handmatig', 'DEMO · testlocatie', null);
                    if ($operation === $target) {
                        break;
                    }
                }
                foreach ($extras as [$operation, $actor, $details, $locatieSoort]) {
                    $this->workflow->record($accounts[$actor], $shipment->tracking_code, $operation, 'handmatig', 'DEMO · testlocatie', $details, $locatieSoort);
                }
                $created++;
            }

            // De fictieve meldingen staan los van de openbare NDW-feed.
            // Twaalf meldingen op dezelfde voorbeeldweg maken ook de
            // volledigheid van het overzicht zichtbaar (geen limiet van tien).
            $roads = [...array_fill(0, 12, 'A12'), 'N230', 'N230', 'A27'];
            $import = Verkeersimport::create(['source' => 'demo', 'imported_at' => now(), 'record_count' => count($roads)]);
            foreach ($roads as $i => $road) {
                Wegafsluiting::updateOrCreate([
                    'source' => 'demo', 'source_key' => hash('sha256', 'p09-weg-'.$i),
                ], [
                    'import_id' => $import->id, 'region_code' => 'UT', 'road_name' => $road,
                    'road_key' => Wegafsluiting::wegSleutel($road),
                    'location_label' => 'DEMO · fictieve teststop '.($i + 1),
                    'description' => 'Fictieve wegafsluiting voor demonstratie. Dit is geen actuele verkeersmelding.',
                    'starts_at' => now()->subHour(), 'ends_at' => now()->addDays(7), 'is_current' => true,
                ]);
            }

            return [
                'accounts' => $nieuweAccounts, 'created' => $created,
                'packets' => Shipment::whereNotNull('demo_key')->count(),
                'closures' => count($roads),
            ];
        }, 3);
    }
}
