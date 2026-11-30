@extends('layouts.guest')
@section('title', 'Wachtwoord bevestigen')
@section('content')
<div class="auth-centered"><section class="auth-card"><span class="eyebrow">EXTRA BEVEILIGING</span><h1>Bevestig je wachtwoord</h1><p>Voor deze beveiligingsinstelling moet je opnieuw je wachtwoord invoeren.</p><x-flash /><form method="POST" action="{{ route('password.confirm.store') }}" class="form-stack">@csrf<label>Wachtwoord<input name="password" type="password" required autocomplete="current-password" autofocus></label><button class="button primary full">Bevestigen</button></form></section></div>
@endsection
