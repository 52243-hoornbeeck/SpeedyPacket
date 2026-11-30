<?php

namespace App\Http\Controllers;

use App\Models\Region;
use App\Models\Shipment;
use App\Services\Shipments\ShipmentRegistration;
use App\Services\Shipments\TrackingCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ShipmentController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'region' => ['nullable', 'string', 'exists:regions,code'],
            'code' => ['nullable', 'string', 'max:32'],
        ]);
        $query = Shipment::query()->visibleTo($request->user())->with(['latestScan.status', 'region']);
        $query->when($filters['region'] ?? null, fn ($q, $region) => $q->where('recipient_region_code', $region));
        $query->when($filters['code'] ?? null, fn ($q, $code) => $q->where('tracking_code', strtoupper(preg_replace('/\s+/', '', $code))));
        $shipments = $query->orderByDesc('id')->paginate(20)->withQueryString();

        return view('shipments.index', ['shipments' => $shipments, 'regions' => Region::orderBy('name')->get(), 'filters' => $filters]);
    }

    public function create(Request $request)
    {
        Gate::authorize('create', Shipment::class);

        return view('shipments.form', [
            'shipment' => new Shipment,
            'types' => ShipmentRegistration::PACKAGE_TYPES,
            'regions' => Region::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, ShipmentRegistration $registration)
    {
        Gate::authorize('create', Shipment::class);
        $shipment = $registration->create($request->user(), $this->validated($request));

        return redirect()->route('shipments.show', $shipment)->with('status',
            $shipment->region_resolution === 'handmatig'
                ? 'Pakket aangemeld. Controleer de handmatig bevestigde provincie.'
                : 'Pakket aangemeld. Het verzendlabel staat klaar.');
    }

    public function show(Shipment $shipment, TrackingCode $tracking)
    {
        Gate::authorize('view', $shipment);
        $shipment->load(['latestScan.status', 'scans.status', 'region']);
        $qr = Gate::allows('label', $shipment) ? $tracking->image($shipment->tracking_code) : null;

        return view('shipments.show', compact('shipment', 'qr'));
    }

    public function lookup(Request $request, TrackingCode $tracking)
    {
        if (blank($request->query('code'))) {
            return view('shipments.lookup');
        }
        $request->validate(['code' => ['required', 'string', 'max:32']]);
        $code = $tracking->decode($request->query('code'), 'handmatig');
        $shipment = Shipment::query()->visibleTo($request->user())->where('tracking_code', $code)->first();

        return $shipment ? redirect()->route('shipments.show', $shipment) : view('shipments.lookup', ['notFound' => true]);
    }

    public function label(Shipment $shipment, TrackingCode $tracking)
    {
        Gate::authorize('label', $shipment);

        return Pdf::loadView('documents.label', [
            'shipment' => $shipment->load('region'),
            'qr' => $tracking->image($shipment->tracking_code),
        ])->setPaper('a5', 'portrait')->download('label-'.$shipment->tracking_code.'.pdf');
    }

    private function validated(Request $request): array
    {
        foreach (['sender_postcode', 'recipient_postcode', 'recipient_email'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => str_contains($field, 'postcode')
                    ? strtoupper(preg_replace('/\s+/', '', $request->input($field)))
                    : strtolower(trim($request->input($field)))]);
            }
        }

        $rules = [];
        foreach (['sender', 'recipient'] as $party) {
            $rules[$party.'_name'] = ['required', 'string', 'max:120'];
            $rules[$party.'_street'] = ['required', 'string', 'max:150'];
            $rules[$party.'_house_number'] = ['required', 'integer', 'min:1', 'max:999999'];
            $rules[$party.'_addition'] = ['nullable', 'string', 'max:20'];
            $rules[$party.'_postcode'] = ['required', 'regex:/^[1-9][0-9]{3}[A-Z]{2}$/D'];
            $rules[$party.'_city'] = ['required', 'string', 'max:100'];
        }
        $rules['recipient_email'] = ['required', 'email:rfc', 'max:254'];
        $rules['fallback_region_code'] = ['nullable', 'string', 'exists:regions,code'];
        $rules['fallback_region_confirmed'] = ['nullable', 'boolean'];
        $rules['weight_grams'] = ['required', 'integer', 'between:1,50000'];
        foreach (['length_cm', 'width_cm', 'height_cm'] as $field) {
            $rules[$field] = ['required', 'numeric', 'between:0.1,300', 'decimal:0,2'];
        }
        $rules['package_type'] = ['required', Rule::in(array_keys(ShipmentRegistration::PACKAGE_TYPES))];

        $data = $request->validate($rules, ['*.regex' => 'Gebruik een geldige Nederlandse postcode, bijvoorbeeld 1234 AB.']);
        $data['sender_addition'] = $data['sender_addition'] ?? '';
        $data['recipient_addition'] = $data['recipient_addition'] ?? '';

        return $data;
    }
}
