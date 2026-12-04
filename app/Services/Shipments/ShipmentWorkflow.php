<?php

namespace App\Services\Shipments;

use App\Enums\PakketStatus;
use App\Enums\ScanType;
use App\Models\Shipment;
use App\Models\ShipmentScan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ShipmentWorkflow
{
    public const DELIVERED = ['afgeleverd', 'afgeleverd_buren'];

    public const EARLY = ['aangemeld', 'wordt_ingepakt', 'klaar_voor_ophalen', 'opgehaald', 'binnengekomen'];

    public function __construct(private Bezorgbewijs $bezorgbewijs) {}

    public static function statuses(): array
    {
        return PakketStatus::catalogus();
    }

    // Elke handeling is een vast controlepunt, met toegestane voorgangers en rollen.
    private static function rules(): array
    {
        return [
            'wordt_ingepakt' => [['aangemeld'], ['klant', 'distributie']],
            'klaar_voor_ophalen' => [['wordt_ingepakt'], ['klant', 'distributie']],
            'opgehaald' => [['klaar_voor_ophalen'], ['koerier']],
            'binnengekomen' => [['opgehaald'], ['distributie']],
            'dc_geregistreerd' => [['binnengekomen'], ['distributie']],
            'gesorteerd' => [['binnengekomen', 'dc_geregistreerd'], ['distributie']],
            'klaar_voor_transport' => [['gesorteerd'], ['distributie']],
            'onderweg_provincie' => [['gesorteerd', 'klaar_voor_transport'], ['distributie', 'koerier']],
            'bij_provincie' => [['onderweg_provincie'], ['distributie']],
            'regionaal_gesorteerd' => [['bij_provincie'], ['distributie']],
            'klaar_voor_bezorging' => [['bij_provincie', 'regionaal_gesorteerd'], ['distributie']],
            'met_koerier' => [['klaar_voor_bezorging'], ['distributie', 'koerier']],
            'onderweg_ontvanger' => [['met_koerier'], ['koerier']],
            'afgeleverd' => [['onderweg_ontvanger', 'naar_verzamelpunt'], ['koerier', 'distributie']],
            'niet_thuis' => [['onderweg_ontvanger'], ['koerier']],
            'afgeleverd_buren' => [['niet_thuis'], ['koerier']],
            'naar_verzamelpunt' => [['niet_thuis'], ['koerier']],
            'beschadigd' => [[...self::EARLY, 'dc_geregistreerd', 'gesorteerd', 'klaar_voor_transport', 'onderweg_provincie', 'bij_provincie', 'regionaal_gesorteerd', 'klaar_voor_bezorging', 'met_koerier', 'onderweg_ontvanger', 'niet_thuis', 'naar_verzamelpunt'], ['distributie', 'koerier']],
            'niet_leverbaar' => [['opgehaald', 'binnengekomen', 'dc_geregistreerd', 'gesorteerd', 'klaar_voor_transport', 'onderweg_provincie', 'bij_provincie', 'regionaal_gesorteerd', 'klaar_voor_bezorging', 'met_koerier', 'onderweg_ontvanger', 'niet_thuis', 'naar_verzamelpunt', 'beschadigd'], ['distributie', 'koerier']],
            'retour_aangemeld' => [['niet_thuis', 'naar_verzamelpunt', 'beschadigd', 'niet_leverbaar'], ['distributie', 'koerier']],
            'retour_distributie' => [['niet_thuis', 'naar_verzamelpunt', 'beschadigd', 'niet_leverbaar', 'retour_aangemeld'], ['distributie', 'koerier']],
            'retour_ontvangen' => [['retour_distributie'], ['distributie']],
        ];
    }

    public static function operationsFor(User $user): array
    {
        $operations = [];
        foreach (self::rules() as $code => [, $roles]) {
            if ($user->is_active && in_array($user->account_role, $roles, true)) {
                $operations[$code] = self::statuses()[$code][1];
            }
        }

        return $operations;
    }

    public function available(User $user, Shipment $shipment): array
    {
        if (Gate::forUser($user)->denies('scan', $shipment)) {
            return [];
        }

        $current = $shipment->latestScan?->status_code;
        $operations = [];
        foreach (self::operationsFor($user) as $code => $label) {
            if ($this->canPerform($user, $shipment, $current, $code)
                && ! $shipment->scans->contains('status_code', $code)) {
                $operations[$code] = $label;
            }
        }

        return $operations;
    }

    // Dezelfde status- en rolregels worden gebruikt bij het selecteren van
    // pakketten, bij het tonen van het scanmenu en bij de daadwerkelijke scan.
    private static function previousStatuses(User $user, string $operation): array
    {
        $rule = self::rules()[$operation] ?? null;
        if (! $rule || ! $user->is_active || ! in_array($user->account_role, $rule[1], true)) {
            return [];
        }

        return $operation === 'afgeleverd' && $user->hasRole('distributie')
            ? ['naar_verzamelpunt'] : $rule[0];
    }

    private static function needsCourier(string $operation): bool
    {
        return in_array($operation, ['opgehaald', 'met_koerier', 'onderweg_ontvanger'], true);
    }

    /**
     * Werkvoorraad voor deze rol. Filter in de database vóór paginering.
     * Dit filter geeft geen extra pakketrechten en verricht zelf geen scan.
     */
    public function metBeschikbareHandelingen(Builder $query, User $user): Builder
    {
        $query->visibleTo($user);
        $operations = self::operationsFor($user);
        if (! $user->hasVerifiedEmail() || $operations === []) {
            return $query->whereRaw('1 = 0');
        }
        if ($user->hasRole('klant')) {
            // Een ontvanger mag volgen; alleen de verzender mag scannen.
            $query->where('shipments.sender_id', $user->id);
        }

        return $query->where(function (Builder $conditions) use ($user, $operations): void {
            foreach (array_keys($operations) as $operation) {
                $previous = self::previousStatuses($user, $operation);
                $conditions->orWhere(function (Builder $candidate) use ($operation, $previous): void {
                    $candidate->whereHas('latestScan', fn (Builder $scan) => $scan->whereIn('status_code', $previous))
                        ->whereDoesntHave('scans', fn (Builder $scan) => $scan->where('status_code', $operation));
                    if (self::needsCourier($operation)) {
                        $candidate->whereHas('courier', fn (Builder $courier) => $courier
                            ->where('account_role', 'koerier')->where('is_active', true)
                            ->whereColumn('users.courier_region_code', 'shipments.recipient_region_code'));
                    }
                });
            }
        });
    }

    private function canPerform(User $user, Shipment $shipment, ?string $current, string $operation): bool
    {
        if (! in_array($current, self::previousStatuses($user, $operation), true)) {
            return false;
        }

        if (self::needsCourier($operation)) {
            return $shipment->courier !== null && $shipment->courier->hasRole('koerier')
                && $shipment->courier->courier_region_code === $shipment->recipient_region_code;
        }

        return true;
    }

    public function record(User $user, string $tracking, string $operation, string $method, string $location, ?string $details, ?string $deliveryLocationKind = null, ?string $signatureData = null): array
    {
        return DB::transaction(function () use ($user, $tracking, $operation, $method, $location, $details, $deliveryLocationKind, $signatureData): array {
            $shipment = Shipment::query()->visibleTo($user)->where('tracking_code', $tracking)->lockForUpdate()->firstOrFail();
            Gate::forUser($user)->authorize('scan', $shipment);

            if (ScanType::tryFrom($method) === null || ! array_key_exists($operation, self::operationsFor($user))) {
                throw ValidationException::withMessages(['operation' => 'Deze scanhandeling is niet toegestaan.']);
            }

            // Hetzelfde controlepunt mag nooit twee gebeurtenissen of facturen opleveren.
            if ($shipment->scans()->where('status_code', $operation)->exists()) {
                return ['shipment' => $shipment, 'duplicate' => true];
            }

            $current = $shipment->latestScan()->first()?->status_code;
            if (! $this->canPerform($user, $shipment, $current, $operation)) {
                throw ValidationException::withMessages(['operation' => 'Deze scan past niet bij de huidige status of toegewezen chauffeur.']);
            }

            if (PakketStatus::from($operation)->isAfwijking() && blank($details)) {
                throw ValidationException::withMessages(['details' => 'Vul de reden of afleverlocatie van deze afwijking in.']);
            }

            $proof = $this->bezorgbewijs->maak($shipment, $current, $operation, $deliveryLocationKind, $signatureData, $details);
            ShipmentScan::create([
                'shipment_id' => $shipment->id,
                'status_code' => $operation,
                'actor_id' => $user->id,
                'entry_method' => $method,
                'location_label' => $location,
                'details' => $details,
                'occurred_at' => now(),
            ] + $proof);

            // Een afgeleverd pakket verschijnt direct in de duurzame facturatiewachtrij.
            return ['shipment' => $shipment->refresh(), 'duplicate' => false];
        }, 3);
    }
}
