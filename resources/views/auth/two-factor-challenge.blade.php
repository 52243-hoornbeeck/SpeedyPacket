@extends('layouts.guest')
@section('title', 'Beveiligingscode')
@section('content')
<div class="auth-centered"><section class="auth-card"><span class="feature-icon">✓</span><span class="eyebrow">STAP 2 VAN 2</span><h1>Je beveiligingscode</h1><p>Voer de zescijferige code uit je authenticator-app in.</p><x-flash /><form method="POST" action="{{ route('two-factor.login.store') }}" class="form-stack">@csrf<label>Beveiligingscode<input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code" placeholder="000000" autofocus></label><button class="button primary full">Veilig inloggen</button></form>
<details class="recovery"><summary>Geen toegang tot je authenticator?</summary><form method="POST" action="{{ route('two-factor.login.store') }}" class="form-stack">@csrf<label>Eenmalige herstelcode<input name="recovery_code" required autocomplete="off"></label><button class="button secondary full">Herstelcode gebruiken</button></form></details></section></div>
@endsection
