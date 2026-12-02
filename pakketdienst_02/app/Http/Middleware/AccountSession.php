<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class AccountSession
{
    public function handle(Request $request, Closure $next): Response
    {
        // Elke nieuwe sessie vereist opnieuw een beveiligingscode. Geen remember-me-login.
        if ($request->routeIs('login.store')) {
            $request->merge(['remember' => false]);
            $request->session()->forget('speedy.2fa_user');
        }

        $user = $request->user();
        if ($user && (! $user->is_active || ($user->hasConfirmedTwoFactorAuthentication()
                && (string) $request->session()->get('speedy.2fa_user') !== (string) $user->id))) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'Log opnieuw in met je wachtwoord en beveiligingscode.');
        }

        // 2FA is verplicht, niet optioneel. Herstel loopt via de eenmalige herstelcodes.
        abort_if($request->routeIs('two-factor.disable'), 403, 'Tweestapsverificatie is verplicht.');

        if ($request->routeIs('two-factor.enable', 'two-factor.confirm', 'two-factor.qr-code', 'two-factor.secret-key', 'two-factor.recovery-codes', 'two-factor.regenerate-recovery-codes')
            && $user && ! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        if ($request->routeIs('two-factor.confirm') && $user) {
            $key = 'speedy:confirm-2fa:'.$user->id;
            if (RateLimiter::tooManyAttempts($key, 5)) {
                return back()->withErrors(['code' => 'Te veel pogingen. Wacht een minuut en probeer het opnieuw.']);
            }
            RateLimiter::hit($key, 60);
        }

        $response = $next($request);
        if ($request->user() || $request->routeIs('login', 'register', 'password.*', 'two-factor.*', 'verification.*')) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
