@extends('layouts.app')
@section('title', 'Pakket scannen')
@push('scripts')
    @if(is_file(public_path('js/vendor/jsQR-1.4.0.js')))
        <script defer src="{{ asset('js/vendor/jsQR-1.4.0.js') }}"></script>
    @endif
    <script defer src="{{ asset('js/qr-scanner.js') }}?v=3.1"></script>
@endpush
@section('content')
<div class="page-heading"><div><span class="eyebrow">SCANSTATION</span><h1>Pakket scannen</h1><p>Scan een QR-code of gebruik de Track & Trace-code als noodprocedure.</p></div></div>
@if($shipment)
<section class="panel scan-active">
    <div class="panel-heading"><div><h2>Geselecteerd pakket</h2><p>{{ $shipment->tracking_code }}</p></div><a class="button secondary small" href="{{ route('scans.index') }}">Ander pakket scannen</a></div>
    <x-status :code="$shipment->latestScan?->status_code" :label="$shipment->latestScan?->status?->label" />
    <p class="muted-text">Alle statussen zijn zichtbaar. Alleen geldige vervolgstappen voor jouw rol kunnen worden gekozen.</p>
</section>
@endif
<div class="form-grid two scan-grid">
<section class="panel">
    <div class="panel-heading"><div><h2>QR-scanner</h2><p>Scan direct met de camera of lees een foto van het label.</p></div><span class="feature-icon">▦</span></div>
    <div class="camera-box">
        <video id="scan-video" aria-label="Camerabeeld voor QR-scan" playsinline muted autoplay hidden></video>
        <div class="camera-placeholder" id="camera-placeholder"><span>▦</span><p>Camera nog niet gestart</p></div>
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
    <p class="muted-text" id="camera-message" role="status" aria-live="polite">Open de camera of selecteer een scherpe foto. De QR-herkenning gebeurt lokaal in je browser; foto's worden niet geüpload. Op een telefoon zonder HTTPS kun je de fotoknop gebruiken.</p>
</section>
<section class="panel">
    <h2>Scan registreren</h2>
    <p>De applicatie voorkomt dubbele of ongeldige statuswijzigingen.</p>
    @php
        $statusGroepen = [
            'Pakketproces (13 stappen)' => \App\Enums\PakketStatus::hoofdstappen(),
            'Problemen (6 statussen)' => array_filter(
                \App\Enums\PakketStatus::afwijkingen(),
                fn ($pakketStatus) => ! in_array($pakketStatus, [
                    \App\Enums\PakketStatus::RETOUR_AANGEMELD,
                    \App\Enums\PakketStatus::RETOUR_ONTVANGEN,
                ], true),
            ),
            'Aanvullende ERD-statussen (6)' => [
                ...\App\Enums\PakketStatus::tussenstappen(),
                \App\Enums\PakketStatus::RETOUR_AANGEMELD,
                \App\Enums\PakketStatus::RETOUR_ONTVANGEN,
                \App\Enums\PakketStatus::GEFACTUREERD,
            ],
        ];
        $gekozenHandeling = old('operation', request()->query('operation'));
    @endphp
    <form method="POST" action="{{ route('scans.store') }}" id="scan-form" class="form-stack">
        @csrf
        <label>Invoermethode
            <select name="method" id="scan-method">
                <option value="handmatig" @selected(old('method') !== 'qr')>Track & Trace-code</option>
                <option value="qr" @selected(old('method') === 'qr')>QR-scan / QR-lezer</option>
            </select>
        </label>
        <label>Code
            <input name="code" id="scan-code" required maxlength="160" autocomplete="off" value="{{ old('code', request()->query('code')) }}" placeholder="Scan QR of voer code in">
        </label>
        <label>Controlepunt
            <select name="operation" id="scan-operation" required aria-describedby="scan-operation-help">
                <option value="">Kies de handeling</option>
                @foreach($statusGroepen as $groep => $statussen)
                    <optgroup label="{{ $groep }}">
                        @foreach($statussen as $pakketStatus)
                            @php
                                $beschikbaar = array_key_exists($pakketStatus->value, $operations);
                                $aanduiding = match (true) {
                                    $beschikbaar => '',
                                    $shipment?->latestScan?->status_code === $pakketStatus->value => ' — huidige status',
                                    $pakketStatus === \App\Enums\PakketStatus::AANGEMELD || $pakketStatus->isFacturatie() => ' — automatisch',
                                    $shipment && $shipment->scans->contains('status_code', $pakketStatus->value) => ' — al geregistreerd',
                                    default => ' — niet beschikbaar',
                                };
                            @endphp
                            <option value="{{ $pakketStatus->value }}" @disabled(!$beschikbaar) @selected($beschikbaar && $gekozenHandeling === $pakketStatus->value)>{{ $pakketStatus->label() }}{{ $aanduiding }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </label>
        <p class="muted-text" id="scan-operation-help">
            Alle 25 statussen staan in de lijst. Grijze opties zijn automatisch, al geregistreerd of niet toegestaan voor deze rol of pakketstatus.
            @unless($shipment)
                Open een pakket vanuit het pakketoverzicht om direct de mogelijke vervolgstappen te zien.
            @endunless
        </p>
        <label>Locatie
            <input name="location" required maxlength="160" value="{{ old('location') }}" placeholder="Bijvoorbeeld distributiecentrum Utrecht">
        </label>
        <label>Reden / afleverlocatie
            <textarea name="details" id="scan-details" maxlength="500" rows="3" placeholder="Verplicht bij een afwijking (schade, buren, retour, enz.)">{{ old('details') }}</textarea>
        </label>
        @if(!$operations)
            <p class="notice info">Geen volgende scanhandeling beschikbaar voor dit pakket en jouw rol.</p>
        @endif
        <button class="button primary full" type="submit" @disabled(!$operations)>Scan verwerken</button>
    </form>
</section>
</div>
@endsection
