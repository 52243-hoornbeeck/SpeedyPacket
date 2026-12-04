@props(['pakket'])
@php
    $hoofdstappen = \App\Enums\PakketStatus::hoofdstappen();
    $huidig = $pakket->transportStatus();
    $facturatie = $pakket->facturatie();
    $historie = $pakket->scans->pluck('status_code');
    $tussenstappen = \App\Enums\PakketStatus::tussenstappen();
@endphp
<details class="panel journey-panel" aria-label="Alle pakketstatussen">
    <summary><strong>Volledige pakketroute (13 stappen)</strong> — bekijk het statusoverzicht</summary>
    <div class="panel-heading">
        <div><span class="eyebrow">Van aanmelding tot facturatie</span><h2>De 13 stappen van je pakket</h2><p>Alleen geregistreerde gebeurtenissen worden als voltooid weergegeven.</p></div>
        <span class="badge blue">Statusoverzicht</span>
    </div>
    <ol class="journey-steps">
        @foreach($hoofdstappen as $stap)
            @php
                $isFacturatie = $stap->isFacturatie();
                $bereikt = $isFacturatie ? $facturatie !== null : ($historie->contains($stap->value) || ($stap === \App\Enums\PakketStatus::AFGELEVERD && $pakket->isDelivered()));
                $actueel = $isFacturatie ? ($facturatie?->status === \App\Enums\PakketStatus::FACTUREERBAAR) : $huidig === $stap && $facturatie === null;
                $extraLabel = $isFacturatie && $facturatie?->verwerktOp ? $facturatie->status->label() : ($stap === \App\Enums\PakketStatus::AFGELEVERD && $huidig === \App\Enums\PakketStatus::BIJ_BUREN ? $huidig->label() : null);
            @endphp
            <li class="journey-step {{ $actueel ? 'is-current' : ($bereikt ? 'is-done' : 'is-pending') }}" @if($actueel) aria-current="step" @endif>
                <span class="journey-number">{{ $loop->iteration }}</span>
                <span class="journey-label"><strong>{{ $stap->label() }}</strong><small>{{ $extraLabel ?? ($actueel ? 'Huidige stap' : ($bereikt ? 'Geregistreerd' : 'Nog niet geregistreerd')) }}</small></span>
            </li>
        @endforeach
    </ol>
    <details class="journey-extra" @if($huidig?->isAfwijking() || in_array($huidig, $tussenstappen, true)) open @endif>
        <summary>Tussenstappen en mogelijke afwijkingen</summary>
        <div class="journey-extra-grid">
            @foreach([...$tussenstappen, ...\App\Enums\PakketStatus::afwijkingen()] as $stap)
                <div class="extra-step {{ $huidig === $stap ? 'active' : '' }}">
                    <span>{{ $stap->label() }}</span>
                    @if($huidig === $stap)<span class="badge amber">Actueel</span>
                    @elseif($historie->contains($stap->value))<span class="badge teal">Geregistreerd</span>
                    @endif
                </div>
            @endforeach
        </div>
    </details>
</details>
