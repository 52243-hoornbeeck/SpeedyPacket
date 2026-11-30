@extends('layouts.app')
@section('title', 'Pakketdetails')
@section('content')
@php($current = $shipment->latestScan)
<div class="page-heading"><div><span class="eyebrow">TRACK & TRACE</span><h1>{{ $shipment->tracking_code }}</h1><p>Aangemeld {{ $shipment->created_at?->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}</p><x-status :code="$current?->status_code" :label="$current?->status?->label" /></div><div class="button-row"><a class="button secondary" href="{{ route('shipments.index') }}">← Terug</a>@can('label', $shipment)<a class="button primary" href="{{ route('shipments.label', $shipment) }}">Verzendlabel (PDF) ↓</a>@endcan</div></div>
<div class="detail-grid">
    <div class="detail-primary">
        <section class="panel"><div class="panel-heading"><div><h2>Pakketreis</h2><p>Geregistreerde aanmelding</p></div><span class="badge blue">{{ $shipment->scans->count() }} stap(pen)</span></div>
        <ol class="timeline">@forelse($shipment->scans->reverse() as $scan)<li class="{{ $loop->first ? 'current' : '' }}"><span class="timeline-dot">●</span><div><div class="timeline-title"><strong>{{ $scan->status?->label }}</strong><time>{{ $scan->occurred_at?->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}</time></div><p>{{ $scan->location_label }}</p>@if($scan->details)<p class="timeline-details">{{ $scan->details }}</p>@endif<span class="badge neutral">Digitaal</span></div></li>@empty<li>Nog geen gebeurtenissen geregistreerd.</li>@endforelse</ol>
        <p class="muted-text">De volgende pakketstatussen worden in een latere deeloplevering uitgewerkt.</p></section>
        <section class="panel"><div class="panel-heading"><div><h2>Adres- en pakketgegevens</h2><p>Alleen zichtbaar voor bevoegde accounts.</p></div></div><div class="address-grid">
            <article><span class="eyebrow">VERZENDER</span><strong>{{ $shipment->sender_name }}</strong><p>{{ $shipment->sender_street }} {{ $shipment->sender_house_number }} {{ $shipment->sender_addition }}<br>{{ $shipment->sender_postcode }} {{ $shipment->sender_city }}</p></article>
            <article><span class="eyebrow">ONTVANGER</span><strong>{{ $shipment->recipient_name }}</strong><p>{{ $shipment->recipient_street }} {{ $shipment->recipient_house_number }} {{ $shipment->recipient_addition }}<br>{{ $shipment->recipient_postcode }} {{ $shipment->recipient_city }}</p><small>{{ $shipment->recipient_email }}</small></article>
        </div><dl class="package-specs"><div><dt>Gewicht</dt><dd>{{ number_format($shipment->weight_grams, 0, ',', '.') }} g</dd></div><div><dt>Afmetingen (l × b × h)</dt><dd>{{ $shipment->length_cm }} × {{ $shipment->width_cm }} × {{ $shipment->height_cm }} cm</dd></div><div><dt>Type</dt><dd>{{ \App\Services\Shipments\ShipmentRegistration::PACKAGE_TYPES[$shipment->package_type] ?? $shipment->package_type }}</dd></div></dl></section>
    </div>
    <div class="detail-secondary">
        <section class="panel"><h2>Bestemming</h2><div class="region-card"><span class="eyebrow">RAYON / SORTEERVAK</span><strong>{{ $shipment->region?->sorting_bin ?? '—' }}</strong><span>{{ $shipment->region?->name ?? 'Onbekend' }}</span></div>@if($shipment->region_resolution === 'handmatig')<div class="notice info"><strong>Provincie handmatig bevestigd</strong><br>De postcodecontrole was tijdelijk niet bereikbaar.</div>@else<span class="badge teal region-check-badge">Postcode gecontroleerd</span>@endif</section>
        @if($qr)<section class="panel qr-panel"><h2>Unieke QR-code</h2><div class="qr-box"><img src="{{ $qr }}" alt="QR-code voor pakket {{ $shipment->tracking_code }}" width="190" height="190"></div><code class="tracking-code">{{ $shipment->tracking_code }}</code><p class="muted-text">Zoek je pakket met de Track & Trace-code.</p><a class="button secondary full" href="{{ route('shipments.label', $shipment) }}">Label downloaden</a></section>@endif
    </div>
</div>
@endsection
