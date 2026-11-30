<?php

namespace App\Providers;

use App\Models\Shipment;
use App\Models\User;
use App\Policies\ShipmentPolicy;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Shipment::class, ShipmentPolicy::class);

        // Een ontvanger wordt uitsluitend gekoppeld nadat diens e-mailadres is bevestigd.
        Event::listen(Verified::class, function (Verified $event): void {
            if ($event->user instanceof User && $event->user->hasRole('klant')) {
                Shipment::whereNull('recipient_id')->where('recipient_email', $event->user->email)
                    ->update(['recipient_id' => $event->user->id]);
            }
        });
    }
}
