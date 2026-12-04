<?php

namespace App\Providers;

use App\Models\BillingClient;
use App\Models\Pakket;
use App\Models\Shipment;
use App\Models\User;
use App\Policies\ShipmentPolicy;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Shipment::class, ShipmentPolicy::class);
        Gate::policy(Pakket::class, ShipmentPolicy::class);

        Event::listen(Verified::class, function (Verified $event): void {
            if ($event->user instanceof User && $event->user->hasRole('klant')) {
                Shipment::whereNull('recipient_id')->where('recipient_email', $event->user->email)
                    ->update(['recipient_id' => $event->user->id]);
            }
        });

        // Ook al uitgegeven tokens van uitgeschakelde accounts worden geweigerd.
        Sanctum::authenticateAccessTokensUsing(
            function (PersonalAccessToken $token, bool $isValid): bool {
                if (! $isValid || $token->expires_at === null) {
                    return false;
                }

                $owner = $token->tokenable;

                if ($owner instanceof BillingClient) {
                    return $owner->is_active && $token->can('billing:export');
                }

                return $owner instanceof User
                    && $owner->is_active
                    && $owner->hasVerifiedEmail()
                    && $owner->hasConfirmedTwoFactorAuthentication();
            },
        );
    }
}
