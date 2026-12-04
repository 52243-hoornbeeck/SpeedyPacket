<?php

namespace App\Services\Billing;

use App\Models\BillingClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;

class BillingPush
{
    public function __construct(private BillingExportService $exports) {}

    public function dispatch(): int
    {
        if (config('speedy.billing.mode') !== 'push') {
            return 0;
        }
        $url = config('speedy.billing.push_url');
        $token = config('speedy.billing.push_token');
        $client = BillingClient::whereKey(config('speedy.billing.push_client_id'))->where('is_active', true)->first();
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https' || ! filled($token) || ! $client) {
            throw new \RuntimeException('Stel eerst een HTTPS-facturatie-URL, token en actieve client in.');
        }

        $lock = Cache::lock('speedy:billing-push', 180);
        if (! $lock->get()) {
            return 0;
        }

        $count = 0;
        try {
            foreach ($this->exports->pending()->orderBy('id')->limit(20)->get() as $shipment) {
                // De sleutel blijft gelijk bij een mislukte verbinding of een herhaalde poging.
                $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'speedypackage:delivery:'.$shipment->tracking_code)->toString();
                try {
                    $reply = Http::withToken($token)->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(6)
                        ->withHeaders(['Idempotency-Key' => $key])->post($url, ['request_key' => $key, 'shipments' => [$this->exports->packageData($shipment)]]);

                    if (! $reply->successful() || $reply->json('accepted') !== true || $reply->json('request_key') !== $key) {
                        Log::warning('Facturatie wacht op bevestiging.', ['shipment_id' => $shipment->id]);
                        continue;
                    }

                    $this->exports->confirmPush($client, $key, $shipment->id);
                    if ($reply->json('invoiced') === true) {
                        $this->exports->bevestigFacturen($client, $key, [$shipment->tracking_code]);
                    }
                    $count++;
                } catch (\Throwable) {
                    Log::warning('Facturatie wordt opnieuw geprobeerd.', ['shipment_id' => $shipment->id]);
                }
            }
        } finally {
            $lock->release();
        }

        return $count;
    }
}
