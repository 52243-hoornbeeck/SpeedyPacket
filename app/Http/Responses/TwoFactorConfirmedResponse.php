<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\TwoFactorConfirmedResponse as Contract;

class TwoFactorConfirmedResponse implements Contract
{
    public function toResponse($request)
    {
        $request->session()->regenerate();
        $request->session()->put('speedy.2fa_user', $request->user()->id);

        return $request->wantsJson() ? response()->noContent() : redirect()->route('security.setup')->with('status', 'Tweestapsverificatie is actief. Bewaar je herstelcodes op een veilige plek.');
    }
}
