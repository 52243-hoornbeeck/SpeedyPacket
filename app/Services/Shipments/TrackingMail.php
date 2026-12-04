<?php

namespace App\Services\Shipments;

use App\Mail\TrackingNotification;
use App\Models\Notificatie;
use App\Models\Shipment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class TrackingMail
{
    public function send(Shipment $shipment): bool
    {
        $lock = Cache::lock('speedy:tracking-mail:'.$shipment->id, 60);
        if (! $lock->get()) {
            return false;
        }

        try {
            $shipment->refresh();
            // Fictieve demozendingen verlaten de applicatie niet.
            if ($shipment->demo_key) {
                return false;
            }
            if ($shipment->tracking_mail_sent_at !== null) {
                return true;
            }

            Mail::to($shipment->recipient_email)->send(new TrackingNotification($shipment->tracking_code));
            DB::transaction(function () use ($shipment): void {
                $verzondenOp = now()->startOfSecond();
                $shipment->forceFill(['tracking_mail_sent_at' => $verzondenOp])->save();
                Notificatie::firstOrCreate([
                    'pakket_id' => $shipment->pakket_id,
                    'onderwerp' => 'SpeedyPackage - je pakket volgen',
                    'verzonden_op' => $verzondenOp,
                ]);
            });

            return true;
        } catch (\Throwable) {
            // Geen adres, wachtwoord of andere gevoelige gegevens in het foutlog.
            Log::warning('Track & Trace-mail staat nog in de wachtrij.', ['shipment_id' => $shipment->id]);

            return false;
        } finally {
            $lock->release();
        }
    }
}
