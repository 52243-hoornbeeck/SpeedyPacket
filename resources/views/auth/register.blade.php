@extends('layouts.guest')
@section('title', 'Account maken')
@section('content')
<div class="auth-wrap"><div class="auth-intro"><span class="eyebrow">START MET VERZENDEN</span><h1>Iedere reis<br>begint hier.</h1><p>Met een klantaccount kun je pakketten aanmelden en je eigen pakketten volgen. Voor medewerkers maakt de beheerder een account aan.</p></div><section class="auth-card"><h2>Account maken</h2><p class="muted-text">Vul je gegevens in. Bevestig daarna je e-mailadres.</p><x-flash />
<form method="POST" action="{{ route('register.store') }}" class="form-stack">@csrf
    <label>Naam<input name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name" autofocus></label>
    <label>E-mailadres<input name="email" type="email" value="{{ old('email') }}" required maxlength="254" autocomplete="email"></label>
    <label>Wachtwoord<input name="password" type="password" minlength="12" maxlength="72" required autocomplete="new-password"><small>Minimaal 12 tekens.</small></label>
    <label>Herhaal wachtwoord<input name="password_confirmation" type="password" minlength="12" maxlength="72" required autocomplete="new-password"></label>
    <button class="button primary full" type="submit">Account aanmaken →</button>
</form><p class="auth-switch">Al geregistreerd? <a href="{{ route('login') }}">Log in</a></p></section></div>
@endsection
