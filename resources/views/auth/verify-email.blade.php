@extends('layouts.guest')
@section('title', 'E-mailadres bevestigen')
@section('content')
<div class="auth-centered"><section class="auth-card"><span class="feature-icon">✉</span><h1>Bevestig je e-mailadres</h1><p>Open de link in de bevestigingsmail. Zo koppelen we alleen pakketten aan het juiste account.</p><x-flash />
<form method="POST" action="{{ route('verification.send') }}" class="form-stack">@csrf<button class="button primary full">Verstuur de bevestigingsmail opnieuw</button></form>
@if(app()->isLocal() && config('mail.default') === 'log')<div class="notice info">Lokale ontwikkelmodus: de mail komt in <code>storage/logs/laravel.log</code> terecht. Gebruik de link uit jouw eigen verificatiemail.</div>@endif</section></div>
@endsection
