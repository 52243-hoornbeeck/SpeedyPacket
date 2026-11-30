@extends('layouts.app')
@section('title', 'Pakket aanmelden')
@section('content')
<div class="page-heading"><div><span class="eyebrow">NIEUWE ZENDING</span><h1>Pakket aanmelden</h1><p>Vul de adres- en pakketgegevens in. De provincie en het rayon worden automatisch bepaald.</p></div><a class="button secondary" href="{{ route('shipments.index') }}">← Terug</a></div>
<form method="POST" action="{{ route('shipments.store') }}" class="form-stack">@csrf
    <div class="form-grid two">
    @foreach(['sender' => 'Verzender', 'recipient' => 'Ontvanger'] as $prefix => $label)
        <section class="panel form-stack"><div class="panel-heading"><div><span class="eyebrow">{{ $loop->first ? '01' : '02' }}</span><h2>{{ $label }}</h2></div><span class="feature-icon">{{ $loop->first ? '↗' : '⌂' }}</span></div>
        <label>Naam<input name="{{ $prefix }}_name" required maxlength="120" value="{{ old($prefix.'_name', $shipment->{$prefix.'_name'} ?? ($prefix === 'sender' ? auth()->user()->name : '')) }}"></label>
        <label>Straat<input name="{{ $prefix }}_street" required maxlength="150" value="{{ old($prefix.'_street', $shipment->{$prefix.'_street'}) }}"></label>
        <div class="form-grid two tight"><label>Huisnummer<input type="number" min="1" max="999999" name="{{ $prefix }}_house_number" required value="{{ old($prefix.'_house_number', $shipment->{$prefix.'_house_number'}) }}"></label><label>Toevoeging<input name="{{ $prefix }}_addition" maxlength="20" value="{{ old($prefix.'_addition', $shipment->{$prefix.'_addition'}) }}"></label></div>
        <div class="form-grid two tight"><label>Postcode<input name="{{ $prefix }}_postcode" required maxlength="7" pattern="[1-9][0-9]{3} ?[A-Za-z]{2}" placeholder="1234 AB" value="{{ old($prefix.'_postcode', $shipment->{$prefix.'_postcode'}) }}"></label><label>Woonplaats<input name="{{ $prefix }}_city" required maxlength="100" value="{{ old($prefix.'_city', $shipment->{$prefix.'_city'}) }}"></label></div>
        @if($prefix === 'recipient')<label>E-mailadres ontvanger<input type="email" name="recipient_email" required maxlength="254" value="{{ old('recipient_email', $shipment->recipient_email) }}"><small>De ontvanger krijgt een Track & Trace-mail (lokaal wordt deze in het maillog opgeslagen).</small></label>
        <details class="offline-region-box" @if($errors->has('fallback_region_code') || old('fallback_region_code')) open @endif>
            <summary>Postcodecontrole niet bereikbaar? Kies een provincie</summary>
            <p>PDOK bepaalt de provincie automatisch als de dienst bereikbaar is. Alleen bij een storing wordt deze handmatige keuze gebruikt. Controleer het adres zelf; in de pakketdetails wordt de handmatige keuze gemarkeerd.</p>
            <label>Provincie ontvanger
                <select name="fallback_region_code">
                    <option value="">Automatisch bepalen (PDOK)</option>
                    @foreach($regions as $region)
                        <option value="{{ $region->code }}" @selected(old('fallback_region_code') === $region->code)>{{ $region->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="checkbox-inline"><input type="checkbox" name="fallback_region_confirmed" value="1" @checked(old('fallback_region_confirmed'))><span>Ik heb de provincie bij het opgegeven adres zelf gecontroleerd.</span></label>
        </details>
        @endif
        </section>
    @endforeach
    </div>
    <section class="panel form-stack"><div class="panel-heading"><div><span class="eyebrow">03</span><h2>Pakketgegevens</h2></div><span class="feature-icon">▤</span></div><div class="form-grid two"><label>Gewicht (gram)<input type="number" min="1" max="50000" name="weight_grams" required value="{{ old('weight_grams', $shipment->weight_grams) }}" placeholder="1000"></label><label>Pakkettype<select name="package_type" required><option value="">Kies het type</option>@foreach($types as $key => $label)<option value="{{ $key }}" @selected(old('package_type', $shipment->package_type) === $key)>{{ $label }}</option>@endforeach</select></label></div>
    <div class="form-grid three">@foreach(['length_cm' => 'Lengte', 'width_cm' => 'Breedte', 'height_cm' => 'Hoogte'] as $key => $label)<label>{{ $label }} (cm)<input name="{{ $key }}" type="number" step="0.01" min="0.1" max="300" required value="{{ old($key, $shipment->{$key}) }}"></label>@endforeach</div><p class="muted-text">De actuele postcodecontrole bepaalt de provincie. De applicatie bewaart de unieke code en pakketgeschiedenis.</p></section>
    <div class="form-actions"><a class="button secondary" href="{{ route('shipments.index') }}">Annuleren</a><button class="button primary" type="submit">Pakket aanmelden & label maken →</button></div>
</form>
@endsection
