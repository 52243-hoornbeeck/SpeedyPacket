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
        return $user->is_active ? self::previousStatusesForRole($user->account_role, $operation) : [];
    }

    private static function previousStatusesForRole(string $role, string $operation): array
    {
        $rule = self::rules()[$operation] ?? null;
        if (! $rule || ! in_array($role, $rule[1], true)) {
            return [];
        }

        return $operation === 'afgeleverd' && $role === 'distributie'
            ? ['naar_verzamelpunt'] : $rule[0];
    }

    private static function needsCourier(string $operation): bool
    {
        return in_array($operation, ['opgehaald', 'met_koerier', 'onderweg_ontvanger'], true);
    }

    /** Leesbare voorwaarden bij het filter op een specifieke handeling. */
    public function voorwaardenVoor(User $user, string $operation): array
    {
        return array_map(fn ($code) => PakketStatus::from($code)->label(), self::previousStatuses($user, $operation));
    }

    /**
     * Toon wie de volgende processtap moet uitvoeren. Dit is informatie,
     * geen extra toestemming; acties komen uitsluitend uit available().
     */
    public function volgendeStappen(Shipment $shipment): array
    {
        $current = $shipment->latestScan?->status_code;
        $huidig = PakketStatus::tryFrom($current ?? '');
        $rollen = ['klant' => 'Verzender', 'distributie' => 'Distributiemedewerker', 'koerier' => 'Toegewezen chauffeur'];
        $stappen = [];
        foreach (self::rules() as $code => [, $roles]) {
            $status = PakketStatus::from($code);
            // Normaal proces: laat geen hypothetische problemen zien.
            // Na een geregistreerde afwijking worden de echte vervolgkeuzes getoond.
            if ($status->isAfwijking() && ! ($huidig?->isAfwijking() ?? false)) {
                continue;
            }
            if ($shipment->scans->contains('status_code', $code)) {
                continue;
            }
            $uitvoerders = array_values(array_filter($roles, fn ($role) => in_array($current, self::previousStatusesForRole($role, $code), true)));
            if ($uitvoerders === []) {
                continue;
            }
            $stappen[] = [
                'code' => $code,
                'label' => $status->label(),
                'rollen' => array_map(fn ($role) => $rollen[$role], $uitvoerders),
                'chauffeur_ontbreekt' => self::needsCourier($code) && ! $shipment->heeftGeldigeChauffeur(),
            ];
        }

        return $stappen;
    }

    /**
     * Werkvoorraad voor deze rol. Filter in de database vóór paginering.
     * Dit filter geeft geen extra pakketrechten en verricht zelf geen scan.
     */
    public function metBeschikbareHandelingen(Builder $query, User $user, ?string $handeling = null): Builder
    {
        $query->visibleTo($user);
        $operations = self::operationsFor($user);
        if ($handeling !== null) {
            $operations = array_intersect_key($operations, [$handeling => true]);
        }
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
                        $candidate->metGeldigeChauffeur();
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
            return $shipment->heeftGeldigeChauffeur();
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
                $huidig = PakketStatus::tryFrom($current ?? '')?->label() ?? 'onbekend';
                $voorwaarden = implode(' of ', $this->voorwaardenVoor($user, $operation));
                $melding = 'Deze handeling kan pas bij: '.$voorwaarden.'. Huidige status: '.$huidig.'.';
                if (in_array($current, self::previousStatuses($user, $operation), true)
                    && self::needsCourier($operation) && ! $shipment->heeftGeldigeChauffeur()) {
                    $melding = 'De distributiemedewerker moet eerst een actieve, geverifieerde chauffeur uit het juiste rayon toewijzen.';
                }
                throw ValidationException::withMessages(['operation' => $melding]);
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
