@extends('layouts.guest')
@section('title', 'Inloggen')
@section('content')
<div class="auth-wrap"><div class="auth-intro"><span class="eyebrow">WELKOM TERUG</span><h1>Goed je weer<br>te zien.</h1><p>Log in op jouw beveiligde werkruimte. Daarna controleer je je extra beveiligingscode.</p><div class="auth-promise"><span>✓</span> Jouw pakketgegevens blijven van jou.</div></div><section class="auth-card"><h2>Inloggen</h2><p class="muted-text">Gebruik het e-mailadres van je account.</p><x-flash />
<form method="POST" action="{{ route('login.store') }}" class="form-stack">@csrf
    <label>E-mailadres<input name="email" type="email" value="{{ old('email') }}" required autocomplete="username" autofocus></label>
    <label>Wachtwoord<input name="password" type="password" required autocomplete="current-password"></label>
    <a class="text-link" href="{{ route('password.request') }}">Wachtwoord vergeten?</a>
    <button class="button primary full" type="submit">Verder naar beveiligingscode →</button>
</form><p class="auth-switch">Nog geen account? <a href="{{ route('register') }}">Maak een account aan</a></p></section></div>
@endsection
