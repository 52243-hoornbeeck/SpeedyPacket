<?php

namespace App\Http\Controllers\Depot;

use App\Http\Controllers\Controller;
use App\Models\Region;
use App\Models\Shipment;

class SortingController extends Controller
{
    public function __invoke()
    {
        $regions = Region::withCount(['shipments as waiting' => fn ($query) => $query->whereHas('latestScan', fn ($scan) => $scan->whereIn('status_code', ['binnengekomen', 'dc_geregistreerd'])),
            'shipments as sorted' => fn ($query) => $query->whereHas('latestScan', fn ($scan) => $scan->whereIn('status_code', ['gesorteerd', 'klaar_voor_transport']))])->orderBy('sorting_bin')->get();
        $waiting = Shipment::whereHas('latestScan', fn ($scan) => $scan->whereIn('status_code', ['binnengekomen', 'dc_geregistreerd']))->with('region')->orderBy('recipient_region_code')->limit(30)->get();

        return view('depot.sorting', compact('regions', 'waiting'));
    }
}
