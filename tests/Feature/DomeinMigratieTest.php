<?php

namespace Tests\Feature;

use App\Models\Shipment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\StageTwoSchema;
use Tests\TestCase;

class DomeinMigratieTest extends TestCase
{
    public function test_bestaande_pakketten_en_statusgeschiedenis_blijven_behouden(): void
    {
        StageTwoSchema::create(false);
        $userId = DB::table('users')->insertGetId([
            'name' => 'Fictieve gebruiker', 'email' => 'oud@example.test', 'password' => 'fixture-only',
        ]);
        $pakketId = DB::table('shipments')->insertGetId([
            'tracking_code' => '1234567890ABCDEF', 'sender_id' => $userId,
            'recipient_region_code' => 'UT', 'sender_name' => 'Test', 'sender_street' => 'Teststraat',
            'sender_house_number' => 1, 'sender_postcode' => '1234AB', 'sender_city' => 'Test',
            'recipient_name' => 'Test ontvanger', 'recipient_email' => 'ontvanger@example.test',
            'recipient_street' => 'Testlaan', 'recipient_house_number' => 2,
            'recipient_postcode' => '3511AA', 'recipient_city' => 'Utrecht',
            'tracking_mail_sent_at' => '2026-11-27 12:00:00',
        ]);
        $wijzigingId = DB::table('shipment_events')->insertGetId([
            'shipment_id' => $pakketId, 'status_code' => 'binnengekomen', 'actor_id' => $userId,
            'entry_method' => 'handmatig', 'location_label' => 'Testdepot', 'occurred_at' => '2026-11-27 12:01:00',
        ]);

        $migratie = require database_path('migrations/2026_12_01_000003_align_speedypackage_domain.php');
        $migratie->up();
        $pakket = Shipment::findOrFail($pakketId);
        $uuid = $pakket->pakket_id;
        $this->assertTrue(Str::isUuid($uuid));
        $this->assertSame('1234567890ABCDEF', $pakket->tracking_code);
        $this->assertSame($wijzigingId, $pakket->latestScan->id);
        $this->assertSame('binnengekomen', $pakket->latestScan->status_code);
        $this->assertSame(1, $pakket->notificaties()->count());
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('shipments', 1);
        $this->assertDatabaseCount('shipment_events', 1);
        $migratie->up();
        $this->assertSame($uuid, $pakket->refresh()->pakket_id);
        $this->assertDatabaseCount('notificaties', 1);
        $this->assertDatabaseCount('shipment_statuses', 25);
        $examen = require database_path('migrations/2026_12_02_000004_add_delivery_options_and_route_closures.php');
        $examen->up();
        $this->assertSame($uuid, $pakket->refresh()->pakket_id);
        $this->assertNull($pakket->is_letterbox);
        $this->assertNull($pakket->signature_required);
        $this->assertSame($wijzigingId, $pakket->latestScan->id);
        $this->assertDatabaseCount('shipments', 1);
        $this->assertDatabaseCount('shipment_events', 1);
        $this->assertDatabaseCount('wegafsluitingen', 0);
        $examen->up();
        $this->assertDatabaseCount('shipment_statuses', 25);
    }
}
