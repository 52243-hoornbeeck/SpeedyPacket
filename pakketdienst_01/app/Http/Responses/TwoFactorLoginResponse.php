<?php

namespace App\Http\Responses;

use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as Contract;

class TwoFactorLoginResponse implements Contract
{
    public function toResponse($request)
    {
        $user = $request->user();
        if (! $user || ! $user->is_active || ! $user->hasConfirmedTwoFactorAuthentication()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Dit account is niet beschikbaar.']);
        }

        $request->session()->put('speedy.2fa_user', $user->id);

        return $request->wantsJson() ? response()->noContent() : redirect()->intended(route('dashboard'));
    }
}
