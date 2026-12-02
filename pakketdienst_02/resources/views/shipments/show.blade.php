@extends('layouts.app')
@section('title', 'Pakketdetails')
@section('content')
@php
    $current = $shipment->latestScan;
    $facturatie = $shipment->facturatie();
    $retouren = $shipment->retouren();
    $verzendAdres = $shipment->verzendAdres();
    $afleverAdres = $shipment->afleverAdres();
@endphp
<div class="page-heading">
    <div>
        <span class="eyebrow">Track &amp; Trace</span>
        <h1>{{ $shipment->tracking_code }}</h1>
        <p>Aangemeld {{ $shipment->created_at?->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}</p>
        <div class="status-stack">
            <x-status :code="$current?->status_code" :label="$current?->status?->label" />
            @if($facturatie)<x-status :code="$facturatie->status->value" />@endif
        </div>
    </div>
    <div class="button-row"><a class="button secondary" href="{{ route('shipments.index') }}">Terug</a>@can('scan', $shipment)<a class="button primary" href="{{ route('shipments.label', $shipment) }}">Verzendlabel (PDF)</a>@endcan</div>
</div>

<x-package-progress :pakket="$shipment" />

<div class="detail-grid">
    <div class="detail-primary">
        <section class="panel">
            <div class="panel-heading"><div><h2>Pakketgeschiedenis</h2><p>Werkelijk geregistreerde gebeurtenissen. De status verandert uitsluitend na een geldige handeling.</p></div><span class="badge blue">{{ $shipment->scans->count() }} gebeurtenissen</span></div>
            <ol class="timeline">
                @forelse($shipment->scans->reverse() as $scan)
                    <li class="{{ $loop->first ? 'current' : '' }}">
                        <span class="timeline-dot">{{ $loop->first ? '•' : '✓' }}</span>
                        <div>
                            <div class="timeline-title"><strong>{{ $scan->pakketStatus()?->label() ?? $scan->status?->label }}</strong><time>{{ $scan->occurred_at?->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}</time></div>
                            <p>{{ $scan->location_label }}</p>
                            @if($scan->details)<p class="timeline-details">{{ $scan->details }}</p>@endif
                            <span class="badge {{ $scan->entry_method === 'qr' ? 'teal' : 'neutral' }}">{{ ['web' => 'Digitaal', 'qr' => 'QR-scan', 'handmatig' => 'Track & Trace', 'automatisch' => 'Automatisch'][$scan->entry_method] ?? $scan->entry_method }}</span>
                            @if(auth()->user()->hasRole('distributie') || auth()->user()->hasRole('koerier'))<small class="actor">Geregistreerd door {{ $scan->user?->name ?? 'medewerker' }}</small>@endif
                        </div>
                    </li>
                @empty
                    <li>Nog geen gebeurtenissen geregistreerd.</li>
                @endforelse
            </ol>
            <div class="billing-state {{ $facturatie ? 'ready' : '' }}">
                <span class="feature-icon">€</span>
                <div><strong>{{ $facturatie?->status->label() ?? 'Facturatie wacht op aflevering' }}</strong>
                    <small>@if($facturatie?->verwerktOp) Bevestigd op {{ $facturatie->verwerktOp->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}.
                    @elseif($facturatie?->geexporteerd) Gegevens geëxporteerd; bevestiging van daadwerkelijke facturatie wordt afgewacht.
                    @elseif($facturatie) Het afleverbewijs is vastgelegd. De facturatie-export is beschikbaar.
                    @else Zonder aflevering wordt geen facturatie-export aangemaakt. @endif</small>
                </div>
            </div>
        </section>

        <section class="panel">
            <div class="panel-heading"><div><h2>Adres- en pakketgegevens</h2><p>Alleen zichtbaar voor bevoegde accounts.</p></div>@can('update', $shipment)<a class="button secondary small" href="{{ route('shipments.edit', $shipment) }}">Bewerken</a>@endcan</div>
            <div class="address-grid">
                @foreach(['VERZENDER' => $verzendAdres, 'ONTVANGER' => $afleverAdres] as $label => $adres)
                    <article><span class="eyebrow">{{ $label }}</span><strong>{{ $adres->naam }}</strong><p>{{ $adres->adresregel() }}<br>{{ $adres->postcode }} {{ $adres->woonplaats }}</p>
                        @if($label === 'ONTVANGER' && (auth()->user()->hasRole('klant') || auth()->user()->hasRole('distributie')))<small>{{ $shipment->recipient_email }}</small>@endif
                    </article>
                @endforeach
            </div>
            <dl class="package-specs">
                <div><dt>Gewicht</dt><dd>{{ $shipment->gewichtKg() !== null ? number_format($shipment->gewichtKg(), 3, ',', '.').' kg' : 'Niet vastgelegd' }}</dd></div>
                <div><dt>Afmetingen (l × b × h)</dt><dd>{{ $shipment->length_cm !== null ? $shipment->length_cm.' × '.$shipment->width_cm.' × '.$shipment->height_cm.' cm' : 'Niet vastgelegd' }}</dd></div>
                <div><dt>Type</dt><dd>{{ \App\Services\Shipments\ShipmentRegistration::PACKAGE_TYPES[$shipment->package_type] ?? 'Niet vastgelegd' }}</dd></div>
            </dl>
            @if($retouren->isNotEmpty())<a class="button secondary" href="{{ $retouren->last()->pdfLocatie }}">Retourbon (PDF)</a>@endif
        </section>

        @if($shipment->notificaties->isNotEmpty())
            <section class="panel"><h2>Notificaties</h2><p class="muted-text">Vastgelegde mailverzendingen (lokaal kan de mail in het logboek staan).</p>
                <ul class="notification-list">@foreach($shipment->notificaties as $notificatie)<li><strong>{{ $notificatie->onderwerp }}</strong><small>{{ $notificatie->verzonden_op->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}</small></li>@endforeach</ul>
            </section>
        @endif
    </div>
    <div class="detail-secondary">
        <section class="panel"><h2>Bestemming</h2>
            <div class="region-card"><span class="eyebrow">SORTEERLAAN / RAYON</span><strong>{{ $shipment->sorteerlaan?->rayon() ?? '—' }}</strong><span>{{ $shipment->sorteerlaan?->provincie() ?? 'Onbekend' }}</span></div>
            @if($shipment->sorteerlaan?->distributiecentrum)<div class="centre-label"><small>Distributiecentrum</small><strong>{{ $shipment->sorteerlaan->distributiecentrum->naam }}</strong></div>@endif
            @if($shipment->sorteerlaan?->provinciaalCentrum)<div class="centre-label"><small>Provinciaal verzamelpunt</small><strong>{{ $shipment->sorteerlaan->provinciaalCentrum->naam }}</strong></div>@endif
            @if($shipment->region_resolution === 'handmatig')<div class="notice info"><strong>Provincie handmatig bevestigd</strong><br>Controleer het adres en het sorteervak voordat het pakket wordt doorgestuurd.</div>
            @elseif($shipment->region_resolution === 'pdok')<span class="badge teal region-check-badge">Postcode gecontroleerd</span>@endif
            <dl class="simple-dl"><dt>Toegewezen chauffeur</dt><dd>{{ $shipment->courier?->name ?? 'Nog niet toegewezen' }}</dd></dl>
            @can('assign', $shipment)<form action="{{ route('shipments.assign', $shipment) }}" method="POST" class="form-stack">
                @csrf
                <label>Chauffeur<select name="courier_id" required><option value="">Kies een chauffeur</option>@foreach($couriers as $courier)<option value="{{ $courier->id }}" @selected($shipment->courier_id === $courier->id)>{{ $courier->name }}</option>@endforeach</select></label>
                @if($couriers->isEmpty())<small>Er is nog geen actieve, geverifieerde chauffeur in dit rayon.</small>@endif
                <button class="button secondary full" @disabled($couriers->isEmpty())>Chauffeur toewijzen</button>
            </form>@endcan
        </section>
        @if($qr)<section class="panel qr-panel"><h2>Unieke QR-code</h2><div class="qr-box"><img src="{{ $qr }}" alt="QR-code voor pakket {{ $shipment->tracking_code }}" width="190" height="190"></div><code class="tracking-code">{{ $shipment->tracking_code }}</code><p class="muted-text">Werkt de QR-code niet? Gebruik de Track &amp; Trace-code.</p><a class="button secondary full" href="{{ route('shipments.label', $shipment) }}">Label downloaden</a></section>@endif
        @can('scan', $shipment)
            <section class="panel"><h2>Volgende handeling</h2>
                @if(count($operations))
                    <p>Kies een geldig controlepunt en scan het label.</p>
                    <div class="action-list">@foreach($operations as $code => $label)
                        <a href="{{ route('scans.index', ['code' => $shipment->tracking_code, 'operation' => $code]) }}" class="button {{ \App\Enums\PakketStatus::from($code)->isAfwijking() ? 'secondary' : 'primary' }}">{{ $label }}</a>
                    @endforeach</div>
                @else
                    <p class="muted-text">Er is voor jouw rol en de huidige status geen volgende scanhandeling beschikbaar.</p>
                @endif
            </section>
        @endcan
    </div>
</div>
@endsection
