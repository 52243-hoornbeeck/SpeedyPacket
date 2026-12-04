<?php

namespace App\Policies;

use App\Models\Pakket;
use App\Models\User;

class ShipmentPolicy
{
    public function view(User $user, Pakket $shipment): bool
    {
        if (! $user->is_active || ! $user->hasVerifiedEmail()) {
            return false;
        }

        return Pakket::query()->visibleTo($user)->whereKey($shipment->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->hasVerifiedEmail() && ($user->hasRole('klant') || $user->hasRole('distributie'));
    }

    public function update(User $user, Pakket $shipment): bool
    {
        return $user->hasRole('distributie') && $this->view($user, $shipment)
            && in_array($shipment->latestScan?->status_code, ['aangemeld', 'wordt_ingepakt', 'klaar_voor_ophalen', 'opgehaald', 'binnengekomen', 'dc_geregistreerd'], true);
    }

    public function assign(User $user, Pakket $shipment): bool
    {
        if (! $user->hasRole('distributie') || ! $this->view($user, $shipment)) {
            return false;
        }

        $current = $shipment->latestScan?->status_code;
        if (in_array($current, ['afgeleverd', 'afgeleverd_buren', 'retour_distributie', 'retour_ontvangen'], true)) {
            return false;
        }
        if (in_array($current, ['met_koerier', 'onderweg_ontvanger', 'niet_thuis', 'naar_verzamelpunt', 'niet_leverbaar', 'beschadigd', 'retour_aangemeld'], true)) {
            // Herstel bij oudere pakketten een ontbrekende of ongeldige
            // chauffeurstoewijzing zonder de bestaande status te wijzigen.
            // Een geldige toewijzing na overdracht blijft vastliggen.
            return ! $shipment->heeftGeldigeChauffeur();
        }

        return true;
    }

    public function scan(User $user, Pakket $shipment): bool
    {
        return $this->view($user, $shipment) && ($user->hasRole('distributie') || $user->hasRole('koerier')
            || $user->isVerzenderVan($shipment));
    }
}
