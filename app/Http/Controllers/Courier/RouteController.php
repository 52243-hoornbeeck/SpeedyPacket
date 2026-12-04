<?php

namespace App\Http\Controllers\Courier;

use App\Http\Controllers\Controller;
use App\Models\Region;
use App\Models\Shipment;
use App\Models\Verkeersimport;
use App\Models\Wegafsluiting;
use App\Services\Traffic\NdwFeedFout;
use App\Services\Traffic\NdwWegafsluitingen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class RouteController extends Controller
{
    public function index(Request $request, NdwWegafsluitingen $ndw)
    {
        $filters = $this->filters($request);
        $user = $request->user();
        $rayon = $filters['rayon'] ?? $user->courier_region_code;
        $roads = $this->routeWegen($filters['wegen'] ?? '');
        $demoBeschikbaar = app()->environment('local', 'testing');
        $demo = $demoBeschikbaar && (bool) ($filters['demo'] ?? false);
        $imports = [];
        foreach (['ndw', 'ndw_planning'] as $source) {
            $imports[$source] = Verkeersimport::where('source', $source)->latest('id')->first();
        }

        $query = $demo
            ? Wegafsluiting::actueel()->where('source', 'demo')->where('region_code', $rayon)
            : $this->ndwMeldingen();

        // NDW is landelijk. Het rayon bepaalt de eigen pakketten, niet
        // welke landelijke straatnamen een chauffeur mag opzoeken.
        $closures = ($demo || $roads !== []) ? $this->zoekMeldingen($query, $roads) : collect();
        $wegnamen = ! $demo && $closures->isEmpty()
            ? (clone $query)->whereNotNull('road_name')->where('road_name', '<>', '')
                ->orderBy('road_name')->distinct()->limit(24)->pluck('road_name')
            : collect();
        $wachtTot = $ndw->wachtTot();

        // Het rayonfilter voor openbaar verkeer verleent nooit pakketrechten.
        $stops = Shipment::query()->visibleTo($user)->where('recipient_region_code', $rayon)
            ->whereHas('latestScan', fn ($query) => $query->whereNotIn('status_code', [
                'afgeleverd', 'afgeleverd_buren', 'retour_distributie', 'retour_ontvangen',
                'retour_aangemeld', 'niet_leverbaar', 'beschadigd',
            ]))->with(['latestScan.status', 'region'])->orderBy('recipient_postcode')->orderBy('id')->get();
        $regions = Region::orderBy('name')->get();

        return view('courier.route', compact(
            'regions', 'rayon', 'roads', 'demo', 'demoBeschikbaar', 'imports',
            'closures', 'wegnamen', 'wachtTot', 'stops'
        ));
    }

    private function ndwMeldingen(): Builder
    {
        return Wegafsluiting::whereIn('source', ['ndw', 'ndw_planning'])->where('is_current', true)
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now())
                ->orWhere(fn ($planning) => $planning->where('source', 'ndw_planning')->where('starts_at', '<=', now()->addDays(7))));
    }

    private function zoekMeldingen(Builder $query, array $roads): Collection
    {
        $results = collect();
        $roadKeys = array_map(fn ($weg) => Wegafsluiting::wegSleutel($weg), $roads);
        foreach ($query->lazyById(500) as $melding) {
            $rank = $roads === [] ? 3 : 0;
            $match = [];
            $basis = '';
            $naamSleutel = Wegafsluiting::wegSleutel($melding->road_name ?? '');
            foreach ($roadKeys as $i => $key) {
                if ($key !== '' && $key === $naamSleutel) {
                    $score = $melding->road_source === 'ndw-locatietekst' ? 2 : 3;
                    $label = match ($melding->road_source) {
                        'ndw-vild' => 'Weg uit NDW-locatietabel (VILD)',
                        'ndw-locatietekst' => 'Wegnummer in NDW-locatieomschrijving',
                        default => 'Wegnaam of wegnummer uit bron',
                    };
                } elseif (Wegafsluiting::bevatWeg($melding->location_text ?? $melding->location_label ?? '', $key)) {
                    $score = 2;
                    $label = 'Naam in NDW-locatieomschrijving';
                } elseif (Wegafsluiting::bevatWeg($melding->description, $key)) {
                    $score = 1;
                    $label = 'Mogelijke overeenkomst in toelichting; dit kan ook een omleidingsweg zijn';
                } else {
                    continue;
                }
                $match[] = $roads[$i];
                if ($score > $rank) {
                    $rank = $score;
                    $basis = $label;
                }
            }
            if ($rank === 0) {
                continue;
            }

            // Dezelfde bronmelding kan een wegnummer én een straatnaam
            // hebben. Toon één kaart, met alle ingevoerde overeenkomsten.
            $identity = $melding->source.':'.($melding->record_key ?? $melding->source_key);
            $previous = $results->get($identity);
            if ($previous !== null) {
                $match = array_values(array_unique([...$previous->matched_roads, ...$match]));
                if ($previous->match_rank >= $rank) {
                    $previous->matched_roads = $match;
                    continue;
                }
            }
            $melding->match_rank = $rank;
            $melding->match_basis = $basis;
            $melding->matched_roads = $match;
            $results->put($identity, $melding);
        }

        return $results->sortBy([
            ['match_rank', 'desc'],
            ['road_name', 'asc'],
            ['id', 'asc'],
        ])->values();
    }

    public function refresh(Request $request, NdwWegafsluitingen $ndw)
    {
        $filters = $this->filters($request);
        unset($filters['demo']);
        $source = $request->validate(['bron' => ['nullable', 'in:actueel,planning']])['bron'] ?? 'actueel';
        $name = $source === 'planning' ? 'NDW-planning' : 'Actuele NDW-afsluitingen';
        try {
            $import = $source === 'planning' ? $ndw->vernieuwPlanning() : $ndw->vernieuw();
            return redirect()->route('courier.route', $filters)->with('status', $name.' bijgewerkt: '.$import->record_count.' wegaanduidingen/meldingen.');
        } catch (NdwFeedFout $error) {
            return redirect()->route('courier.route', $filters)
                ->withErrors(['verkeer' => $name.': '.$error->getMessage().' Een eventuele eerdere import blijft beschikbaar met de bijbehorende datum.']);
        } catch (\Throwable) {
            return redirect()->route('courier.route', $filters)
                ->withErrors(['verkeer' => $name.' kon nu niet worden bijgewerkt. Een eventuele eerdere import blijft beschikbaar met de bijbehorende datum.']);
        }
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'rayon' => ['nullable', 'string', 'exists:regions,code'],
            'wegen' => ['nullable', 'string', 'max:1000'],
            'demo' => ['nullable', 'boolean'],
        ]);
    }

    private function routeWegen(string $invoer): array
    {
        $wegen = array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/u', $invoer, -1, PREG_SPLIT_NO_EMPTY))));
        if (count($wegen) > 25 || collect($wegen)->contains(fn ($weg) => mb_strlen($weg) > 120 || Wegafsluiting::wegSleutel($weg) === '')) {
            throw ValidationException::withMessages(['wegen' => 'Gebruik maximaal 25 geldige wegnamen van ieder maximaal 120 tekens.']);
        }
        $uniek = [];
        foreach ($wegen as $weg) {
            $uniek[Wegafsluiting::wegSleutel($weg)] = $weg;
        }
        return array_values($uniek);
    }
}

