@extends('layouts.app')
@section('title', 'Pakketten')
@section('content')
<div class="page-heading"><div><span class="eyebrow">PAKKETBEHEER</span><h1>{{ auth()->user()->hasRole('koerier') ? 'Mijn bezorgingen' : 'Pakketten' }}</h1><p>Bekijk en filter de pakketten waarvoor je bevoegd bent.</p></div>@if(auth()->user()->hasRole('klant') || auth()->user()->hasRole('distributie'))<a class="button primary" href="{{ route('shipments.create') }}">＋ Pakket aanmelden</a>@endif</div>
<section class="panel"><form method="GET" action="{{ route('shipments.index') }}" class="filters">
    <label>Track & Trace<input name="code" maxlength="32" value="{{ $filters['code'] ?? '' }}" placeholder="16 tekens"></label>
    <label>Provincie<select name="region"><option value="">Alle provincies</option>@foreach($regions as $region)<option value="{{ $region->code }}" @selected(($filters['region'] ?? '') === $region->code)>{{ $region->name }}</option>@endforeach</select></label>
    <label>Status<select name="status"><option value="">Alle statussen</option>@foreach($statuses as $code => [$step,$label])<option value="{{ $code }}" @selected(($filters['status'] ?? '') === $code)>{{ $label }}</option>@endforeach</select></label>
    <button type="submit" class="button primary">Filter</button><a class="button secondary" href="{{ route('shipments.index') }}">Wissen</a>
</form><div class="list-count">{{ $shipments->total() }} pakket(ten)</div>@include('shipments.table', ['shipments' => $shipments])<x-pagination :paginator="$shipments" /></section>
@endsection
