<?php

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

return [
    // De Blade-webapp gebruikt de web-guard; de API gebruikt uitsluitend tokens.
    'stateful' => [],
    'guard' => [],

    // Ook wanneer een token een eigen vervaldatum heeft, geldt maximaal één dag.
    'expiration' => 1440,
    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', ''),

    'middleware' => [
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateCsrfToken::class,
    ],
];
