<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\Laravel\Fortify\Contracts\TwoFactorLoginResponse::class, \App\Http\Responses\TwoFactorLoginResponse::class);
        $this->app->singleton(\Laravel\Fortify\Contracts\TwoFactorConfirmedResponse::class, \App\Http\Responses\TwoFactorConfirmedResponse::class);
    }

    public function boot(): void
    {
        Fortify::loginView(fn () => view('auth.login'));
        Fortify::registerView(fn () => view('auth.register'));
        Fortify::requestPasswordResetLinkView(fn () => view('auth.forgot-password'));
        Fortify::resetPasswordView(fn (Request $request) => view('auth.reset-password', ['request' => $request]));
        Fortify::verifyEmailView(fn () => view('auth.verify-email'));
        Fortify::confirmPasswordView(fn () => view('auth.confirm-password'));
        Fortify::twoFactorChallengeView(fn () => view('auth.two-factor-challenge'));

        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        // Gebruik de bestaande gebruikersprovider en weiger uitgeschakelde accounts.
        Fortify::authenticateUsing(function (Request $request): ?User {
            $provider = Auth::guard('web')->getProvider();

            $credentials = [
                'email' => Str::lower(trim($request->string('email')->toString())),
                'password' => $request->input('password'),
                'is_active' => true,
            ];

            $user = $provider->retrieveByCredentials($credentials);

            if (! $user instanceof User || ! $provider->validateCredentials($user, $credentials)) {
                return null;
            }

            $provider->rehashPasswordIfRequired($user, $credentials);

            return $user;
        });

        // Begrens pogingen op zowel het e-mailadres als het IP-adres.
        RateLimiter::for('login', function (Request $request): array {
            $email = Str::lower(trim($request->string('email')->toString()));

            return [
                Limit::perMinute(5)->by($email.'|'.$request->ip()),
                Limit::perMinute(30)->by('ip:'.$request->ip()),
            ];
        });

        // Begrens ook het raden van codes tijdens de tweede inlogstap.
        RateLimiter::for('two-factor', function (Request $request): array {
            return [
                Limit::perMinute(5)->by('account:'.$request->session()->get('login.id')),
                Limit::perMinute(30)->by('ip:'.$request->ip()),
            ];
        });
    }
}
