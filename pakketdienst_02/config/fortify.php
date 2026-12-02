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

    // De Blade-authenticatieschermen worden in de volgende bouwfase toegevoegd.
    'views' => true,

    // De bestaande database ondersteunt deze functies zonder extra tabellen.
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
