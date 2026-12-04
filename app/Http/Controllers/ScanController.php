<?php

namespace App\Http\Controllers;

use App\Enums\AfleverLocatie;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Shipments\ShipmentWorkflow;
use App\Services\Shipments\TrackingCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ScanController extends Controller
{
    private const SELECTION_KEY = 'speedy.scan_selection';

    public function index(Request $request, ShipmentWorkflow $workflow, TrackingCode $tracking)
    {
        $user = $request->user();
        $operations = [];
        $shipment = null;
        $code = $request->query('code');
        $lookupError = null;

        if (is_string($code) && $code !== '') {
            $code = strtoupper(preg_replace('/\s+/', '', $code));
            if (preg_match('/^[0-9A-HJKMNP-TV-Z]{16}$/D', $code)) {
                $shipment = $this->scanbaarPakket($user, $code);
            }
            if ($shipment === null) {
                $lookupError = 'Pakket niet gevonden of niet beschikbaar om met jouw account te scannen.';
            }
        }

        $oldCode = $request->old('code');
        $inputCode = is_string($oldCode) ? mb_substr($oldCode, 0, 160) : (is_string($code) ? mb_substr($code, 0, 160) : '');
        $scanMethod = $request->old('method') === 'qr' || str_starts_with($inputCode, 'SP1:') ? 'qr' : 'handmatig';
        $scanCode = null;
        if ($shipment !== null) {
            $operations = $workflow->available($user, $shipment);
            $scanMethod = 'handmatig';
            $scanCode = $shipment->tracking_code;
            // De eerder gelezen, ondertekende QR-code blijft gedurende
            // deze selectie beschikbaar in de sessie, nooit in de URL.
            $selection = $request->session()->get(self::SELECTION_KEY, []);
            if (is_array($selection)
                && ($selection['user_id'] ?? null) === $user->id
                && ($selection['tracking_code'] ?? null) === $shipment->tracking_code
                && ($selection['expires_at'] ?? 0) > now()->timestamp
                && ($selection['method'] ?? null) === 'qr'
                && is_string($selection['code'] ?? null)) {
                try {
                    if ($tracking->decode($selection['code'], 'qr') === $shipment->tracking_code) {
                        $scanMethod = 'qr';
                        $scanCode = $selection['code'];
                    }
                } catch (ValidationException) {
                    $request->session()->forget(self::SELECTION_KEY);
                }
            }
        } else {
            // Een nieuwe selectie mag nooit de code van een eerder pakket
            // overnemen. Er worden nog geen scanhandelingen aangeboden.
            $request->session()->forget(self::SELECTION_KEY);
        }

        $requested = $request->old('operation', $request->query('operation'));
        $preferredOperation = is_string($requested) && array_key_exists($requested, ShipmentWorkflow::operationsFor($user)) ? $requested : null;
        $chosenOperation = $preferredOperation !== null && array_key_exists($preferredOperation, $operations)
            ? $preferredOperation : (count($operations) === 1 ? array_key_first($operations) : null);
        $volgendeStappen = $shipment !== null ? $workflow->volgendeStappen($shipment) : [];

        return view('shipments.scan', compact('operations', 'shipment', 'lookupError', 'inputCode', 'scanMethod', 'scanCode', 'preferredOperation', 'chosenOperation', 'volgendeStappen'));
    }

    public function selectShipment(Request $request, TrackingCode $tracking, ShipmentWorkflow $workflow)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:160'],
            'method' => ['required', Rule::in(['qr', 'handmatig'])],
            'operation' => ['nullable', 'string', 'max:32'],
        ]);
        $user = $request->user();
        $code = $tracking->decode($data['code'], $data['method']);
        $shipment = $this->scanbaarPakket($user, $code);
        if ($shipment === null) {
            throw ValidationException::withMessages(['code' => 'Pakket niet gevonden of niet beschikbaar om met jouw account te scannen.']);
        }

        $request->session()->put(self::SELECTION_KEY, [
            'user_id' => $user->id,
            'tracking_code' => $code,
            'method' => $data['method'],
            'code' => $data['method'] === 'qr' ? trim($data['code']) : $code,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);
        $parameters = ['code' => $code];
        $operations = $workflow->available($user, $shipment);
        if (isset($data['operation']) && array_key_exists($data['operation'], $operations)) {
            $parameters['operation'] = $data['operation'];
        }

        return redirect()->route('scans.index', $parameters);
    }

    private function scanbaarPakket(User $user, string $code): ?Shipment
    {
        $shipment = Shipment::query()->visibleTo($user)->where('tracking_code', $code)
            ->with(['latestScan.status', 'scans', 'courier'])->first();

        return $shipment !== null && Gate::forUser($user)->allows('scan', $shipment) ? $shipment : null;
    }

    public function store(Request $request, TrackingCode $tracking, ShipmentWorkflow $workflow)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:160'],
            'method' => ['required', Rule::in(['qr', 'handmatig'])],
            'operation' => ['required', Rule::in(array_keys(ShipmentWorkflow::operationsFor($request->user())))],
            'location' => ['required', 'string', 'max:160'],
            'details' => ['nullable', 'string', 'max:500'],
            'delivery_location_kind' => ['nullable', Rule::enum(AfleverLocatie::class)],
            'signature_data' => ['nullable', 'string', 'max:160000'],
        ]);
        $code = $tracking->decode($data['code'], $data['method']);
        $result = $workflow->record($request->user(), $code, $data['operation'], $data['method'], $data['location'], $data['details'] ?? null, $data['delivery_location_kind'] ?? null, $data['signature_data'] ?? null);
        $request->session()->forget(self::SELECTION_KEY);

        return redirect()->route('shipments.show', $result['shipment'])->with('status', $result['duplicate'] ? 'Dubbele scan herkend. De status is niet opnieuw gewijzigd.' : 'Scan verwerkt. De pakketstatus is automatisch bijgewerkt.');
    }
}
