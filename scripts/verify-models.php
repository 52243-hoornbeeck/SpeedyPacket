<?php

use App\Models\BillingClient;
use App\Models\BillingExport;
use App\Models\BillingExportItem;
use App\Models\Region;
use App\Models\Shipment;
use App\Models\ShipmentScan;
use App\Models\ShipmentStatus;
use App\Models\TrafficIncident;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

// Deze controle gebruikt uitsluitend SELECT-query's op de bestaande database.
check(Region::count() === 12, 'De tabel regions moet twaalf provincies bevatten.');
check(in_array(ShipmentStatus::count(), [5, 18], true), 'De tabel shipment_statuses moet de statussen van stap 2 of stap 3 bevatten.');

$shipments = Shipment::with(['status', 'latestScan', 'region', 'billingExportItem'])
    ->orderBy('id')
    ->limit(30)
    ->get();

foreach ($shipments as $shipment) {
    $progress = DB::table('shipment_progress')->where('shipment_id', $shipment->id)->first();

    check($shipment->region !== null, 'De zending heeft geen geldig rayon.');
    check($shipment->status?->code === $progress?->status_code, 'De actuele status klopt niet.');
    check($shipment->latestScan?->status_code === $progress?->status_code, 'De laatste scan klopt niet.');

    if ($progress !== null) {
        check($shipment->billingStatus() === $progress->billing_status, 'De facturatiestatus klopt niet.');
    }

    $scan = $shipment->latestScan;
    if ($scan !== null) {
        check($scan->scanned_at?->equalTo($scan->occurred_at) === true, 'De datumalias scanned_at klopt niet.');
        check($scan->shipment->id === $shipment->id, 'De omgekeerde scanrelatie klopt niet.');
    }
}

// De omgekeerde statusrelatie moet dezelfde aantallen geven als de databaseview.
$statuses = ShipmentStatus::withCount(['shipments', 'scans'])->get();
foreach ($statuses as $status) {
    $count = DB::table('shipment_progress')->where('status_code', $status->code)->count();
    check($status->shipments_count === $count, 'De statusrelatie telt onjuiste zendingen.');
    check($status->scans_count === ShipmentScan::where('status_code', $status->code)->count(), 'De scanrelatie telt onjuiste gebeurtenissen.');
}

$regions = Region::withCount(['shipments', 'trafficIncidents'])->get();
foreach ($regions as $region) {
    $count = DB::table('shipments')->where('recipient_region_code', $region->code)->count();
    check($region->shipments_count === $count, 'De rayonrelatie telt onjuiste pakketten.');
}

// Ook zonder actuele verkeersmeldingen kan de gekoppelde query uitgevoerd worden.
TrafficIncident::current()->with('regions')->limit(10)->get();
check((new TrafficIncident(['delay_seconds' => 61]))->delayMinutes() === 2, 'De vertraging moet afgerond worden naar twee minuten.');
check((new TrafficIncident)->delayMinutes() === null, 'Een onbekende vertraging moet null blijven.');

$count = BillingExportItem::with(['shipment', 'export'])->count();
$exportItems = BillingExportItem::with(['shipment', 'export'])->limit(10)->get();
foreach ($exportItems as $item) {
    check($item->shipment?->isDelivered() === true, 'Een exportregel verwijst naar een onbezorgd pakket.');
    check($item->export !== null, 'Een exportregel heeft geen geldige export.');
}
BillingExport::with('items')->limit(10)->get();

$scan = new ShipmentScan(['scanned_at' => now()]);
check(isset($scan->getAttributes()['occurred_at']), 'De datum moet in occurred_at worden opgeslagen.');
check(! array_key_exists('scanned_at', $scan->getAttributes()), 'scanned_at mag geen SQL-kolom worden.');

$normalized = new Shipment([
    'sender_postcode' => '3511 aa',
    'recipient_postcode' => '6711 aa',
    'recipient_email' => '  test@EXAMPLE.test  ',
]);
check($normalized->sender_postcode === '3511AA', 'De verzendpostcode is onjuist genormaliseerd.');
check($normalized->recipient_postcode === '6711AA', 'De ontvangstpostcode is onjuist genormaliseerd.');
check($normalized->recipient_email === 'test@example.test', 'Het e-mailadres is onjuist genormaliseerd.');

printf("Kernmodellen: 12 rayons, %d statussen, %d gecontroleerde zendingen, %d exportregels.\n", ShipmentStatus::count(), $shipments->count(), $count);

// Bij een afzonderlijke ontwikkeltest kan alleen de aanwezige ORM worden gecontroleerd.
if (in_array('--core-only', $_SERVER['argv'], true)) {
    exit(0);
}

check(trait_exists(\Laravel\Fortify\TwoFactorAuthenticatable::class), 'Fortify ontbreekt.');
check(trait_exists(\Laravel\Sanctum\HasApiTokens::class), 'Sanctum ontbreekt.');

User::with(['region', 'sentShipments', 'receivedShipments', 'assignedShipments', 'shipmentScans'])
    ->limit(10)
    ->get();
Region::withCount('couriers')->get();
Shipment::with(['sender', 'recipient', 'courier'])->limit(10)->get();
ShipmentScan::with('user')->limit(10)->get();
BillingClient::with('exports')->limit(10)->get();
BillingExport::with('client')->limit(10)->get();

$testUser = new User([
    'name' => 'Lokale controle',
    'email' => 'TEST@EXAMPLE.test',
    'password' => 'TijdelijkControleWachtwoord123',
    'account_role' => 'beheerder',
]);
check($testUser->email === 'test@example.test', 'De gebruiker heeft een onjuist e-mailformaat.');
check($testUser->account_role === 'klant', 'Een registratie mag de eigen rol niet kunnen verhogen.');
check(Hash::check('TijdelijkControleWachtwoord123', $testUser->password), 'Het wachtwoord is niet correct gehasht.');
check(!$testUser->hasConfirmedTwoFactorAuthentication(), 'Een nieuw account heeft nog geen bevestigde 2FA.');
check(! array_key_exists('password', $testUser->toArray()), 'Een wachtwoordhash mag niet worden geserialiseerd.');

echo "Alle negen modellen en hun databasekoppelingen zijn gecontroleerd.\n";
