<?php

namespace App\Policies;

use App\Models\Shipment;
use App\Models\User;

class ShipmentPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole('klant') && $user->hasVerifiedEmail();
    }

    public function view(User $user, Shipment $shipment): bool
    {
        return Shipment::query()->visibleTo($user)->whereKey($shipment->id)->exists();
    }

    public function label(User $user, Shipment $shipment): bool
    {
        return $this->view($user, $shipment) && (int) $shipment->sender_id === (int) $user->id;
    }
}
