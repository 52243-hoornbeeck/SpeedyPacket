<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BillingClient;
use App\Services\Billing\BillingExportService;
use Illuminate\Http\Request;

class BillingController extends Controller
{
    public function __invoke(Request $request, BillingExportService $exports)
    {
        $client = $request->user();
        abort_unless(config('speedy.billing.mode') === 'pull', 403);
        abort_unless($client instanceof BillingClient && $client->is_active && $client->tokenCan('billing:export'), 403);
        $data = $request->validate(['request_key' => ['required', 'uuid'], 'limit' => ['nullable', 'integer', 'between:1,100']]);

        return response()->json($exports->export($client, strtolower($data['request_key']), $data['limit'] ?? 50));
    }

    public function bevestig(Request $request, BillingExportService $exports)
    {
        $client = $request->user();
        abort_unless($client instanceof BillingClient && $client->is_active && $client->tokenCan('billing:export'), 403);
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'tracking_codes' => ['required', 'array', 'min:1', 'max:100'],
            'tracking_codes.*' => ['required', 'string', 'distinct', 'regex:/^[0-9A-HJKMNP-TV-Z]{16}$/D'],
        ]);

        return response()->json(['confirmed_count' => $exports->bevestigFacturen(
            $client, strtolower($data['request_key']), $data['tracking_codes'],
        )]);
    }
}
