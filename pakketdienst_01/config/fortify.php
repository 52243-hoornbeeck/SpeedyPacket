<?php

use Laravel\Fortify\Features;

return [
    'guard' => 'web',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'lowercase_usernames' => true,
    'home' => '/dashboard',
    'prefix' => '',
    'domain' => null,
    'middleware' => ['web'],

    // Beperk het aantal pogingen voor wachtwoorden en 2FA-codes.
    'limiters' => [
        'login' => 'login',
        'two-factor' => 'two-factor',
    ],

    // Gebruik de Blade-schermen van het klantportaal.
    'views' => true,

    // De eigen lokale database ondersteunt deze authenticatiefuncties.
    'features' => [
        Features::registration(),
        Features::resetPasswords(),
        Features::emailVerification(),
        Features::updateProfileInformation(),
        Features::updatePasswords(),
        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]),
    ],
];
