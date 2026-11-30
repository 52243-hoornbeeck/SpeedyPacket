@extends('layouts.app')
@section('title', 'Overzicht')
@section('content')
@php($user = auth()->user())
<div class="page-heading"><div><span class="eyebrow">JOUW WERKOMGEVING · DEEL 2/5</span><h1>Hallo, {{ $user->name }}</h1><p>Hier zie je je aangemelde en ontvangen pakketten.</p></div><a class="button primary" href="{{ route('shipments.create') }}">＋ Pakket aanmelden</a></div>
<div class="metrics-grid">@foreach($counts as $label => $value)<article class="metric"><span class="metric-icon">{{ $loop->first ? '▤' : ($loop->last ? '✓' : '↗') }}</span><span>{{ $label }}</span><strong>{{ number_format($value, 0, ',', '.') }}</strong><small>Actueel overzicht</small></article>@endforeach</div>
<div class="workspace-banner"><div><span class="eyebrow">PAKKETREGISTRATIE</span><h2>Alles bij elkaar.</h2><p>Zoek je pakket met de unieke Track & Trace-code of maak een nieuw verzendlabel.</p></div><a class="button light" href="{{ route('shipments.lookup') }}">Track & Trace →</a></div>
<section class="panel"><div class="panel-heading"><div><h2>Recente pakketten</h2><p>De laatste zendingen in jouw overzicht.</p></div><a class="text-link" href="{{ route('shipments.index') }}">Alle pakketten →</a></div>@include('shipments.table', ['shipments' => $shipments])</section>
@endsection
