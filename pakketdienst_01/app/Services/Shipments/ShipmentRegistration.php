<?php

namespace App\Services\Shipments;

use App\Models\Shipment;
use App\Models\ShipmentScan;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ShipmentRegistration
{
    public const PACKAGE_TYPES = ['doos' => 'Doos', 'envelop' => 'Envelop', 'koker' => 'Koker', 'overig' => 'Overig'];

    public function __construct(private RegionResolver $regions, private TrackingCode $tracking, private TrackingMail $mail) {}

    public function create(User $sender, array $data): Shipment
    {
        Gate::forUser($sender)->authorize('create', Shipment::class);

        $resolution = $this->regions->resolve(
            $data['recipient_postcode'],
            (int) $data['recipient_house_number'],
            $data['fallback_region_code'] ?? null,
            (bool) ($data['fallback_region_confirmed'] ?? false),
        );

        $shipment = DB::transaction(function () use ($sender, $data, $resolution): Shipment {
            $shipment = new Shipment(Arr::except($data, ['fallback_region_code', 'fallback_region_confirmed']));
            $recipient = User::where('email', $shipment->recipient_email)->where('account_role', 'klant')
                ->where('is_active', true)->whereNotNull('email_verified_at')->value('id');
            $shipment->forceFill([
                'sender_id' => $sender->id,
                'recipient_id' => $recipient,
                'recipient_region_code' => $resolution->region->code,
                'region_resolution' => $resolution->source,
                'tracking_code' => $this->tracking->generate(),
            ])->save();

            // Alleen de eerste status is in deze deeloplevering beschikbaar.
            ShipmentScan::create([
                'shipment_id' => $shipment->id,
                'status_code' => 'aangemeld',
                'actor_id' => $sender->id,
                'entry_method' => 'web',
                'location_label' => 'Digitaal aangemeld',
                'occurred_at' => now(),
                'details' => $resolution->isManual() ? 'Provincie handmatig bevestigd tijdens een storing van de postcodecontrole.' : null,
            ]);

            return $shipment;
        }, 3);

        $this->mail->send($shipment);

        return $shipment;
    }
}
