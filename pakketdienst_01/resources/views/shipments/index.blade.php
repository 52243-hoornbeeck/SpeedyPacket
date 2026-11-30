@extends('layouts.app')
@section('title', 'Pakketten')
@section('content')
<div class="page-heading"><div><span class="eyebrow">MIJN PAKKETTEN</span><h1>Pakketten</h1><p>Bekijk en filter de pakketten waarvoor je bevoegd bent.</p></div><a class="button primary" href="{{ route('shipments.create') }}">＋ Pakket aanmelden</a></div>
<section class="panel"><form method="GET" action="{{ route('shipments.index') }}" class="filters">
    <label>Track & Trace<input name="code" maxlength="32" value="{{ $filters['code'] ?? '' }}" placeholder="16 tekens"></label>
    <label>Provincie<select name="region"><option value="">Alle provincies</option>@foreach($regions as $region)<option value="{{ $region->code }}" @selected(($filters['region'] ?? '') === $region->code)>{{ $region->name }}</option>@endforeach</select></label>
    <button type="submit" class="button primary">Filter</button><a class="button secondary" href="{{ route('shipments.index') }}">Wissen</a>
</form><div class="list-count">{{ $shipments->total() }} pakket(ten)</div>@include('shipments.table', ['shipments' => $shipments])<x-pagination :paginator="$shipments" /></section>
@endsection
