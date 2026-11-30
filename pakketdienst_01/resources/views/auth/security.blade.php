@extends('layouts.guest')
@section('title', 'Tweestapsverificatie')
@section('content')
@php($user = auth()->user())
<div class="auth-centered security-wrap"><section class="auth-card"><span class="feature-icon">✓</span><span class="eyebrow">BEVEILIG JE ACCOUNT</span><h1>Tweestapsverificatie</h1><x-flash />
@if($user->hasConfirmedTwoFactorAuthentication())
    <div class="notice success">Tweestapsverificatie is actief. Bij elke nieuwe login heb je een beveiligingscode nodig.</div>
    <h3>Herstelcodes</h3><p>Bewaar deze eenmalige codes veilig, bijvoorbeeld in je wachtwoordmanager. Deel ze met niemand.</p>
    <div class="recovery-grid">@foreach($user->recoveryCodes() as $code)<code>{{ $code }}</code>@endforeach</div>
    <form method="POST" action="{{ route('two-factor.regenerate-recovery-codes') }}" class="form-stack">@csrf<button class="button secondary" type="submit">Nieuwe herstelcodes maken</button></form>
    <a href="{{ route('dashboard') }}" class="button primary full spacing-top">Naar mijn dashboard →</a>
@elseif($user->two_factor_secret)
    <p>Open een authenticator-app op je telefoon. Scan deze QR-code, of voeg de geheime sleutel handmatig toe.</p>
    <div class="qr-box">{!! $user->twoFactorQrCodeSvg() !!}</div>
    <details class="recovery"><summary>Geheime sleutel handmatig invoeren</summary><code class="break-code">{{ \Laravel\Fortify\Fortify::currentEncrypter()->decrypt($user->two_factor_secret) }}</code></details>
    <form method="POST" action="{{ route('two-factor.confirm') }}" class="form-stack">@csrf<label>Code uit je authenticator<input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required placeholder="000000"></label><button class="button primary full">Beveiliging activeren</button></form>
@else
    <p>Een wachtwoord alleen is niet genoeg. Gebruik een authenticator-app (bijvoorbeeld Microsoft Authenticator of Google Authenticator) om een extra code te genereren.</p>
    <form method="POST" action="{{ route('two-factor.enable') }}" class="form-stack">@csrf<button class="button primary full">Tweestapsverificatie instellen →</button></form>
@endif</section></div>
@endsection
