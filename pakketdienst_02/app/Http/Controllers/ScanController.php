<?php

namespace App\Http\Controllers;

use App\Models\Shipment;
use App\Services\Shipments\ShipmentWorkflow;
use App\Services\Shipments\TrackingCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ScanController extends Controller
{
    public function index(Request $request, ShipmentWorkflow $workflow)
    {
        $operations = ShipmentWorkflow::operationsFor($request->user());
        $shipment = null;
        $code = $request->query('code');

        if (is_string($code) && preg_match('/^[0-9A-HJKMNP-TV-Z]{16}$/D', $code)) {
            $shipment = Shipment::query()->visibleTo($request->user())
                ->where('tracking_code', $code)->with(['latestScan.status', 'scans', 'courier'])->first();
            if ($shipment && Gate::forUser($request->user())->allows('scan', $shipment)) {
                $operations = $workflow->available($request->user(), $shipment);
            } else {
                $shipment = null;
            }
        }

        return view('shipments.scan', compact('operations', 'shipment'));
    }

    public function store(Request $request, TrackingCode $tracking, ShipmentWorkflow $workflow)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:160'],
            'method' => ['required', Rule::in(['qr', 'handmatig'])],
            'operation' => ['required', Rule::in(array_keys(ShipmentWorkflow::operationsFor($request->user())))],
            'location' => ['required', 'string', 'max:160'],
            'details' => ['nullable', 'string', 'max:500'],
        ]);
        $code = $tracking->decode($data['code'], $data['method']);
        $result = $workflow->record($request->user(), $code, $data['operation'], $data['method'], $data['location'], $data['details'] ?? null);

        return redirect()->route('shipments.show', $result['shipment'])->with('status', $result['duplicate'] ? 'Dubbele scan herkend. De status is niet opnieuw gewijzigd.' : 'Scan verwerkt. De pakketstatus is automatisch bijgewerkt.');
    }
}
