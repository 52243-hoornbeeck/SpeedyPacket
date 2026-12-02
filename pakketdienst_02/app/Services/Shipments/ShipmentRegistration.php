<?php

namespace App\Services\Shipments;

use App\Models\Shipment;
use App\Models\ShipmentScan;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ShipmentRegistration
{
    public const PACKAGE_TYPES = ['doos' => 'Doos', 'envelop' => 'Envelop', 'koker' => 'Koker', 'overig' => 'Overig'];

    public function __construct(private RegionResolver $regions, private TrackingCode $tracking, private TrackingMail $mail) {}

    public function create(User $actor, array $data): Shipment
    {
        Gate::forUser($actor)->authorize('create', Shipment::class);
        $sender = $actor->hasRole('distributie') ? User::where('email', $data['sender_email'] ?? '')
            ->where('account_role', 'klant')->where('is_active', true)->whereNotNull('email_verified_at')->first() : $actor;
        if (! $sender) {
            throw ValidationException::withMessages(['sender_email' => 'Kies het e-mailadres van een actieve, geverifieerde klant.']);
        }

        $resolution = $this->regions->resolve($data['recipient_postcode'], (int) $data['recipient_house_number'], $data['fallback_region_code'] ?? null, (bool) ($data['fallback_region_confirmed'] ?? false));
        $shipment = DB::transaction(function () use ($actor, $sender, $data, $resolution): Shipment {
            $shipment = new Shipment(Arr::except($data, ['sender_email', 'fallback_region_code', 'fallback_region_confirmed']));
            $shipment->forceFill([
                'sender_id' => $sender->id,
                'recipient_id' => $this->recipientId($shipment->recipient_email),
                'recipient_region_code' => $resolution->region->code,
                'region_resolution' => $resolution->source,
                'tracking_code' => $this->tracking->generate(),
            ])->save();

            ShipmentScan::create([
                'shipment_id' => $shipment->id, 'status_code' => 'aangemeld', 'actor_id' => $actor->id,
                'entry_method' => 'web', 'location_label' => 'Digitaal aangemeld', 'occurred_at' => now(),
                'details' => $resolution->isManual() ? 'Provincie handmatig bevestigd tijdens een storing van de postcodecontrole.' : null,
            ]);

            return $shipment;
        }, 3);

        $this->mail->send($shipment);

        return $shipment;
    }

    public function update(User $actor, Shipment $shipment, array $data): Shipment
    {
        Gate::forUser($actor)->authorize('update', $shipment);
        $resolution = $this->regions->resolve($data['recipient_postcode'], (int) $data['recipient_house_number'], $data['fallback_region_code'] ?? null, (bool) ($data['fallback_region_confirmed'] ?? false));
        $shipment = DB::transaction(function () use ($actor, $shipment, $data, $resolution): Shipment {
            $locked = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('update', $locked);
            $oldEmail = $locked->recipient_email;
            $locked->fill(Arr::except($data, ['sender_email', 'fallback_region_code', 'fallback_region_confirmed']));

            if ($locked->recipient_region_code !== $resolution->region->code) {
                $locked->forceFill(['courier_id' => null]);
            }
            if ($oldEmail !== $locked->recipient_email) {
                $locked->forceFill(['recipient_id' => $this->recipientId($locked->recipient_email), 'tracking_mail_sent_at' => null]);
            }
            $locked->forceFill(['recipient_region_code' => $resolution->region->code, 'region_resolution' => $resolution->source])->save();

            return $locked;
        }, 3);

        $this->mail->send($shipment);

        return $shipment;
    }

    private function recipientId(string $email): ?int
    {
        return User::where('email', $email)->where('account_role', 'klant')->where('is_active', true)
            ->whereNotNull('email_verified_at')->value('id');
    }
}
