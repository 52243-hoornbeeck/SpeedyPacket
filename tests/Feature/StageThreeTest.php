<?php

namespace Tests\Feature;

use App\Enums\PakketStatus;
use App\Enums\ScanType;
use App\Models\Distributiecentrum;
use App\Models\Pakket;
use App\Models\Gebruiker;
use App\Mail\TrackingNotification;
use App\Models\BillingClient;
use App\Models\Shipment;
use App\Models\ShipmentStatus;
use App\Models\User;
use App\Services\Billing\BillingExportService;
use App\Services\Billing\BillingPush;
use App\Services\Shipments\ShipmentRegistration;
use App\Services\Shipments\ShipmentWorkflow;
use App\Services\Shipments\TrackingCode;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\StageTwoSchema;
use Tests\TestCase;

class StageThreeTest extends TestCase
{
    private const PASSWORD = 'LokaalTestWachtwoord123!';
    private string $pdokMode = 'success';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.qr.signing_secret' => str_repeat('t', 64), 'speedy.billing.mode' => 'pull']);
        StageTwoSchema::create();
        Http::fake(['api.pdok.nl/*' => fn () => match ($this->pdokMode) {
            'outage' => Http::response(['error' => 'Teststoring'], 503),
            'connection' => throw new ConnectionException('cURL error 7: fictieve verbindingsfout'),
            'empty' => Http::response(['response' => ['docs' => []]]),
            default => Http::response(['response' => ['docs' => [['postcode'=>'3511 AA', 'huisnummer'=>12, 'provinciecode'=>'PV26']]]]),
        }]);
        Http::preventStrayRequests();
        Mail::fake();
    }

    private function account(string $role = 'klant', bool $twoFactor = true, bool $verified = true, string $region = 'UT'): User
    {
        $user = new User(['name' => 'Test '.$role, 'email' => $role.'-'.Str::lower(Str::random(10)).'@example.test', 'password' => Hash::make(self::PASSWORD)]);
        $user->forceFill(['account_role' => $role, 'courier_region_code' => $role === 'koerier' ? $region : null, 'email_verified_at' => $verified ? now() : null]);
        if ($twoFactor) {
            $secret = app(TwoFactorAuthenticationProvider::class)->generateSecretKey();
            $user->forceFill(['two_factor_secret' => encrypt($secret), 'two_factor_recovery_codes' => encrypt(json_encode([Str::random(20)])), 'two_factor_confirmed_at' => now()]);
        }
        $user->save();
        return $user;
    }

    private function loginAs(User $user): self
    {
        return $this->actingAs($user)->withSession(['speedy.2fa_user' => $user->id, 'auth.password_confirmed_at' => time()]);
    }

    private function packageData(User $recipient): array
    {
        return [
            'sender_name'=>'Test Verzender','sender_street'=>'Teststraat','sender_house_number'=>1,'sender_addition'=>'','sender_postcode'=>'6711AA','sender_city'=>'Ede',
            'recipient_name'=>'Test Ontvanger','recipient_email'=>$recipient->email,'recipient_street'=>'Testlaan','recipient_house_number'=>12,'recipient_addition'=>'','recipient_postcode'=>'3511 AA','recipient_city'=>'Utrecht',
            'weight_grams'=>1250,'length_cm'=>25,'width_cm'=>20,'height_cm'=>15,'package_type'=>'doos',
            'is_letterbox'=>false,'signature_required'=>false,
        ];
    }

    private function parcel(User $sender, User $recipient, User $courier): Shipment
    {
        $shipment = app(ShipmentRegistration::class)->create($sender, $this->packageData($recipient));
        $shipment->forceFill(['courier_id' => $courier->id])->save();
        return $shipment;
    }

    private function advance(Shipment $shipment, User $sender, User $depot, User $courier): void
    {
        $workflow = app(ShipmentWorkflow::class);
        foreach ([['wordt_ingepakt',$sender],['klaar_voor_ophalen',$sender],['opgehaald',$courier],['binnengekomen',$depot],['gesorteerd',$depot],['onderweg_provincie',$depot],['bij_provincie',$depot],['klaar_voor_bezorging',$depot],['met_koerier',$courier],['onderweg_ontvanger',$courier]] as [$operation,$actor]) {
            $workflow->record($actor,$shipment->tracking_code,$operation,'handmatig','Testlocatie',null);
        }
        $shipment->refresh();
    }

    public function test_home_and_authentication_pages_are_not_the_default_laravel_page(): void
    {
        $this->get('/')->assertOk()->assertSee('Speedy')->assertDontSee('Deploy now');
        $this->get('/login')->assertOk()->assertSee('Inloggen');
        $this->get('/register')->assertOk()->assertSee('Account maken');
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->assertSame(25, ShipmentStatus::count());
    }

    public function test_registration_is_scoped_to_the_customer_and_sends_verification(): void
    {
        $this->post('/register', ['name'=>'Nieuwe klant','email'=>'new@example.test','password'=>self::PASSWORD,'password_confirmation'=>self::PASSWORD,'account_role'=>'beheerder'])->assertRedirect();
        $user = User::where('email','new@example.test')->firstOrFail();
        $this->assertSame('klant', $user->account_role);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->get('/dashboard')->assertRedirect(route('verification.notice'));
        $this->get('/email/verify')->assertOk();
    }

    public function test_first_login_requires_enrollment_and_next_login_requires_a_real_second_factor(): void
    {
        $user = $this->account(twoFactor:false);
        $this->post('/login',['email'=>$user->email,'password'=>self::PASSWORD])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect(route('security.setup'));
        $this->get('/beveiliging')->assertRedirect(route('password.confirm'));
        $this->post('/user/confirm-password',['password'=>self::PASSWORD])->assertRedirect();
        $this->get('/beveiliging')->assertOk()->assertSee('Tweestapsverificatie');
        $this->post('/user/two-factor-authentication')->assertRedirect();
        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $otp = (new Google2FA)->getCurrentOtp(decrypt($user->two_factor_secret));
        $this->post('/user/confirmed-two-factor-authentication',['code'=>$otp])->assertRedirect(route('security.setup'));
        $this->assertTrue($user->refresh()->hasConfirmedTwoFactorAuthentication());
        $this->get('/dashboard')->assertOk();
        $this->delete('/user/two-factor-authentication')->assertForbidden();
        $this->post('/logout')->assertRedirect();
        $this->post('/login',['email'=>$user->email,'password'=>self::PASSWORD])->assertRedirect(route('two-factor.login'));
        $this->get('/two-factor-challenge')->assertOk();
        $recovery = $user->recoveryCodes()[0];
        $this->post('/two-factor-challenge',['recovery_code'=>$recovery])->assertRedirect();
        $this->get('/dashboard')->assertOk();
        $this->assertNotContains($recovery, $user->refresh()->recoveryCodes());
    }

    public function test_register_package_pdf_tracking_mail_and_recipient_access(): void
    {
        $sender=$this->account(); $recipient=$this->account(); $other=$this->account();
        $this->loginAs($sender)->get('/pakketten/nieuw')->assertOk();
        $this->post('/pakketten',$this->packageData($recipient))->assertRedirect();
        $shipment=Shipment::firstOrFail();
        $this->assertSame('UT',$shipment->recipient_region_code);
        $this->assertSame('pdok',$shipment->region_resolution);
        $this->assertSame('aangemeld',$shipment->latestScan->status_code);
        $this->assertSame($recipient->id,$shipment->recipient_id);
        $this->assertSame(16,strlen($shipment->tracking_code));
        $this->assertNotNull($shipment->tracking_mail_sent_at);
        Mail::assertSent(TrackingNotification::class,fn ($mail) => $mail->hasTo($recipient->email));
        $this->get(route('shipments.show',$shipment))->assertOk()->assertSee($shipment->tracking_code);
        $pdf=$this->get(route('shipments.label',$shipment))->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->assertStringStartsWith('%PDF',$pdf->getContent());
        $this->loginAs($recipient)->get(route('shipments.lookup',['code'=>$shipment->tracking_code]))->assertRedirect(route('shipments.show',$shipment));
        $this->get(route('shipments.show',$shipment))->assertOk();
        $this->loginAs($other)->get(route('shipments.show',$shipment))->assertForbidden();
        $this->get('/beheer/gebruikers')->assertForbidden();
    }

    public function test_postcode_outage_requires_a_confirmed_province_and_preserves_the_registration(): void
    {
        $this->pdokMode = 'outage';
        $sender = $this->account();
        $recipient = $this->account();
        $data = $this->packageData($recipient);
        $this->loginAs($sender)->from('/pakketten/nieuw')->post('/pakketten', $data)->assertSessionHasErrors('fallback_region_code');
        $this->assertDatabaseCount('shipments', 0);
        $this->get('/pakketten/nieuw')->assertOk()->assertSee('Postcodecontrole niet bereikbaar?');
        $this->post('/pakketten', $data + ['fallback_region_code' => 'GE'])->assertSessionHasErrors('fallback_region_code');
        $this->assertDatabaseCount('shipments', 0);
        $this->post('/pakketten', $data + ['fallback_region_code' => 'GE', 'fallback_region_confirmed' => '1'])->assertRedirect();
        $shipment = Shipment::firstOrFail();
        $this->assertSame('GE', $shipment->recipient_region_code);
        $this->assertSame('handmatig', $shipment->region_resolution);
        $this->assertStringContainsString('Provincie handmatig bevestigd', $shipment->latestScan->details);
        $this->get(route('shipments.show', $shipment))->assertOk()->assertSee('Provincie handmatig bevestigd');
        $this->get('/pakketten')->assertOk()->assertSee('Provincie controleren');
    }

    public function test_healthy_pdok_has_priority_and_an_unknown_address_cannot_use_the_outage_fallback(): void
    {
        $sender = $this->account();
        $recipient = $this->account();
        $data = $this->packageData($recipient) + ['fallback_region_code' => 'GE', 'fallback_region_confirmed' => '1'];
        $this->loginAs($sender)->post('/pakketten', $data)->assertRedirect();
        $shipment = Shipment::firstOrFail();
        $this->assertSame('UT', $shipment->recipient_region_code);
        $this->assertSame('pdok', $shipment->region_resolution);
        $this->assertNull($shipment->latestScan->details);
        $this->pdokMode = 'empty';
        $data['recipient_postcode'] = '9999ZZ';
        $this->post('/pakketten', $data)->assertSessionHasErrors('recipient_postcode');
        $this->assertDatabaseCount('shipments', 1);
    }

    public function test_a_connection_failure_uses_an_already_verified_postcode_without_guessing(): void
    {
        $sender = $this->account();
        $recipient = $this->account();
        $data = $this->packageData($recipient);
        $this->loginAs($sender)->post('/pakketten', $data)->assertRedirect();
        $this->pdokMode = 'connection';
        $this->post('/pakketten', $data)->assertRedirect();
        $this->assertSame('pdok', Shipment::latest('id')->firstOrFail()->region_resolution);
        $data['recipient_postcode'] = '6711AA';
        $this->post('/pakketten', $data)->assertSessionHasErrors('fallback_region_code');
        $this->assertDatabaseCount('shipments', 2);
        $this->post('/pakketten', $data + ['fallback_region_code'=>'GE','fallback_region_confirmed'=>'1'])->assertRedirect();
        $this->assertSame('handmatig', Shipment::latest('id')->firstOrFail()->region_resolution);
    }

    public function test_full_scan_sequence_duplicates_and_billing_only_after_delivery(): void
    {
        $sender=$this->account(); $recipient=$this->account(); $depot=$this->account('distributie'); $courier=$this->account('koerier');
        $shipment=$this->parcel($sender,$recipient,$courier);
        $exports=app(BillingExportService::class); $workflow=app(ShipmentWorkflow::class);
        $this->assertSame(0,$exports->pending()->count());
        try { $workflow->record($depot,$shipment->tracking_code,'gesorteerd','handmatig','Test',null); $this->fail('Een ongeldige stap werd geaccepteerd.'); } catch(ValidationException) { $this->assertSame(1,$shipment->scans()->count()); }
        $this->advance($shipment,$sender,$depot,$courier);
        $this->assertSame(0,$exports->pending()->count());
        $tracking=app(TrackingCode::class);
        $decoded=$tracking->decode($tracking->payload($shipment->tracking_code),'qr');
        $workflow->record($courier,$decoded,'afgeleverd','qr','Ontvangstadres',null);
        $this->assertTrue($workflow->record($courier,$decoded,'afgeleverd','qr','Ontvangstadres',null)['duplicate']);
        $this->assertSame(12,$shipment->scans()->count());
        $this->assertTrue($shipment->refresh()->isDelivered());
        $this->assertSame(1,$exports->pending()->count());
        $client=BillingClient::create(['name'=>'Test facturatie']);
        $key=(string) Str::uuid();
        $first=$exports->export($client,$key,50); $second=$exports->export($client,$key,50);
        $this->assertSame($first,$second);
        $this->assertCount(1,$first['shipments']);
        $this->assertDatabaseCount('billing_export_items',1);
        $this->assertSame(0,$exports->pending()->count());
        $this->assertSame('geexporteerd',$shipment->refresh()->billingStatus());
    }

    public function test_exceptions_manual_delivery_proof_and_return_pdf(): void
    {
        $sender=$this->account(); $recipient=$this->account(); $depot=$this->account('distributie'); $courier=$this->account('koerier');
        $first=$this->parcel($sender,$recipient,$courier); $second=$this->parcel($sender,$recipient,$courier);
        $this->advance($first,$sender,$depot,$courier); $this->advance($second,$sender,$depot,$courier);
        $workflow=app(ShipmentWorkflow::class);
        $workflow->record($courier,$first->tracking_code,'niet_thuis','handmatig','Testadres','Geen gehoor');
        $workflow->record($courier,$first->tracking_code,'afgeleverd_buren','handmatig','Buren','Afgegeven bij buren volgens instructie');
        $workflow->record($courier,$second->tracking_code,'beschadigd','handmatig','Testadres','Verpakking beschadigd');
        $workflow->record($courier,$second->tracking_code,'niet_leverbaar','handmatig','Testadres','Niet veilig te leveren');
        $workflow->record($courier,$second->tracking_code,'retour_distributie','handmatig','Depot','Retour geregistreerd');
        $this->assertTrue($first->refresh()->isDelivered());
        $this->assertFalse($second->refresh()->isDelivered());
        $exports=app(BillingExportService::class);
        $this->assertSame(1,$exports->pending()->count());
        $client=BillingClient::create(['name'=>'Facturatie buur']);
        $exports->export($client,(string) Str::uuid(),10);
        $this->assertDatabaseHas('billing_export_items',['shipment_id'=>$first->id,'required_status'=>'afgeleverd_buren']);
        $this->assertDatabaseMissing('billing_export_items',['shipment_id'=>$second->id]);
        $this->loginAs($sender)->get(route('shipments.return',$second))->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->get(route('shipments.return',$first))->assertStatus(422);
    }

    public function test_roles_sorting_driver_dashboard_and_management(): void
    {
        $depot=$this->account('distributie'); $courier=$this->account('koerier'); $admin=$this->account('beheerder'); $customer=$this->account();
        $this->loginAs($depot)->get('/sorteren')->assertOk()->assertSee('Utrecht');
        $this->get('/scan')->assertOk()->assertSee('Live camera openen')->assertSee('Maak een QR-foto')->assertSee('Kies QR-afbeelding')->assertSee('qr-scanner.js', false);
        $this->get('/beheer/gebruikers')->assertForbidden();
        $this->loginAs($courier)->get('/dashboard')->assertOk()->assertSee('Verkeersinformatie');
        $this->get('/pakketten/nieuw')->assertForbidden();
        $this->loginAs($admin)->get('/beheer/gebruikers')->assertOk();
        $this->get('/dashboard')->assertOk()->assertSee('ICT-beheer');
        $this->get('/pakketten')->assertForbidden();
        $this->loginAs($customer)->get('/sorteren')->assertForbidden();
    }

    public function test_billing_api_uses_a_restricted_client_token_and_push_requires_acknowledgement(): void
    {
        $this->postJson('/api/facturatie/exports',['request_key'=>(string) Str::uuid()])->assertUnauthorized();
        $client=BillingClient::create(['name'=>'API-client']);
        $token=$client->createToken('test')->plainTextToken;
        $this->withToken($token)->postJson('/api/facturatie/exports',['request_key'=>(string) Str::uuid()])->assertOk()->assertJsonCount(0,'shipments');
        $sender=$this->account(); $recipient=$this->account(); $depot=$this->account('distributie'); $courier=$this->account('koerier');
        $shipment=$this->parcel($sender,$recipient,$courier);
        $this->advance($shipment,$sender,$depot,$courier);
        app(ShipmentWorkflow::class)->record($courier,$shipment->tracking_code,'afgeleverd','handmatig','Testadres',null);
        config(['speedy.billing.mode'=>'push','speedy.billing.push_url'=>'https://billing.example.test/delivery','speedy.billing.push_token'=>'test-token','speedy.billing.push_client_id'=>$client->id]);
        $attempt = 0;
        Http::fake(['billing.example.test/*'=>function ($request) use (&$attempt) {
            return ++$attempt === 1
                ? Http::response(['accepted'=>false],200)
                : Http::response(['accepted'=>true,'request_key'=>$request['request_key']]);
        }]);
        $this->assertSame(0,app(BillingPush::class)->dispatch());
        $this->assertDatabaseMissing('billing_export_items',['shipment_id'=>$shipment->id]);
        $this->assertSame(1,app(BillingPush::class)->dispatch());
        $this->assertDatabaseHas('billing_export_items',['shipment_id'=>$shipment->id]);
    }

    public function test_all_erd_checkpoints_domain_models_and_automatic_billing_statuses(): void
    {
        $sender = $this->account();
        $recipient = $this->account();
        $depot = $this->account('distributie');
        $courier = $this->account('koerier');
        $pakket = $this->parcel($sender, $recipient, $courier);
        $workflow = app(ShipmentWorkflow::class);
        $this->assertInstanceOf(Pakket::class, $pakket);
        $this->assertInstanceOf(Gebruiker::class, $sender);
        $this->assertTrue(Str::isUuid($pakket->pakket_id));
        $this->assertTrue(Str::isUuid($sender->gebruiker_id));
        $this->assertTrue(Str::isUuid($pakket->verzendAdres()->adresId));
        $this->assertNotSame($pakket->verzendAdres()->adresId, $pakket->afleverAdres()->adresId);
        $this->assertSame(1.25, $pakket->gewichtKg());
        $this->assertSame('Utrecht', $pakket->sorteerlaan->provincie());
        $this->assertInstanceOf(Distributiecentrum::class, $pakket->sorteerlaan->distributiecentrum);
        $this->assertSame(1, $pakket->notificaties()->count());
        $this->assertTrue(Str::isUuid($pakket->verzendlabel()->labelId));
        $this->assertCount(13, PakketStatus::hoofdstappen());
        $this->assertCount(25, PakketStatus::cases());

        $page = $this->loginAs($sender)->get(route('shipments.show', $pakket))->assertOk()
            ->assertSee('De 13 stappen van je pakket')->assertSee('speedypackage-logo.svg', false);
        foreach (PakketStatus::hoofdstappen() as $stap) {
            $page->assertSee($stap->label());
        }
        $scanPage = $this->get(route('scans.index', ['code' => $pakket->tracking_code]))->assertOk();
        $this->assertStatusMenu($scanPage, ['wordt_ingepakt']);
        $this->assertArrayNotHasKey('factureerbaar', ShipmentWorkflow::operationsFor($depot));
        $this->assertArrayNotHasKey('gefactureerd', ShipmentWorkflow::operationsFor($depot));

        $stappen = [
            ['wordt_ingepakt', $sender], ['klaar_voor_ophalen', $sender],
            ['opgehaald', $courier], ['binnengekomen', $depot],
            ['dc_geregistreerd', $depot], ['gesorteerd', $depot],
            ['klaar_voor_transport', $depot], ['onderweg_provincie', $depot],
            ['bij_provincie', $depot], ['regionaal_gesorteerd', $depot],
            ['klaar_voor_bezorging', $depot], ['met_koerier', $courier],
            ['onderweg_ontvanger', $courier], ['afgeleverd', $courier],
        ];
        foreach ($stappen as [$handeling, $actor]) {
            $pakket->refresh();
            $beschikbaar = $workflow->available($actor, $pakket);
            $this->assertArrayHasKey($handeling, $beschikbaar);
            $this->assertStatusMenu(
                $this->loginAs($actor)->get(route('scans.index', ['code' => $pakket->tracking_code, 'operation' => $handeling]))->assertOk(),
                array_keys($beschikbaar),
            );
            $resultaat = $workflow->record($actor, $pakket->tracking_code, $handeling, 'handmatig', 'Testlocatie', null);
            $this->assertFalse($resultaat['duplicate']);
        }
        $pakket->refresh();
        $this->assertSame(15, $pakket->statusWijzigingen()->count());
        $this->assertCount(14, $pakket->scanRegistraties());
        $this->assertSame(ScanType::TRACK_TRACE, $pakket->scanRegistraties()->last()->scanType);
        $this->assertCount(1, $pakket->bezorgPogingen());
        $this->assertSame(PakketStatus::AFGELEVERD, $pakket->transportStatus());
        $this->assertSame(PakketStatus::FACTUREERBAAR, $pakket->huidigeStatus());
        $this->assertSame(1, Shipment::metStatus(PakketStatus::FACTUREERBAAR)->count());
        $this->assertSame(0, Shipment::metStatus(PakketStatus::GEFACTUREERD)->count());
        $factuurId = $pakket->facturatie()->factuurId;
        $client = BillingClient::create(['name' => 'Bevestigingstest']);
        $key = (string) Str::uuid();
        $exports = app(BillingExportService::class);
        $exports->export($client, $key, 10);
        $this->assertSame(PakketStatus::FACTUREERBAAR, $pakket->refresh()->huidigeStatus());
        $this->assertSame($factuurId, $pakket->facturatie()->factuurId);
        $this->assertTrue($pakket->facturatie()->geexporteerd);
        $this->assertSame(1, $exports->bevestigFacturen($client, $key, [$pakket->tracking_code]));
        $this->assertSame(PakketStatus::GEFACTUREERD, $pakket->refresh()->huidigeStatus());
        $this->assertSame(PakketStatus::AFGELEVERD, $pakket->transportStatus());
        $this->assertSame(15, $pakket->statusWijzigingen()->count());
        $this->assertSame(1, Shipment::metStatus(PakketStatus::GEFACTUREERD)->count());
        $this->assertSame(0, Shipment::metStatus(PakketStatus::FACTUREERBAAR)->count());
        $this->loginAs($sender)->get('/pakketten?status=gefactureerd')->assertOk()->assertSee($pakket->tracking_code)->assertSee('Pakket gefactureerd');
        $this->get(route('shipments.show', $pakket))->assertOk()->assertSee('Pakket gefactureerd');
    }

    /** Alleen werkelijk beschikbare vervolgstappen horen in het scanmenu. */
    private function assertStatusMenu(\Illuminate\Testing\TestResponse $response, array $toegestaan): void
    {
        $document = new \DOMDocument();
        $vorigeInstelling = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($vorigeInstelling);
        }
        $xpath = new \DOMXPath($document);
        $opties = $xpath->query('//select[@id="scan-operation"]//option[@value!=""]');
        $this->assertSame(count($toegestaan), $opties->length);
        $codes = [];
        foreach ($opties as $optie) {
            $code = $optie->getAttribute('value');
            $codes[] = $code;
            $this->assertStringContainsString(PakketStatus::from($code)->label(), $optie->textContent);
            $this->assertContains($code, $toegestaan);
            $this->assertFalse($optie->hasAttribute('disabled'), $code);
        }
        $this->assertEqualsCanonicalizing($toegestaan, $codes);
        if ($toegestaan === []) {
            $this->assertSame(0, $xpath->query('//select[@id="scan-operation"]')->length);
        }
    }

    public function testStatusMenuToontAlleenGeldigeVervolgstappenPerRol(): void
    {
        $sender = $this->account();
        $recipient = $this->account();
        $depot = $this->account('distributie');
        $courier = $this->account('koerier');
        $pakket = $this->parcel($sender, $recipient, $courier);
        $workflow = app(ShipmentWorkflow::class);

        $scanPage = $this->loginAs($sender)
            ->get(route('scans.index', ['code' => $pakket->tracking_code, 'operation' => 'klaar_voor_ophalen']))
            ->assertOk();
        $this->assertStatusMenu($scanPage, ['wordt_ingepakt']);

        $scanPage = $this->loginAs($depot)->get(route('scans.index'))->assertOk();
        $this->assertStatusMenu($scanPage, []);
        $scanPage->assertSee('Pakket controleren');
        $scanPage = $this->get(route('scans.index', ['code' => $pakket->tracking_code]))->assertOk();
        $this->assertStatusMenu($scanPage, ['wordt_ingepakt', 'beschadigd']);

        $workflow->record($sender, $pakket->tracking_code, 'wordt_ingepakt', 'handmatig', 'Testlocatie', null);
        $workflow->record($sender, $pakket->tracking_code, 'klaar_voor_ophalen', 'handmatig', 'Testlocatie', null);
        $scanPage = $this->loginAs($courier)->get(route('scans.index', [
            'code' => $pakket->tracking_code, 'operation' => 'opgehaald',
        ]))->assertOk();
        $this->assertStatusMenu($scanPage, ['opgehaald', 'beschadigd']);
    }

public function testPakketfiltersWerkenBinnenDeEigenRechtenEnHuidigeStatus(): void
    {
        $sender = $this->account();
        $recipient = $this->account();
        $other = $this->account();
        $otherRecipient = $this->account();
        $courier = $this->account('koerier');
        $otherCourier = $this->account('koerier');
        $depot = $this->account('distributie');
        $workflow = app(ShipmentWorkflow::class);
        $mine = $this->parcel($sender, $recipient, $courier);
        $mine->forceFill(['recipient_name' => "Zoeknaam O'Neil", 'recipient_postcode' => '3511AA', 'package_type' => 'envelop', 'is_letterbox' => true])->save();
        $waiting = $this->parcel($sender, $recipient, $otherCourier);
        $received = $this->parcel($other, $sender, $otherCourier);
        $received->forceFill(['recipient_id' => null])->save();
        $hidden = $this->parcel($other, $otherRecipient, $otherCourier);
        $hidden->forceFill(['recipient_name' => "Zoeknaam O'Neil"])->save();

        $workflow->record($sender, $mine->tracking_code, 'wordt_ingepakt', 'handmatig', 'Testlocatie', null);
        $workflow->record($sender, $mine->tracking_code, 'klaar_voor_ophalen', 'handmatig', 'Testlocatie', null);
        $workflow->record($other, $hidden->tracking_code, 'wordt_ingepakt', 'handmatig', 'Testlocatie', null);

        $this->loginAs($sender)->get(route('shipments.index', ['zoek' => "O'Neil"]))
            ->assertOk()->assertSee($mine->tracking_code)->assertDontSee($hidden->tracking_code)
            ->assertDontSee($waiting->tracking_code)->assertDontSee($received->tracking_code);
        $this->get(route('shipments.index', ['code' => substr($mine->tracking_code, 0, 10)]))
            ->assertOk()->assertSee($mine->tracking_code)->assertDontSee($waiting->tracking_code);
        $this->get(route('shipments.index', ['zoek' => '3511 AA', 'pakkettype' => 'envelop', 'bezorgoptie' => 'brievenbus']))
            ->assertOk()->assertSee($mine->tracking_code)->assertDontSee($waiting->tracking_code);
        $page = $this->get(route('shipments.index', ['richting' => 'verzonden', 'status' => 'klaar_voor_ophalen']))
            ->assertOk()->assertSee($mine->tracking_code)->assertDontSee($waiting->tracking_code)
            ->assertDontSee($received->tracking_code);
        $document = new \DOMDocument;
        $previousLibxml = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">'.$page->getContent(), LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousLibxml);
        }
        $xpath = new \DOMXPath($document);
        $this->assertSame(0, $xpath->query('//select[@name="status"]//option[@value="wordt_ingepakt"]')->length);
        $this->assertSame(1, $xpath->query('//select[@name="handeling"]//option[@value="wordt_ingepakt"]')->length);
        $this->assertSame(0, $xpath->query('//select[@name="handeling"]//option[@value="afgeleverd"]')->length);
        $this->get(route('shipments.index', ['status' => 'wordt_ingepakt']))
            ->assertOk()->assertSee('Geen pakketten gevonden')->assertDontSee($mine->tracking_code)->assertDontSee($hidden->tracking_code);
        $this->get(route('shipments.index', ['richting' => 'ontvangen']))
            ->assertOk()->assertSee($received->tracking_code)->assertDontSee($mine->tracking_code);
        $this->get(route('shipments.index', ['actie' => 1]))
            ->assertOk()->assertSee($waiting->tracking_code)->assertDontSee($mine->tracking_code)->assertDontSee($received->tracking_code);
        $this->loginAs($courier)->get(route('shipments.index', ['actie' => 1, 'region' => 'UT']))
            ->assertOk()->assertSee($mine->tracking_code)->assertDontSee($waiting->tracking_code)->assertDontSee($hidden->tracking_code);
        $this->get(route('shipments.index', ['region' => 'GE']))
            ->assertOk()->assertSee('Geen pakketten gevonden')->assertDontSee($mine->tracking_code);
        $this->loginAs($depot)->get(route('shipments.index', ['zoek' => 'Zoeknaam']))
            ->assertOk()->assertSee($mine->tracking_code)->assertSee($hidden->tracking_code);

        // De werkvoorraad gebruikt exact dezelfde regels als het scanmenu.
        foreach ([$sender, $recipient, $courier, $otherCourier, $depot] as $actor) {
            $expected = Shipment::query()->visibleTo($actor)->with(['latestScan', 'scans', 'courier'])->get()
                ->filter(fn (Shipment $pakket) => $workflow->available($actor, $pakket) !== [])->pluck('id')->all();
            $found = $workflow->metBeschikbareHandelingen(Shipment::query(), $actor)->pluck('id')->all();
            $this->assertEqualsCanonicalizing($expected, $found, $actor->account_role);
        }
    }

    public function testScannenKiestEerstEenPakketEnBehoudtDeGecontroleerdeQrCode(): void
    {
        $sender = $this->account();
        $recipient = $this->account();
        $courier = $this->account('koerier');
        $other = $this->account();
        $pakket = $this->parcel($sender, $recipient, $courier);
        $payload = app(TrackingCode::class)->payload($pakket->tracking_code);

        $page = $this->loginAs($sender)->get(route('scans.index'))->assertOk()->assertSee('Pakket controleren');
        $this->assertStatusMenu($page, []);
        $this->post(route('scans.select'), ['code' => 'SP1:invalid', 'method' => 'qr'])->assertSessionHasErrors('code');
        $selected = $this->post(route('scans.select'), ['code' => $payload, 'method' => 'qr', 'operation' => 'afgeleverd']);
        $selected->assertRedirect(route('scans.index', ['code' => $pakket->tracking_code]));
        $page = $this->get(route('scans.index', ['code' => $pakket->tracking_code]))
            ->assertOk()->assertSee('QR-code gecontroleerd')->assertSee('name="method" value="qr"', false)->assertSee($payload, false);
        $this->assertStatusMenu($page, ['wordt_ingepakt']);

        $scan = ['code' => $payload, 'method' => 'qr', 'location' => 'Testlocatie'];
        $this->post(route('scans.store'), $scan + ['operation' => 'klaar_voor_ophalen'])->assertSessionHasErrors('operation');
        $this->assertSame('aangemeld', $pakket->refresh()->latestScan->status_code);
        $this->post(route('scans.store'), $scan + ['operation' => 'wordt_ingepakt'])
            ->assertRedirect(route('shipments.show', $pakket))->assertSessionMissing('speedy.scan_selection');
        $this->assertSame('wordt_ingepakt', $pakket->refresh()->latestScan->status_code);
        $this->assertSame('qr', $pakket->latestScan->entry_method);

        foreach ([$recipient, $other] as $actor) {
            $page = $this->loginAs($actor)->get(route('scans.index', ['code' => $pakket->tracking_code]))
                ->assertOk()->assertSee('Pakket niet gevonden of niet beschikbaar')->assertDontSee('Geselecteerd pakket');
            $this->assertStatusMenu($page, []);
            $this->post(route('scans.select'), ['code' => $pakket->tracking_code, 'method' => 'handmatig'])->assertSessionHasErrors('code');
        }
    }


public function testRolvervolgEnFilterAfleverenWerkenOokBijEenOudPakketZonderChauffeur(): void
    {
        $sender = $this->account();
        $recipient = $this->account();
        $depot = $this->account('distributie');
        $courier = $this->account('koerier');
        $newCourier = $this->account('koerier');
        $wrongRegion = $this->account('koerier', region: 'GE');
        $pakket = $this->parcel($sender, $recipient, $courier);
        $workflow = app(ShipmentWorkflow::class);

        foreach ([['wordt_ingepakt', $sender], ['klaar_voor_ophalen', $sender], ['opgehaald', $courier]] as [$handeling, $actor]) {
            $workflow->record($actor, $pakket->tracking_code, $handeling, 'handmatig', 'Testlocatie', null);
        }

        // De chauffeur heeft opgehaald; binnenkomst is nu een distributietaak.
        $this->loginAs($courier);
        $page = $this->get(route('scans.index', ['code' => $pakket->tracking_code]))
            ->assertOk()->assertSee('Aangekomen bij distributiecentrum')->assertSee('Uitvoerder: Distributiemedewerker');
        $this->assertStatusMenu($page, ['beschadigd', 'niet_leverbaar']);
        $this->get(route('shipments.index', ['handeling' => 'afgeleverd']))
            ->assertOk()->assertSee('Onderweg naar ontvanger')->assertSee('Geen pakketten gevonden')->assertDontSee($pakket->tracking_code);
        $this->loginAs($depot);
        $page = $this->get(route('scans.index', ['code' => $pakket->tracking_code]))->assertOk();
        $this->assertStatusMenu($page, ['binnengekomen', 'beschadigd', 'niet_leverbaar']);

        foreach ([
            ['binnengekomen', $depot], ['gesorteerd', $depot], ['onderweg_provincie', $depot],
            ['bij_provincie', $depot], ['klaar_voor_bezorging', $depot], ['met_koerier', $courier],
        ] as [$handeling, $actor]) {
            $workflow->record($actor, $pakket->tracking_code, $handeling, 'handmatig', 'Testlocatie', null);
        }

        // Simuleer uitsluitend een oud record waarvan de chauffeurstoewijzing
        // ontbreekt. Alle daadwerkelijk geregistreerde gebeurtenissen blijven staan.
        $pakket->refresh()->forceFill(['courier_id' => null])->save();
        $historyCount = $pakket->scans()->count();
        $this->loginAs($depot)->get(route('shipments.index', ['toewijzing' => 'ontbreekt', 'status' => 'met_koerier']))
            ->assertOk()->assertSee($pakket->tracking_code);
        $this->get(route('shipments.show', $pakket))
            ->assertOk()->assertSee('Er moet eerst een actieve chauffeur')->assertSee('id="chauffeur-toewijzen"', false);
        $this->post(route('shipments.assign', $pakket), ['courier_id' => $wrongRegion->id])
            ->assertSessionHasErrors('courier_id');
        $this->assertNull($pakket->refresh()->courier_id);
        $this->post(route('shipments.assign', $pakket), ['courier_id' => $newCourier->id])->assertRedirect();
        $this->assertSame($newCourier->id, $pakket->refresh()->courier_id);
        $this->assertSame('met_koerier', $pakket->latestScan->status_code);
        $this->assertSame($historyCount, $pakket->scans()->count());
        // Een correct toegewezen pakket na overdracht kan niet zomaar
        // naar een andere chauffeur worden verplaatst.
        $this->post(route('shipments.assign', $pakket), ['courier_id' => $courier->id])->assertForbidden();

        $this->loginAs($newCourier)->get(route('shipments.index', ['handeling' => 'onderweg_ontvanger']))
            ->assertOk()->assertSee($pakket->tracking_code);
        $page = $this->get(route('scans.index', ['code' => $pakket->tracking_code]))->assertOk()
            ->assertSee('Afleveren wordt als optie beschikbaar');
        $this->assertStatusMenu($page, ['onderweg_ontvanger', 'beschadigd', 'niet_leverbaar']);

        $scan = ['code' => $pakket->tracking_code, 'method' => 'handmatig', 'location' => 'Fictieve testlocatie'];
        $this->post(route('scans.store'), $scan + ['operation' => 'afgeleverd'])->assertSessionHasErrors('operation');
        $this->assertSame('met_koerier', $pakket->refresh()->latestScan->status_code);
        $this->post(route('scans.store'), $scan + ['operation' => 'onderweg_ontvanger'])
            ->assertRedirect(route('shipments.show', $pakket));
        $page = $this->get(route('scans.index', ['code' => $pakket->tracking_code]))->assertOk();
        $this->assertStatusMenu($page, ['afgeleverd', 'niet_thuis', 'beschadigd', 'niet_leverbaar']);
        $this->get(route('shipments.show', $pakket))->assertOk()->assertSee('Nu beschikbaar voor jou')
            ->assertSee('operation=afgeleverd', false);
        $this->get(route('shipments.index', ['handeling' => 'afgeleverd']))->assertOk()->assertSee($pakket->tracking_code);

        $this->loginAs($courier)->get(route('shipments.index', ['handeling' => 'afgeleverd']))
            ->assertOk()->assertDontSee($pakket->tracking_code);
        $this->loginAs($depot)->get(route('shipments.index', ['handeling' => 'afgeleverd']))
            ->assertOk()->assertDontSee($pakket->tracking_code);
        $this->loginAs($newCourier)->post(route('scans.store'), $scan + ['operation' => 'afgeleverd'])
            ->assertRedirect(route('shipments.show', $pakket));
        $this->assertTrue($pakket->refresh()->isDelivered());
        $this->assertSame(PakketStatus::FACTUREERBAAR, $pakket->huidigeStatus());
        $page = $this->get(route('scans.index', ['code' => $pakket->tracking_code]))->assertOk()->assertSee('Dit pakket is afgeleverd');
        $this->assertStatusMenu($page, []);
        $this->get(route('shipments.index', ['handeling' => 'afgeleverd']))->assertOk()->assertDontSee($pakket->tracking_code);
        $this->loginAs($depot)->post(route('shipments.assign', $pakket), ['courier_id' => $courier->id])->assertForbidden();
    }

    public function testProbleemVervolgmenuEnHandelingfilterZijnRolgebonden(): void
    {
        $sender = $this->account();
        $recipient = $this->account();
        $depot = $this->account('distributie');
        $courier = $this->account('koerier');
        $pakket = $this->parcel($sender, $recipient, $courier);
        $this->advance($pakket, $sender, $depot, $courier);
        $workflow = app(ShipmentWorkflow::class);
        $workflow->record($courier, $pakket->tracking_code, 'niet_thuis', 'handmatig', 'Testadres', 'Fictieve afwezigheid');

        $page = $this->loginAs($courier)->get(route('scans.index', ['code' => $pakket->tracking_code]))->assertOk();
        $this->assertStatusMenu($page, ['afgeleverd_buren', 'naar_verzamelpunt', 'beschadigd', 'niet_leverbaar', 'retour_aangemeld', 'retour_distributie']);
        $this->get(route('shipments.index', ['handeling' => 'afgeleverd_buren']))->assertOk()->assertSee($pakket->tracking_code);
        $page = $this->loginAs($depot)->get(route('scans.index', ['code' => $pakket->tracking_code]))->assertOk();
        $this->assertStatusMenu($page, ['beschadigd', 'niet_leverbaar', 'retour_aangemeld', 'retour_distributie']);
        $workflow->record($courier, $pakket->tracking_code, 'naar_verzamelpunt', 'handmatig', 'Testpunt', 'Fictief afhaalpunt');
        $this->get(route('shipments.index', ['handeling' => 'afgeleverd']))->assertOk()->assertSee($pakket->tracking_code);
        $page = $this->get(route('scans.index', ['code' => $pakket->tracking_code]))->assertOk();
        $this->assertContains('afgeleverd', array_keys($workflow->available($depot, $pakket->refresh())));
        $this->assertStatusMenu($page, array_keys($workflow->available($depot, $pakket)));
        $this->loginAs($recipient)->get(route('shipments.show', $pakket))->assertOk()->assertSee('Je kunt dit pakket volgen')
            ->assertDontSee('operation=afgeleverd', false);
    }


    public function testExamenoptiesEnHandtekeningBijAndereAfleverlocatie(): void
    {
        $sender = $this->account();
        $recipient = $this->account();
        $depot = $this->account('distributie');
        $courier = $this->account('koerier');
        $data = $this->packageData($recipient);
        $data['sender_name'] = "Test O'Neil";
        unset($data['is_letterbox'], $data['signature_required']);
        $this->loginAs($sender)->post('/pakketten', $data)
            ->assertSessionHasErrors(['is_letterbox', 'signature_required']);
        $this->assertDatabaseCount('shipments', 0);
        $this->post('/pakketten', $data + ['is_letterbox' => '0', 'signature_required' => '1'])->assertRedirect();
        $pakket = Shipment::firstOrFail();
        $this->assertSame("Test O'Neil", $pakket->sender_name);
        $this->assertFalse($pakket->is_letterbox);
        $this->assertTrue($pakket->signature_required);
        $this->assertSame('Nee', $pakket->brievenbusLabel());
        $this->assertSame('Ja', $pakket->handtekeningLabel());
        $pakket->forceFill(['courier_id' => $courier->id])->save();
        $this->advance($pakket, $sender, $depot, $courier);

        $this->loginAs($courier)->get(route('scans.index', ['code' => $pakket->tracking_code, 'operation' => 'afgeleverd']))
            ->assertOk()->assertSee('Handtekening verplicht')->assertSee('Andere afgesproken locatie');
        $scan = [
            'code' => $pakket->tracking_code, 'method' => 'handmatig', 'operation' => 'afgeleverd',
            'location' => 'Fictieve afgesproken testlocatie', 'details' => 'Testontvanger heeft deze locatie afgesproken.',
            'delivery_location_kind' => 'andere_locatie',
        ];
        $this->post(route('scans.store'), $scan)->assertSessionHasErrors('signature_data');
        $this->assertFalse($pakket->refresh()->isDelivered());

        $png = 'iVBORw0KGgoAAAANSUhEUgAAACAAAAAQCAYAAAB3AH1ZAAAAoUlEQVR4nOWV0QmAMAxE2+AOdgmdQSd3B6dwi0iFQAlN0+TDChZCRXPvLlQxImIYuWCoe/h6gLTuWO6vBkjM3BtC04MGuM4jcpjXvKaHlrAWwmrO9ZwNvUIJUHtOPVlPDGkIkEBc0HMUWni6V/aBBNBC8V7NXAoLVoB2LJo5H2LqMZCWdeqyN2vzDp7Pq/V+mBmI+NS8bEjXveXR8Iq//xvedGfNb7sTC5YAAAAASUVORK5CYII=';
        $signature = 'data:image/png;base64,'.$png;
        $this->post(route('scans.store'), array_replace($scan, ['delivery_location_kind' => 'brievenbus', 'signature_data' => $signature]))
            ->assertSessionHasErrors('delivery_location_kind')->assertSessionMissing('_old_input.signature_data');
        $this->post(route('scans.store'), array_replace($scan, ['details' => '', 'signature_data' => $signature]))
            ->assertSessionHasErrors('details');
        $this->assertFalse($pakket->refresh()->isDelivered());

        $this->post(route('scans.store'), $scan + ['signature_data' => $signature])->assertRedirect(route('shipments.show', $pakket));
        $bewijs = $pakket->refresh()->latestScan;
        $this->assertSame(\App\Enums\AfleverLocatie::ANDERE_LOCATIE, $bewijs->afleverLocatie());
        $this->assertTrue($bewijs->heeftHandtekening());
        $this->assertSame($png, $bewijs->signature_png);
        $this->assertNotSame($png, $bewijs->getRawOriginal('signature_png'));
        $this->assertArrayNotHasKey('signature_png', $bewijs->toArray());
        $this->get(route('shipments.show', $pakket))->assertOk()->assertSee('Handtekening vastgelegd')
            ->assertSee('Andere afgesproken locatie')->assertDontSee($png, false);
        $this->assertTrue($pakket->isDelivered());
    }

    public function testBrievenbuspakketKanZonderVerplichteHandtekeningWordenBezorgd(): void
    {
        $sender = $this->account();
        $recipient = $this->account();
        $depot = $this->account('distributie');
        $courier = $this->account('koerier');
        $pakket = $this->parcel($sender, $recipient, $courier);
        $pakket->forceFill(['is_letterbox' => true, 'signature_required' => false])->save();
        $this->advance($pakket, $sender, $depot, $courier);
        $resultaat = app(ShipmentWorkflow::class)->record($courier, $pakket->tracking_code, 'afgeleverd', 'handmatig', 'Fictieve brievenbus', null, 'brievenbus');
        $this->assertFalse($resultaat['duplicate']);
        $this->assertSame(\App\Enums\AfleverLocatie::BRIEVENBUS, $pakket->refresh()->latestScan->afleverLocatie());
        $this->assertFalse($pakket->latestScan->heeftHandtekening());
        $this->loginAs($courier)->get(route('shipments.show', $pakket))->assertOk()->assertSee('Brievenbuspakket')->assertSee('Handtekening nodig');
    }

    public function testDemoDataRouteEnAfzonderingVanEchteGegevens(): void
    {
        $resultaat = app(\App\Services\Demo\DemoDataService::class)->maak();
        $this->assertCount(4, $resultaat['accounts']);
        $this->assertSame(8, $resultaat['created']);
        $this->assertSame(8, Shipment::whereNotNull('demo_key')->count());
        $this->assertDatabaseCount('wegafsluitingen', 15);
        $this->assertSame(0, app(BillingExportService::class)->pending()->count());
        $demoCourier = User::where('email', 'demo-chauffeur@speedypackage.test')->firstOrFail();
        $this->assertFalse($demoCourier->hasConfirmedTwoFactorAuthentication());
        $this->actingAs($demoCourier)->get('/dashboard')->assertRedirect(route('security.setup'));
        $this->assertFalse(app(\App\Services\Shipments\TrackingMail::class)->send(Shipment::whereNotNull('demo_key')->firstOrFail()));
        Mail::assertNothingSent();

        $herhaling = app(\App\Services\Demo\DemoDataService::class)->maak();
        $this->assertSame(0, $herhaling['created']);
        $this->assertEmpty($herhaling['accounts']);
        $this->assertDatabaseCount('shipments', 8);
        $this->assertDatabaseCount('wegafsluitingen', 15);

        $sender = $this->account();
        $recipient = $this->account();
        $courier = $this->account('koerier');
        $pakket = $this->parcel($sender, $recipient, $courier);
        $page = $this->loginAs($courier)->get(route('courier.route', ['rayon' => 'UT', 'wegen' => 'A12', 'demo' => 1]))
            ->assertOk()->assertSee('12 meldingen')->assertSee('DEMO · fictieve teststop 12')->assertSee($pakket->tracking_code);
        $page->assertDontSee('DEMO · fictieve teststop 13');
        $this->get(route('courier.route', ['rayon' => 'GE', 'wegen' => 'A12', 'demo' => 1]))
            ->assertOk()->assertDontSee($pakket->tracking_code)->assertSee('0 meldingen');
        $this->get(route('courier.route', ['rayon' => 'UT', 'wegen' => 'A12']))->assertOk()->assertDontSee('DEMO · fictieve teststop 12');
        $this->loginAs($sender)->get(route('courier.route'))->assertForbidden();
    }

    public function testNdwImportToontAllePassendeAfsluitingenEnBeheertEenOudeSnapshot(): void
    {
        $records = '';
        $start = now()->subHour()->toIso8601String();
        $end = now()->addHour()->toIso8601String();
        $expired = now()->subMinute()->toIso8601String();
        $record = function (string $id, ?string $road, string $description, string $until) use ($start): string {
            $weg = $road === null ? '' : '<roadNumber>'.$road.'</roadNumber>';
            return '<situationRecord id="'.$id.'" xsi:type="sit:RoadOrCarriagewayOrLaneManagement">'
                .'<validity><validityStatus>active</validityStatus><validityTimeSpecification><overallStartTime>'.$start.'</overallStartTime><overallEndTime>'.$until.'</overallEndTime></validityTimeSpecification></validity>'
                .'<locationReference>'.$weg.'<locationDescription><values><value>Fictieve locatie</value></values></locationDescription></locationReference>'
                .'<publicComment><values><value>'.$description.'</value></values></publicComment>'
                .'<roadOrCarriagewayOrLaneManagementType>roadClosed</roadOrCarriagewayOrLaneManagementType></situationRecord>';
        };
        for ($i = 1; $i <= 12; $i++) {
            $records .= $record('test-'.$i, 'A12', 'Testmelding '.$i, $end);
        }
        $records .= $record('andere-weg', 'A27', 'Andere testweg', $end);
        $records .= $record('verlopen', 'A12', 'Verlopen testmelding', $expired);
        $records .= $record('onbekend', null, 'Wegnaam ontbreekt', $end);
        $xml = '<?xml version="1.0" encoding="UTF-8"?><messageContainer xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:sit="http://datex2.eu/schema/3/situation"><publicationTime>'.now()->toIso8601String().'</publicationTime><situation id="fictief">'.$records.'</situation></messageContainer>';
        Http::fakeSequence(\App\Services\Traffic\NdwWegafsluitingen::URL)->push(gzencode($xml), 200)->push('Teststoring', 503);
        $import = app(\App\Services\Traffic\NdwWegafsluitingen::class)->vernieuw();
        $this->assertSame(15, $import->record_count);
        $this->assertSame(1, $import->unknown_road_count);
        $this->assertDatabaseCount('wegafsluitingen', 15);

        $courier = $this->account('koerier');
        $this->loginAs($courier)->get(route('courier.route', ['rayon' => 'UT', 'wegen' => 'A 12']))
            ->assertOk()->assertSee('12 meldingen')->assertSee('Testmelding 12')
            ->assertDontSee('Andere testweg')->assertDontSee('Verlopen testmelding')->assertSee('1 melding(en)');
        $this->post(route('courier.route.refresh'), ['rayon' => 'UT', 'wegen' => 'A12'])->assertRedirect()->assertSessionHasErrors('verkeer');
        $this->assertDatabaseCount('wegafsluiting_imports', 1);
        $this->assertDatabaseCount('wegafsluitingen', 15);
        Http::assertSent(fn ($request) => $request->url() === \App\Services\Traffic\NdwWegafsluitingen::URL && $request->method() === 'GET');
    }

public function testNdwPlanningZoektOpLokaleStraatnamenEnBehoudtMeldingenBij429(): void
    {
        // Fictieve XML voor de parser en het scherm; geen echte verkeersmeldingen.
        $ndw = app(\App\Services\Traffic\NdwWegafsluitingen::class);
        $start = now()->subDay()->toIso8601String();
        $end = now()->addDay()->toIso8601String();
        $expired = now()->subHour()->toIso8601String();
        $future = now()->addDays(3)->toIso8601String();
        $record = function (string $id, string $location, string $comment, string $measure = 'roadClosed', ?string $until = null, ?string $from = null) use ($start, $end): string {
            return '<situationRecord id="'.$id.'" xsi:type="sit:RoadOrCarriagewayOrLaneManagement">'
                .'<validity><validityStatus>definedByValidityTimeSpec</validityStatus><validityTimeSpecification><overallStartTime>'.($from ?? $start).'</overallStartTime><overallEndTime>'.($until ?? $end).'</overallEndTime></validityTimeSpecification></validity>'
                .$location.'<generalPublicComment><comment><values><value lang="nl">'.$comment.'</value></values></comment></generalPublicComment>'
                .'<roadOrCarriagewayOrLaneManagementType>'.$measure.'</roadOrCarriagewayOrLaneManagementType></situationRecord>';
        };
        $xml = '<?xml version="1.0" encoding="UTF-8"?><messageContainer xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:sit="http://datex2.eu/schema/3/situation"><publicationTime>'.now()->toIso8601String().'</publicationTime>';
        $xml .= '<situation id="straat-1">'.$record('a', '<locationReference><roadInformation><roadName>IJsseldijk</roadName></roadInformation></locationReference>', 'Fictieve afsluiting 1').'</situation>';
        $xml .= '<situation id="straat-2">'.$record('b', '<locationReference><supplementaryPositionalDescription><locationDescription><values><value>Weegbree in Krimpen aan den IJssel</value></values></locationDescription></supplementaryPositionalDescription></locationReference>', 'Fictieve afsluiting 2').'</situation>';
        $xml .= '<situation id="straat-3">'.$record('c', '<groupOfLocations><roadName>Pluim-es</roadName></groupOfLocations>', 'Fictieve afsluiting 3', 'laneClosures').'</situation>';
        $xml .= '<situation id="straat-4">'.$record('d', '<locationReference><roadInformation roadNumber="N 219"><roadName>Provinciale testweg</roadName></roadInformation></locationReference>', 'Fictieve afsluiting 4').'</situation>';
        $xml .= '<situation id="andere">'.$record('e', '<locationReference><roadNumber>N2190</roadNumber></locationReference>', 'Onverwante testmelding').'</situation>';
        $xml .= '<situation id="verlopen">'.$record('f', '<locationReference><roadName>IJsseldijk</roadName></locationReference>', 'Verlopen plan', 'roadClosed', $expired).'</situation>';
        $xml .= '<situation id="gewoon">'.$record('g', '<locationReference><roadName>Weegbree</roadName></locationReference>', 'Geen afsluitingsmaatregel', 'narrowLanes').'</situation>';
        $xml .= '<situation id="verder"><situationRecord id="werk" xsi:type="sit:MaintenanceWorks"><generalPublicComment><comment><values><value>Fictieve werkzaamheden op Testcontextlaan</value></values></comment></generalPublicComment></situationRecord>'
            .$record('h', '<locationReference/>', 'Fictieve maatregel met onbekende wegnaam').'</situation>';
        $xml .= '<situation id="toekomst">'.$record('i', '<locationReference><roadNumber>N230</roadNumber></locationReference>', 'Plan over drie dagen', 'roadClosed', now()->addDays(4)->toIso8601String(), $future).'</situation>';
        $xml .= '</messageContainer>';
        Http::fakeSequence(\App\Services\Traffic\NdwWegafsluitingen::PLANNING_URL)
            ->push(gzencode($xml), 200)
            ->push(gzencode(substr($xml, 0, -15)), 200)
            ->push('Too Many Requests', 429, ['Retry-After' => '600']);

        $import = $ndw->vernieuwPlanning();
        $this->assertSame('ndw_planning', $import->source);
        $this->assertSame(8, $import->record_count);
        $this->assertSame(2, $import->unknown_road_count);
        $this->assertDatabaseHas('wegafsluitingen', ['source' => 'ndw_planning', 'road_name' => 'Pluim-es']);
        $this->assertDatabaseHas('wegafsluitingen', ['source' => 'ndw_planning', 'road_key' => 'N219', 'is_current' => true]);
        $courier = $this->account('koerier');
        $this->loginAs($courier)->get(route('courier.route', ['rayon' => 'UT', 'wegen' => "IJsseldijk\nWeegbree\nPluim es\nN219"]))
            ->assertOk()->assertSee('4 meldingen')->assertSee('Fictieve afsluiting 1')->assertSee('Fictieve afsluiting 2')
            ->assertSee('Fictieve afsluiting 3')->assertSee('Fictieve afsluiting 4')->assertSee('Naam in NDW-locatieomschrijving')
            ->assertDontSee('Onverwante testmelding')->assertDontSee('Verlopen plan')->assertDontSee('Geen afsluitingsmaatregel');
        $this->get(route('courier.route', ['wegen' => 'Testcontextlaan']))
            ->assertOk()->assertSee('1 meldingen')->assertSee('Mogelijke overeenkomst in toelichting');
        $this->get(route('courier.route', ['wegen' => 'N230']))->assertOk()->assertSee('Plan over drie dagen');

        $this->post(route('courier.route.refresh'), ['rayon' => 'UT', 'wegen' => 'Weegbree', 'bron' => 'planning'])
            ->assertRedirect()->assertSessionHasErrors('verkeer');
        $this->assertDatabaseCount('wegafsluiting_imports', 1);
        $this->assertDatabaseCount('wegafsluitingen', 8);
        $this->post(route('courier.route.refresh'), ['rayon' => 'UT', 'wegen' => 'Weegbree', 'bron' => 'planning'])
            ->assertRedirect()->assertSessionHasErrors('verkeer');
        $this->assertNotNull($ndw->wachtTot());
        $this->get(route('courier.route', ['wegen' => 'Weegbree']))
            ->assertOk()->assertSee('429')->assertSee('Fictieve afsluiting 2')->assertSee('Laatste succesvolle import');
        // Beide NDW-bronnen respecteren de pauze; geen vierde HTTP-aanvraag.
        $this->post(route('courier.route.refresh'), ['rayon' => 'UT', 'bron' => 'actueel'])
            ->assertRedirect()->assertSessionHasErrors('verkeer');
        Http::assertSentCount(3);
        $this->assertSame(8, \App\Models\Wegafsluiting::where('source', 'ndw_planning')->where('is_current', true)->count());
    }

    public function testOfficieleVildLocatietabelGebruiktExacteVersieEnLineaireReferentie(): void
    {
        // Kleine, kunstmatige dBase4-tabel; geen werkelijke VILD-locatiecodes.
        $fields = ['LOC_NR' => 6, 'ROADNUMBER' => 12, 'ROADNAME' => 40, 'FIRST_NAME' => 40, 'SECND_NAME' => 40, 'LIN_REF' => 6];
        $records = [
            ['0', '', '', '6.999.Z', '', '0'],
            ['903', 'N219', 'Fictieve provinciale weg', 'Testbegin', 'Testeinde', '0'],
            ['904', '', '', 'Fictief aansluitpunt', '', '903'],
        ];
        $headerSize = 33 + 32 * count($fields);
        $recordSize = 1 + array_sum($fields);
        $dbf = "\x04\x00\x00\x00".pack('Vvv', count($records), $headerSize, $recordSize).str_repeat("\0", 20);
        foreach ($fields as $name => $width) {
            $dbf .= str_pad($name, 11, "\0").'C'.str_repeat("\0", 4).chr($width).str_repeat("\0", 15);
        }
        $dbf .= "\x0d";
        foreach ($records as $record) {
            $dbf .= ' ';
            foreach (array_values($fields) as $i => $width) {
                $dbf .= str_pad($record[$i], $width);
            }
        }
        $dbf .= "\x1a";
        $folder = storage_path('app/private/ndw');
        if (! is_dir($folder)) {
            mkdir($folder, 0700, true);
        }
        $bestand = $folder.'/VILD6.999.Z.zip';
        $this->assertFileDoesNotExist($bestand);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($bestand, \ZipArchive::CREATE | \ZipArchive::EXCL));
        $zip->addFromString('test/VILD.dbf', $dbf);
        $zip->close();
        try {
            $vild = app(\App\Services\Traffic\NdwVildLocaties::class);
            $table = $vild->leesZip($bestand, '6.999.Z');
            $this->assertSame('N219', $table[903][0]);
            $this->assertSame(903, $table[904][4]);
            $xml = '<locationReference><alertCLinear><alertCLocationCountryCode>8</alertCLocationCountryCode><alertCLocationTableNumber>6.999</alertCLocationTableNumber><alertCLocationTableVersion>Z</alertCLocationTableVersion><alertCMethod4PrimaryPointLocation><alertCLocation><specificLocation>904</specificLocation></alertCLocation></alertCMethod4PrimaryPointLocation></alertCLinear></locationReference>';
            $doc = new \DOMDocument;
            $doc->loadXML($xml);
            $result = $vild->zoek(new \DOMXPath($doc), $doc->documentElement);
            $this->assertSame(['N219', 'Fictieve provinciale weg'], $result[0]['wegen']);
            $this->assertSame(['Fictief aansluitpunt'], $result[0]['labels']);
            $doc->loadXML(str_replace('>Z<', '>Y<', $xml));
            $this->assertSame([], $vild->zoek(new \DOMXPath($doc), $doc->documentElement));
        } finally {
            unlink($bestand);
        }
    }


    public function test_return_checkpoint_sequence_does_not_allow_invoice_and_keeps_history(): void
    {
        $sender = $this->account();
        $recipient = $this->account();
        $depot = $this->account('distributie');
        $courier = $this->account('koerier');
        $pakket = $this->parcel($sender, $recipient, $courier);
        $this->advance($pakket, $sender, $depot, $courier);
        $workflow = app(ShipmentWorkflow::class);
        foreach ([
            ['niet_thuis', $courier], ['naar_verzamelpunt', $courier],
            ['retour_aangemeld', $depot], ['retour_distributie', $courier],
            ['retour_ontvangen', $depot],
        ] as [$handeling, $actor]) {
            $this->assertFalse($workflow->record($actor, $pakket->tracking_code, $handeling, 'handmatig', 'Testlocatie', 'Fictieve retourreden')['duplicate']);
        }
        $this->assertTrue($workflow->record($depot, $pakket->tracking_code, 'retour_ontvangen', 'handmatig', 'Testlocatie', 'Herhaling')['duplicate']);
        $this->assertSame(PakketStatus::RETOUR_ONTVANGEN, $pakket->refresh()->huidigeStatus());
        $this->assertNull($pakket->facturatie());
        $this->assertCount(3, $pakket->retouren());
        $this->assertSame(0, app(BillingExportService::class)->pending()->count());
        $this->loginAs($sender)->get(route('shipments.return', $pakket))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
}
