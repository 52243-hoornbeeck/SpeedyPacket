@extends('layouts.guest')
@section('title', 'Nieuw wachtwoord')
@section('content')
<div class="auth-centered"><section class="auth-card"><span class="eyebrow">ACCOUNT HERSTELLEN</span><h1>Nieuw wachtwoord</h1><x-flash /><form method="POST" action="{{ route('password.update') }}" class="form-stack">@csrf
<input type="hidden" name="token" value="{{ $request->route('token') }}"><label>E-mailadres<input type="email" name="email" value="{{ old('email', $request->query('email')) }}" required autocomplete="email"></label><label>Nieuw wachtwoord<input type="password" name="password" minlength="12" required autocomplete="new-password"></label><label>Herhaal wachtwoord<input type="password" name="password_confirmation" required autocomplete="new-password"></label><button class="button primary full">Wachtwoord opslaan</button></form></section></div>
@endsection
