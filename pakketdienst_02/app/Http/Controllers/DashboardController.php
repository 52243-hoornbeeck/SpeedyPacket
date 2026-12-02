<?php

namespace App\Http\Controllers;

use App\Models\Shipment;
use App\Models\User;
use App\Services\Traffic\VerkeersService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, VerkeersService $verkeer)
    {
        $user = $request->user();

        if ($user->hasRole('beheerder')) {
            return view('dashboard', [
                'counts' => ['Gebruikers' => User::count(), 'Actieve accounts' => User::where('is_active', true)->count(), 'Met 2FA' => User::whereNotNull('two_factor_confirmed_at')->count()],
                'shipments' => collect(), 'traffic' => collect(),
            ]);
        }

        $query = Shipment::query()->visibleTo($user);
        $counts = [
            'Pakketten' => (clone $query)->count(),
            'Onderweg' => (clone $query)->whereHas('latestScan', fn ($q) => $q->whereNotIn('status_code', ['afgeleverd', 'afgeleverd_buren', 'retour_distributie', 'retour_aangemeld', 'retour_ontvangen', 'niet_leverbaar', 'beschadigd']))->count(),
            'Afgeleverd' => (clone $query)->whereHas('latestScan', fn ($q) => $q->whereIn('status_code', ['afgeleverd', 'afgeleverd_buren']))->count(),
        ];

        $shipments = $query->with(['latestScan.status', 'region', 'billingExportItem'])->latest('id')->limit(8)->get();
        $traffic = $user->hasRole('koerier') ? $verkeer->haalWegafsluitingenOp($user->courier_region_code) : collect();

        return view('dashboard', compact('counts', 'shipments', 'traffic'));
    }
}
