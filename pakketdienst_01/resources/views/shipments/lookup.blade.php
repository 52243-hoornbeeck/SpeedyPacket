@extends('layouts.app')
@section('title', 'Track & Trace')
@section('content')
<div class="page-heading"><div><span class="eyebrow">PAKKET VOLGEN</span><h1>Track & Trace</h1><p>Vind de actuele status van een pakket dat bij jouw account hoort.</p></div></div>
<section class="panel narrow-panel"><span class="feature-icon">⌕</span><h2>Zoek jouw pakket</h2><p>De unieke code van 16 tekens staat op het verzendlabel en in de Track & Trace-mail.</p>@if($notFound ?? false)<div class="notice error">Geen toegankelijk pakket gevonden. Controleer de code en gebruik het juiste geverifieerde account.</div>@endif<form method="GET" action="{{ route('shipments.lookup') }}" class="form-stack"><label>Track & Trace-code<input name="code" value="{{ old('code', request()->query('code')) }}" maxlength="32" required autocomplete="off" placeholder="Bijvoorbeeld 01AB23CD45EF67GH"></label><button class="button primary full">Pakket zoeken →</button></form></section>
@endsection
