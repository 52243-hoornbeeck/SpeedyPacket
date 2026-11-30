@extends('layouts.guest')
@section('title', 'Wachtwoord vergeten')
@section('content')
<div class="auth-centered"><section class="auth-card"><span class="eyebrow">ACCOUNT HERSTELLEN</span><h1>Wachtwoord vergeten?</h1><p>Vul je e-mailadres in om een beveiligde herstellink aan te vragen.</p><x-flash />
<form method="POST" action="{{ route('password.email') }}" class="form-stack">@csrf<label>E-mailadres<input name="email" type="email" required value="{{ old('email') }}" autocomplete="email" autofocus></label><button class="button primary full">Herstellink aanvragen</button></form><p class="auth-switch"><a href="{{ route('login') }}">← Terug naar inloggen</a></p></section></div>
@endsection
