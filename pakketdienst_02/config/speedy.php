<?php

return [
    'billing' => [
        // Pull is de bestaande API-koppeling. Push ondersteunt een contract met een externe ontvanger.
        'mode' => env('BILLING_MODE', 'pull'),
        'push_url' => env('BILLING_PUSH_URL'),
        'push_token' => env('BILLING_PUSH_TOKEN'),
        'push_client_id' => env('BILLING_PUSH_CLIENT_ID'),
    ],
];
