<?php

namespace App\Services\Billing;

use App\Models\BillingClient;
use App\Models\BillingExport;
use App\Models\BillingExportItem;
use App\Models\Shipment;
use App\Services\Shipments\ShipmentWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class BillingExportService
{
    public function pending(): Builder
    {
        return Shipment::whereNull('demo_key')->whereHas('latestScan', fn ($query) => $query->whereIn('status_code', ShipmentWorkflow::DELIVERED))
            ->whereDoesntHave('billingExportItem');
    }

    public function export(BillingClient $client, string $requestKey, int $limit): array
    {
        return DB::transaction(function () use ($client, $requestKey, $limit): array {
            $lockedClient = BillingClient::whereKey($client->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedClient->is_active, 403);
            $existing = BillingExport::where('billing_client_id', $client->id)->where('request_key', $requestKey)->first();
            if ($existing) {
                return $this->response($existing);
            }

            $shipments = $this->pending()->orderBy('id')->limit($limit)->lockForUpdate()->get();
            $export = BillingExport::create(['billing_client_id' => $client->id, 'request_key' => $requestKey]);
            foreach ($shipments as $shipment) {
                $this->addItem($export, $shipment);
            }

            return $this->response($export);
        }, 3);
    }

    // Een exportregel verwijst naar het daadwerkelijke aflevergebeurtenis via de bestaande vreemde sleutel.
    private function addItem(BillingExport $export, Shipment $shipment): void
    {
        $delivery = $shipment->latestScan()->first();
        if ($shipment->demo_key || ! $delivery || ! in_array($delivery->status_code, ShipmentWorkflow::DELIVERED, true)
            || BillingExportItem::whereKey($shipment->id)->lockForUpdate()->first()) {
            return;
        }

        $item = new BillingExportItem(['shipment_id' => $shipment->id, 'billing_export_id' => $export->id]);
        $item->forceFill([
            'required_status' => $delivery->status_code,
            'factuur_id' => Uuid::uuid5($shipment->pakket_id, 'facturatie')->toString(),
        ])->save();
    }

    /**
     * Alleen de facturatieclient die de levering ontvangen heeft, kan de
     * daadwerkelijke verwerking bevestigen. Herhaling verandert niets.
     */
    public function bevestigFacturen(BillingClient $client, string $requestKey, array $trackingCodes): int
    {
        return DB::transaction(function () use ($client, $requestKey, $trackingCodes): int {
            $lockedClient = BillingClient::whereKey($client->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedClient->is_active, 403);
            $export = BillingExport::where('billing_client_id', $client->id)
                ->where('request_key', $requestKey)->lockForUpdate()->firstOrFail();
            $items = $export->items()->whereHas('shipment', fn ($query) => $query->whereIn('tracking_code', $trackingCodes))
                ->with('shipment.latestScan')->lockForUpdate()->get();

            if ($items->count() !== count(array_unique($trackingCodes))
                || $items->contains(fn ($item) => ! $item->shipment->isDelivered())) {
                throw ValidationException::withMessages(['tracking_codes' => 'Bevestig uitsluitend afgeleverde pakketten uit deze eigen export.']);
            }

            foreach ($items as $item) {
                if ($item->confirmed_at === null) {
                    $item->forceFill(['confirmed_at' => now()])->save();
                }
            }

            return $items->count();
        }, 3);
    }

    public function confirmPush(BillingClient $client, string $requestKey, int $shipmentId): void
    {
        DB::transaction(function () use ($client, $requestKey, $shipmentId): void {
            $locked = BillingClient::whereKey($client->id)->lockForUpdate()->firstOrFail();
            $shipment = Shipment::whereKey($shipmentId)->lockForUpdate()->firstOrFail();
            if (! $locked->is_active || $shipment->demo_key || ! in_array($shipment->latestScan?->status_code, ShipmentWorkflow::DELIVERED, true)
                || $shipment->billingExportItem !== null) {
                return;
            }
            $export = BillingExport::firstOrCreate(['billing_client_id' => $client->id, 'request_key' => $requestKey]);
            $this->addItem($export, $shipment);
        }, 3);
    }

    public function packageData(Shipment $shipment): array
    {
        $delivery = $shipment->scans()->whereIn('status_code', ShipmentWorkflow::DELIVERED)->orderByDesc('id')->first();

        return [
            'tracking_code' => $shipment->tracking_code,
            'sender_reference' => $shipment->sender_id,
            'region' => $shipment->recipient_region_code,
            'weight_grams' => $shipment->weight_grams,
            'length_cm' => $shipment->length_cm,
            'width_cm' => $shipment->width_cm,
            'height_cm' => $shipment->height_cm,
            'package_type' => $shipment->package_type,
            'delivered_at' => $delivery?->occurred_at?->toIso8601String(),
            'delivery_status' => $delivery?->status_code,
        ];
    }

    private function response(BillingExport $export): array
    {
        $items = $export->items()->with('shipment')->orderBy('shipment_id')->get();

        return ['export_id' => $export->id, 'request_key' => $export->request_key, 'shipments' => $items->map(fn (BillingExportItem $item) => $this->packageData($item->shipment))->values()->all()];
    }
}
