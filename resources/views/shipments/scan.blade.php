@extends('layouts.app')
@section('title', 'Pakket scannen')
@push('scripts')
    @unless($shipment)
        @if(is_file(public_path('js/vendor/jsQR-1.4.0.js')))
            <script defer src="{{ asset('js/vendor/jsQR-1.4.0.js') }}"></script>
        @endif
        <script defer src="{{ asset('js/qr-scanner.js') }}?v=7"></script>
    @else
        @if($operations)<script defer src="{{ asset('js/bezorgbewijs.js') }}?v=7"></script>@endif
    @endunless
@endpush
@section('content')
<div class="page-heading">
    <div><span class="eyebrow">SCANSTATION</span><h1>Pakket scannen</h1>
        <p>{{ $shipment ? 'Registreer alleen een geldig controlepunt voor dit pakket.' : 'Kies eerst het pakket met de QR-code of Track & Trace-code.' }}</p>
    </div>
    @if($shipment)<a class="button secondary" href="{{ route('scans.index') }}">Ander pakket scannen</a>@endif
</div>

@if(!$shipment)
    @if($lookupError)<p class="notice info">{{ $lookupError }}</p>@endif
    <div class="form-grid two scan-grid">
        <section class="panel">
            <div class="panel-heading"><div><h2>QR-scanner</h2><p>Scan met de camera of lees een foto van het label.</p></div><span class="feature-icon">QR</span></div>
            <div class="camera-box">
                <video id="scan-video" aria-label="Camerabeeld voor QR-scan" playsinline muted autoplay hidden></video>
                <div class="camera-placeholder" id="camera-placeholder"><span>QR</span><p>Camera nog niet gestart</p></div>
            </div>
            <div class="camera-actions">
                <button type="button" class="button primary full" id="camera-start">Live camera openen</button>
                <button hidden type="button" class="button secondary full" id="camera-stop">Camera stoppen</button>
            </div>
            <div class="camera-alternatives">
                <button type="button" class="button secondary full" id="camera-photo-button">Maak een QR-foto</button>
                <button type="button" class="button secondary full" id="camera-file-button">Kies QR-afbeelding</button>
                <input type="file" id="camera-photo" accept="image/*" capture="environment" hidden aria-label="Maak een foto van de QR-code">
                <input type="file" id="camera-file" accept="image/*" hidden aria-label="Kies een foto van de QR-code">
            </div>
            <p class="muted-text" id="camera-message" role="status" aria-live="polite">De QR-herkenning gebeurt lokaal in je browser. Foto's worden niet geüpload. Op een telefoon zonder HTTPS kun je de fotoknop gebruiken.</p>
        </section>
        <section class="panel">
            <div class="panel-heading"><div><h2>1. Pakket kiezen</h2><p>Na controle verschijnen alleen jouw geldige handelingen.</p></div></div>
            <form method="POST" action="{{ route('scans.select') }}" id="scan-selection-form" class="form-stack">
                @csrf
                @if($preferredOperation)<input type="hidden" name="operation" value="{{ $preferredOperation }}">@endif
                <label>Invoermethode
                    <select name="method" id="scan-method">
                        <option value="handmatig" @selected($scanMethod === 'handmatig')>Track &amp; Trace-code</option>
                        <option value="qr" @selected($scanMethod === 'qr')>QR-scan / QR-lezer</option>
                    </select>
                </label>
                <label>Code
                    <input name="code" id="scan-code" required maxlength="160" autocomplete="off" value="{{ $inputCode }}" placeholder="Scan QR of voer Track &amp; Trace in">
                </label>
                <p class="muted-text">Er wordt bij deze controle nog geen pakketstatus gewijzigd.</p>
                <button class="button primary full" id="scan-select" type="submit">Pakket controleren</button>
                <a class="button secondary full" href="{{ route('shipments.index', ['actie' => 1]) }}">Pakketten met een beschikbare handeling</a>
            </form>
        </section>
    </div>
@else
    <section class="panel scan-active">
        <div class="panel-heading">
            <div><h2>Geselecteerd pakket</h2><p>{{ $shipment->tracking_code }}</p></div>
            <span class="badge {{ $scanMethod === 'qr' ? 'teal' : 'blue' }}">{{ $scanMethod === 'qr' ? 'QR-code gecontroleerd' : 'Track & Trace' }}</span>
        </div>
        <x-status :code="$shipment->latestScan?->status_code" :label="$shipment->latestScan?->status?->label" />
        <div class="package-flags">
            <span class="badge neutral">Brievenbuspakket: {{ $shipment->brievenbusLabel() }}</span>
            <span class="badge {{ $shipment->signature_required ? 'amber' : 'neutral' }}">Handtekening nodig: {{ $shipment->handtekeningLabel() }}</span>
        </div>
        <p class="muted-text">De code ligt vast. Kies een ander pakket als je een andere code wilt scannen.</p>
        <x-package-progress :pakket="$shipment" :stappen="$volgendeStappen" :acties="$operations" :toon-uitleg="true" :toon-volledige-route="false" />
        <div class="button-row">
            <a class="button secondary small" href="{{ route('shipments.show', $shipment) }}">Pakketdetails</a>
            @if($scanMethod === 'handmatig')<a class="button secondary small" href="{{ route('scans.index', ['operation' => $chosenOperation]) }}">QR-code lezen</a>@endif
        </div>
    </section>

    @if(!$operations)
        <section class="panel">
            <h2>Geen handeling beschikbaar</h2>
            <p>Er is voor jouw rol en de huidige pakketstatus geen volgende scanhandeling. Het pakket is afgehandeld, moet eerst door een andere rol worden verwerkt of wacht op een toewijzing.</p>
            <a class="button primary" href="{{ route('shipments.index', ['actie' => 1]) }}">Bekijk pakketten waarmee ik verder kan</a>
        </section>
    @else
        @php
            $normaal = array_filter($operations, fn ($code) => !\App\Enums\PakketStatus::from($code)->isAfwijking(), ARRAY_FILTER_USE_KEY);
            $afwijkingen = array_filter($operations, fn ($code) => \App\Enums\PakketStatus::from($code)->isAfwijking(), ARRAY_FILTER_USE_KEY);
            $bezorgopties = array_intersect(array_keys($operations), \App\Services\Shipments\ShipmentWorkflow::DELIVERED);
        @endphp
        <section class="panel">
            <div class="panel-heading"><div><h2>2. Geldige handeling registreren</h2>
                <p>Alleen de op dit moment toegestane vervolgstappen voor jouw rol staan in het menu.</p></div><span class="badge teal">{{ count($operations) }} mogelijk</span>
            </div>
            <form method="POST" action="{{ route('scans.store') }}" id="scan-form" class="form-stack">
                @csrf
                <input type="hidden" name="method" value="{{ $scanMethod }}">
                <input type="hidden" name="code" value="{{ $scanCode }}">
                <label>Controlepunt
                    <select name="operation" id="scan-operation" required aria-describedby="scan-operation-help">
                        @if(count($operations) > 1)<option value="">Kies de handeling</option>@endif
                        @foreach(['Normale vervolgstappen' => $normaal, 'Probleem of uitzondering' => $afwijkingen] as $groep => $keuzes)
                            @if($keuzes)
                                <optgroup label="{{ $groep }}">
                                    @foreach($keuzes as $code => $label)
                                        <option value="{{ $code }}" @selected($chosenOperation === $code)>{{ $label }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        @endforeach
                    </select>
                </label>
                <p class="muted-text" id="scan-operation-help">Eerder uitgevoerde, toekomstige en automatische stappen kunnen hier niet worden gekozen. Facturatie volgt automatisch.</p>
                <label>Locatie
                    <input name="location" required maxlength="160" value="{{ old('location') }}" placeholder="Bijvoorbeeld distributiecentrum Utrecht">
                </label>
                <label>Reden / afleverlocatie
                    <textarea name="details" id="scan-details" maxlength="500" rows="3" placeholder="Verplicht bij een probleem of afwijkende afleverlocatie">{{ old('details') }}</textarea>
                </label>
                @if($bezorgopties)
                    <div class="delivery-proof" id="delivery-proof" hidden
                        data-signature-required="{{ $shipment->signature_required === true ? 'yes' : 'no' }}"
                        data-current-status="{{ $shipment->latestScan?->status_code }}">
                        <h3>Bezorgbewijs</h3>
                        <label id="delivery-location-choice">Afleverlocatie
                            <select name="delivery_location_kind" id="delivery-location-kind" disabled>
                                <option value="adres" @selected(old('delivery_location_kind', 'adres') === 'adres')>Afleveradres</option>
                                @if($shipment->is_letterbox === true && $shipment->signature_required !== true)
                                    <option value="brievenbus" @selected(old('delivery_location_kind') === 'brievenbus')>Brievenbus</option>
                                @endif
                                <option value="andere_locatie" @selected(old('delivery_location_kind') === 'andere_locatie')>Andere afgesproken locatie</option>
                            </select>
                        </label>
                        <p class="muted-text" id="delivery-location-note" hidden></p>
                        <p class="muted-text">Vermeld bij een andere afgesproken locatie waar en waarom het pakket daar is afgegeven.</p>
                        <div class="form-stack">
                            <strong>Handtekening {{ $shipment->signature_required === true ? 'verplicht' : '(indien nodig)' }}</strong>
                            <canvas width="600" height="230" id="signature-canvas" class="signature-canvas" tabindex="0" aria-label="Handtekening zetten"></canvas>
                            <input type="hidden" name="signature_data" id="signature-data" value="">
                            <button type="button" class="button secondary small" id="signature-clear">Handtekening wissen</button>
                            <small id="signature-message" role="status" aria-live="polite"></small>
                            <small>De handtekening wordt versleuteld opgeslagen.</small>
                        </div>
                    </div>
                @endif
                <button class="button primary full" type="submit">Scan verwerken</button>
            </form>
        </section>
    @endif
@endif
@endsection

