<?php

namespace App\Http\Controllers;

use App\Models\Shipment;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $query = Shipment::query()->visibleTo($user);
        $counts = [
            'Pakketten' => (clone $query)->count(),
            'Verzonden' => (clone $query)->where('sender_id', $user->id)->count(),
            'Voor mij' => (clone $query)->where(function ($recipients) use ($user) {
                $recipients->where('recipient_id', $user->id)
                    ->orWhere(fn ($unlinked) => $unlinked->whereNull('recipient_id')->where('recipient_email', $user->email));
            })->count(),
        ];
        $shipments = $query->with(['latestScan.status', 'region'])->latest('id')->limit(8)->get();

        return view('dashboard', compact('counts', 'shipments'));
    }
}
