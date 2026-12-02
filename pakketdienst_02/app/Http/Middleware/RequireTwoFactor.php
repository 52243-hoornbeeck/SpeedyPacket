<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->hasConfirmedTwoFactorAuthentication()) {
            return redirect()->route('security.setup')->with('status', 'Activeer eerst tweestapsverificatie.');
        }

        abort_unless((string) $request->session()->get('speedy.2fa_user') === (string) $request->user()->id, 403);

        return $next($request);
    }
}
