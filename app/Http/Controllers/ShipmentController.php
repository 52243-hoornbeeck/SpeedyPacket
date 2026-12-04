<?php

namespace App\Http\Controllers;

use App\Enums\PakketStatus;
use App\Models\Region;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Shipments\ShipmentRegistration;
use App\Services\Shipments\ShipmentWorkflow;
use App\Services\Shipments\TrackingCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ShipmentController extends Controller
{
    public function index(Request $request, ShipmentWorkflow $workflow)
    {
        $user = $request->user();
        $roleOperations = ShipmentWorkflow::operationsFor($user);
        $filters = $request->validate([
            'region' => ['nullable', 'string', 'exists:regions,code'],
            'code' => ['nullable', 'string', 'max:32'],
            'zoek' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::enum(PakketStatus::class)],
            'pakkettype' => ['nullable', Rule::in(array_keys(ShipmentRegistration::PACKAGE_TYPES))],
            'bezorgoptie' => ['nullable', Rule::in(['brievenbus', 'handtekening', 'geen_handtekening', 'niet_opgegeven'])],
            'richting' => ['nullable', Rule::in(['verzonden', 'ontvangen'])],
            'actie' => ['nullable', 'boolean'],
            'handeling' => ['nullable', 'string', Rule::in(array_keys($roleOperations))],
            'toewijzing' => $user->hasRole('distributie') ? ['nullable', 'string', Rule::in(['ontbreekt', 'geldig'])] : ['prohibited'],
        ]);
        $visible = Shipment::query()->visibleTo($user);
        $totalVisible = (clone $visible)->count();
        $statuses = $this->zichtbareStatussen($visible, $filters['status'] ?? null);
        $query = (clone $visible)->with(['latestScan.status', 'region', 'billingExportItem']);
        $query->when($filters['region'] ?? null, fn ($q, $region) => $q->where('recipient_region_code', $region));
        $query->when($filters['status'] ?? null, fn ($q, $status) => $q->metStatus(PakketStatus::from($status)));
        if (filled($filters['code'] ?? null)) {
            $query->whereLike('tracking_code', '%'.strtoupper(preg_replace('/\s+/', '', $filters['code'])).'%');
        }
        if (filled($filters['zoek'] ?? null)) {
            $zoek = trim($filters['zoek']);
            $compact = strtoupper(preg_replace('/\s+/', '', $zoek));
            // Groepeer de OR-voorwaarden binnen de bestaande zichtbaarheid:
            // geen zoekresultaat mag het eigen pakket-/rayonfilter omzeilen.
            $query->where(function (Builder $search) use ($zoek, $compact): void {
                $search->whereLike('tracking_code', '%'.$compact.'%')
                    ->orWhereLike('recipient_name', '%'.$zoek.'%')
                    ->orWhereLike('sender_name', '%'.$zoek.'%')
                    ->orWhereLike('recipient_city', '%'.$zoek.'%')
                    ->orWhereLike('recipient_postcode', '%'.$compact.'%');
            });
        }
        $query->when($filters['pakkettype'] ?? null, fn ($q, $type) => $q->where('package_type', $type));
        if (isset($filters['bezorgoptie'])) {
            match ($filters['bezorgoptie']) {
                'brievenbus' => $query->where('is_letterbox', true),
                'handtekening' => $query->where('signature_required', true),
                'geen_handtekening' => $query->where('signature_required', false),
                'niet_opgegeven' => $query->where(fn (Builder $q) => $q->whereNull('is_letterbox')->orWhereNull('signature_required')),
            };
        }
        if ($user->hasRole('klant')) {
            if (($filters['richting'] ?? null) === 'verzonden') {
                $query->where('sender_id', $user->id);
            } elseif (($filters['richting'] ?? null) === 'ontvangen') {
                $query->where(fn (Builder $q) => $q->where('recipient_id', $user->id)
                    ->orWhere(fn (Builder $recipient) => $recipient->whereNull('recipient_id')->where('recipient_email', $user->email)));
            }
        }
        if ($user->hasRole('distributie') && isset($filters['toewijzing'])) {
            $query->metGeldigeChauffeur($filters['toewijzing'] === 'geldig');
            if ($filters['toewijzing'] === 'ontbreekt') {
                $query->whereHas('latestScan', fn (Builder $scan) => $scan->whereNotIn('status_code', [
                    'afgeleverd', 'afgeleverd_buren', 'retour_distributie', 'retour_ontvangen',
                ]));
            }
        }
        $handeling = $filters['handeling'] ?? null;
        if ($handeling !== null || (bool) ($filters['actie'] ?? false)) {
            $workflow->metBeschikbareHandelingen($query, $user, $handeling);
        }
        $shipments = $query->orderByDesc('id')->paginate(20)->appends($filters);
        $regions = Region::query()->when($user->hasRole('koerier'), fn ($q) => $q->where('code', $user->courier_region_code))
            ->orderBy('name')->get();

        return view('shipments.index', [
            'shipments' => $shipments, 'regions' => $regions, 'statuses' => $statuses,
            'filters' => $filters, 'totalVisible' => $totalVisible,
            'types' => ShipmentRegistration::PACKAGE_TYPES,
            'roleOperations' => $roleOperations,
            'handelingVoorwaarden' => $handeling !== null ? $workflow->voorwaardenVoor($user, $handeling) : [],
        ]);
    }

    private function zichtbareStatussen(Builder $visible, ?string $selected): array
    {
        // Alleen actuele statussen van de voor dit account zichtbare
        // pakketten, plus de eventuele automatische facturatiestatus.
        $codes = DB::table('shipment_progress')->whereIn('shipment_id', (clone $visible)->select('shipments.id'))
            ->distinct()->pluck('status_code')->all();
        foreach ([PakketStatus::FACTUREERBAAR, PakketStatus::GEFACTUREERD] as $status) {
            if ((clone $visible)->metStatus($status)->exists()) {
                $codes[] = $status->value;
            }
        }
        if ($selected !== null) {
            $codes[] = $selected;
        }

        return array_intersect_key(ShipmentWorkflow::statuses(), array_fill_keys($codes, true));
    }

    public function create(Request $request)
    {
        Gate::authorize('create', Shipment::class);

        return view('shipments.form', ['shipment' => new Shipment, 'editing' => false, 'types' => ShipmentRegistration::PACKAGE_TYPES, 'regions' => Region::orderBy('name')->get()]);
    }

    public function store(Request $request, ShipmentRegistration $registration)
    {
        Gate::authorize('create', Shipment::class);
        $shipment = $registration->create($request->user(), $this->validated($request, $request->user()->hasRole('distributie')));

        return redirect()->route('shipments.show', $shipment)->with('status', $shipment->region_resolution === 'handmatig' ? 'Pakket aangemeld. Het label staat klaar. De handmatig bevestigde provincie moet bij het sorteren worden gecontroleerd.' : 'Pakket aangemeld. Het verzendlabel staat klaar.');
    }

    public function show(Request $request, Shipment $shipment, ShipmentWorkflow $workflow)
    {
        Gate::authorize('view', $shipment);
        $shipment->load(['latestScan.status', 'scans.status', 'scans.user', 'region', 'courier', 'billingExportItem', 'notificaties', 'sorteerlaan.distributiecentrum', 'sorteerlaan.provinciaalCentrum']);
        $operations = $workflow->available($request->user(), $shipment);
        $volgendeStappen = $workflow->volgendeStappen($shipment);
        $couriers = Gate::allows('assign', $shipment) ? User::where('account_role', 'koerier')->where('courier_region_code', $shipment->recipient_region_code)->where('is_active', true)->whereNotNull('email_verified_at')->orderBy('name')->get(['id', 'name']) : collect();
        $qr = Gate::allows('scan', $shipment) ? $shipment->verzendlabel()->qrAfbeelding() : null;

        return view('shipments.show', compact('shipment', 'operations', 'volgendeStappen', 'couriers', 'qr'));
    }

    public function lookup(Request $request, TrackingCode $tracking)
    {
        if (blank($request->query('code'))) {
            return view('shipments.lookup');
        }

        $request->validate(['code' => ['required', 'string', 'max:32']]);
        $code = $tracking->decode($request->query('code'), 'handmatig');
        $shipment = Shipment::query()->visibleTo($request->user())->where('tracking_code', $code)->first();
        if (! $shipment) {
            return view('shipments.lookup', ['notFound' => true]);
        }

        return redirect()->route('shipments.show', $shipment);
    }

    public function edit(Shipment $shipment)
    {
        Gate::authorize('update', $shipment);

        return view('shipments.form', ['shipment' => $shipment, 'editing' => true, 'types' => ShipmentRegistration::PACKAGE_TYPES, 'regions' => Region::orderBy('name')->get()]);
    }

    public function update(Request $request, Shipment $shipment, ShipmentRegistration $registration)
    {
        $updated = $registration->update($request->user(), $shipment, $this->validated($request, false));

        return redirect()->route('shipments.show', $shipment)->with('status', $updated->region_resolution === 'handmatig' ? 'Pakketgegevens bijgewerkt. Controleer de handmatig bevestigde provincie bij het sorteren.' : 'Pakketgegevens bijgewerkt.');
    }

    public function assign(Request $request, Shipment $shipment)
    {
        Gate::authorize('assign', $shipment);
        $data = $request->validate(['courier_id' => ['required', 'integer']]);
        DB::transaction(function () use ($shipment, $data): void {
            $locked = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('assign', $locked);
            $courier = User::whereKey($data['courier_id'])->where('account_role', 'koerier')->where('is_active', true)
                ->whereNotNull('email_verified_at')->where('courier_region_code', $locked->recipient_region_code)->first();
            if (! $courier) {
                throw ValidationException::withMessages(['courier_id' => 'Kies een actieve chauffeur uit hetzelfde rayon.']);
            }
            $locked->forceFill(['courier_id' => $courier->id])->save();
        }, 3);

        return back()->with('status', 'Chauffeur toegewezen. De pakketstatus is niet gewijzigd.');
    }

    public function label(Shipment $shipment, TrackingCode $tracking)
    {
        Gate::authorize('view', $shipment);
        abort_unless(Gate::allows('scan', $shipment), 403);

        return Pdf::loadView('documents.label', ['shipment' => $shipment->load('region'), 'qr' => $tracking->image($shipment->tracking_code)])
            ->setPaper('a5', 'portrait')->download('label-'.$shipment->tracking_code.'.pdf');
    }

    public function returnLabel(Shipment $shipment, TrackingCode $tracking)
    {
        Gate::authorize('view', $shipment);
        abort_unless($shipment->scans()->whereIn('status_code', PakketStatus::retourCodes())->exists(), 422, 'Er is nog geen retourzending geregistreerd.');

        return Pdf::loadView('documents.return', ['shipment' => $shipment->load('scans.status'), 'qr' => $tracking->image($shipment->tracking_code)])
            ->setPaper('a5', 'portrait')->download('retour-'.$shipment->tracking_code.'.pdf');
    }

    private function validated(Request $request, bool $staffRegistration): array
    {
        foreach (['sender_postcode', 'recipient_postcode', 'recipient_email', 'sender_email'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => str_contains($field, 'postcode') ? strtoupper(preg_replace('/\s+/', '', $request->input($field))) : strtolower(trim($request->input($field)))]);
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
        $rules['recipient_email'] = ['required', 'string', 'email:rfc', 'max:254'];
        $rules['fallback_region_code'] = ['nullable', 'string', 'exists:regions,code'];
        $rules['fallback_region_confirmed'] = ['nullable', 'boolean'];
        $rules['weight_grams'] = ['required', 'integer', 'between:1,50000'];
        foreach (['length_cm', 'width_cm', 'height_cm'] as $field) {
            $rules[$field] = ['required', 'numeric', 'between:0.1,300', 'decimal:0,2'];
        }
        $rules['package_type'] = ['required', Rule::in(array_keys(ShipmentRegistration::PACKAGE_TYPES))];
        $rules['is_letterbox'] = ['required', 'boolean'];
        $rules['signature_required'] = ['required', 'boolean'];
        if ($staffRegistration) {
            $rules['sender_email'] = ['required', 'email:rfc', 'max:254'];
        }

        $data = $request->validate($rules, ['*.regex' => 'Gebruik een geldige Nederlandse postcode, bijvoorbeeld 1234 AB.']);
        $data['sender_addition'] = $data['sender_addition'] ?? '';
        $data['recipient_addition'] = $data['recipient_addition'] ?? '';

        return $data;
    }
}
