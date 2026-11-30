<?php

namespace Tests\Feature;

use App\Mail\TrackingNotification;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Tests\TestCase;

class DeelTwoTest extends TestCase
{
    use RefreshDatabase;

    private function customer(string $email, bool $withTwoFactor = true): User
    {
        $user = new User([
            'name' => 'Fictieve klant',
            'email' => $email,
            'password' => 'LokaalTestWachtwoord123!',
        ]);
        $user->forceFill(['email_verified_at' => now()]);
        if ($withTwoFactor) {
            $secret = app(TwoFactorAuthenticationProvider::class)->generateSecretKey();
            $user->forceFill([
                'two_factor_secret' => encrypt($secret),
                'two_factor_recovery_codes' => encrypt(json_encode([Str::random(20)])),
                'two_factor_confirmed_at' => now(),
            ]);
        }
        $user->save();

        return $user;
    }

    private function useAccount(User $user): void
    {
        $this->actingAs($user)->withSession([
            'speedy.2fa_user' => $user->id,
            'auth.password_confirmed_at' => time(),
        ]);
    }

    private function form(): array
    {
        return [
            'sender_name' => 'Fictieve verzender',
            'sender_street' => 'Voorbeeldstraat',
            'sender_house_number' => 1,
            'sender_postcode' => '1234 AB',
            'sender_city' => 'Testplaats',
            'recipient_name' => 'Fictieve ontvanger',
            'recipient_street' => 'Voorbeeldweg',
            'recipient_house_number' => 2,
            'recipient_postcode' => '4321 CD',
            'recipient_city' => 'Testplaats',
            'recipient_email' => 'ontvanger@example.test',
            'weight_grams' => 1000,
            'length_cm' => 10,
            'width_cm' => 20,
            'height_cm' => 30,
            'package_type' => 'doos',
        ];
    }

    public function test_public_and_protected_pages_have_the_expected_scope(): void
    {
        $this->get('/')->assertOk()->assertSee('DEELOPLEVERING 2/5');
        $this->get(route('shipments.index'))->assertRedirect(route('login'));
        $this->get(route('shipments.lookup'))->assertRedirect(route('login'));
        $this->assertFalse(Route::has('scans.index'));
        $this->assertFalse(Route::has('admin.users'));
    }

    public function test_an_account_must_enable_two_factor_before_access(): void
    {
        $account = $this->customer('nieuw@example.test', false);
        $this->actingAs($account)->get(route('dashboard'))
            ->assertRedirect(route('security.setup'));

        $this->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.setup'))->assertOk();
        $this->post(route('two-factor.enable'))->assertRedirect();
        $account->refresh();
        $this->assertNotEmpty($account->two_factor_secret);
        $this->assertNull($account->two_factor_confirmed_at);
        $code = (new \PragmaRX\Google2FA\Google2FA)->getCurrentOtp(decrypt($account->two_factor_secret));
        $this->post(route('two-factor.confirm'), ['code' => $code])->assertRedirect(route('security.setup'));
        $this->assertNotNull($account->refresh()->two_factor_confirmed_at);
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_package_registration_tracking_pdf_and_access_control(): void
    {
        $sender = $this->customer('verzender@example.test');
        $recipient = $this->customer('ontvanger@example.test');
        $other = $this->customer('andere@example.test');
        $this->useAccount($sender);
        Http::fake(['api.pdok.nl/*' => Http::response([
            'response' => ['docs' => [['postcode' => '4321CD', 'huisnummer' => 2, 'provinciecode' => 'PV26']]],
        ])]);
        Mail::fake();
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('shipments.create'))->assertOk();
        $this->post(route('shipments.store'), $this->form())->assertRedirect()->assertSessionHasNoErrors();
        $shipment = Shipment::sole();
        $this->assertSame('UT', $shipment->recipient_region_code);
        $this->assertSame('pdok', $shipment->region_resolution);
        $this->assertSame($sender->id, $shipment->sender_id);
        $this->assertSame($recipient->id, $shipment->recipient_id);
        $this->assertSame('aangemeld', $shipment->latestScan->status_code);
        $this->assertSame(16, strlen($shipment->tracking_code));
        Mail::assertSent(TrackingNotification::class, fn ($mail) => $mail->hasTo($recipient->email));
        $this->get(route('shipments.index'))->assertOk()->assertSee($shipment->tracking_code);
        $this->get(route('shipments.show', $shipment))->assertOk()->assertSee('Unieke QR-code');
        $this->get(route('shipments.lookup', ['code' => $shipment->tracking_code]))->assertRedirect(route('shipments.show', $shipment));
        $this->get(route('shipments.label', $shipment))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->useAccount($recipient);
        $this->get(route('shipments.show', $shipment))->assertOk();
        $this->get(route('shipments.label', $shipment))->assertForbidden();
        $this->useAccount($other);
        $this->get(route('shipments.show', $shipment))->assertForbidden();
        $this->get(route('shipments.lookup', ['code' => $shipment->tracking_code]))->assertOk()->assertSee('Geen toegankelijk pakket gevonden');
    }

    public function test_postcode_service_outage_requires_confirmed_province(): void
    {
        $this->useAccount($this->customer('demo@example.test'));
        Http::fake(['api.pdok.nl/*' => Http::response([], 503)]);
        Mail::fake();
        $form = $this->form();
        $this->from(route('shipments.create'))->post(route('shipments.store'), $form)
            ->assertSessionHasErrors('fallback_region_code');
        $this->assertDatabaseCount('shipments', 0);
        $this->post(route('shipments.store'), $form + ['fallback_region_code' => 'GE', 'fallback_region_confirmed' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('shipments', ['recipient_region_code' => 'GE', 'region_resolution' => 'handmatig']);
        $this->assertDatabaseCount('shipment_events', 1);
    }
}
