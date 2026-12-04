@props(['pakket', 'stappen' => [], 'acties' => [], 'toonUitleg' => false, 'toonVolledigeRoute' => true])
@php
    $huidig = $pakket->transportStatus();
@endphp
@if($toonUitleg)
    @if($stappen)
        <div class="notice info">
            <strong>Volgende stap in het pakketproces</strong>
            @foreach($stappen as $stap)
                <p>
                    <strong>{{ $stap['label'] }}</strong><br>
                    Uitvoerder: {{ implode(' of ', $stap['rollen']) }}.
                    @if($stap['chauffeur_ontbreekt'])
                        <br>Er moet eerst een actieve chauffeur uit dit rayon worden toegewezen.
                        @can('assign', $pakket)<a class="text-link" href="{{ route('shipments.show', $pakket) }}#chauffeur-toewijzen">Chauffeur toewijzen</a>@endcan
                    @elseif(array_key_exists($stap['code'], $acties))
                        <span class="badge teal">Nu beschikbaar voor jou</span>
                    @else
                        <span class="badge neutral">Wacht op de uitvoerder</span>
                    @endif
                </p>
            @endforeach
        </div>
    @elseif($pakket->isDelivered())
        <p class="notice info"><strong>Dit pakket is afgeleverd.</strong> Facturatie volgt automatisch; er is geen nieuwe scanhandeling nodig.</p>
    @elseif($huidig === \App\Enums\PakketStatus::RETOUR_ONTVANGEN)
        <p class="notice info">De retour is ontvangen. Er zijn geen verdere scanhandelingen nodig.</p>
    @else
        <p class="muted-text">Er is geen volgende normale processtap beschikbaar.</p>
    @endif
    @if(auth()->user()->hasRole('koerier') && in_array($huidig, [
        \App\Enums\PakketStatus::AANGEMELD, \App\Enums\PakketStatus::WORDT_INGEPAKT,
        \App\Enums\PakketStatus::KLAAR_VOOR_OPHALEN, \App\Enums\PakketStatus::OPGEHAALD,
        \App\Enums\PakketStatus::DC_AANGEKOMEN, \App\Enums\PakketStatus::DC_GEREGISTREERD,
        \App\Enums\PakketStatus::WORDT_GESORTEERD, \App\Enums\PakketStatus::KLAAR_VOOR_TRANSPORT,
        \App\Enums\PakketStatus::NAAR_REGIONAAL_PUNT, \App\Enums\PakketStatus::REGIONAAL_AANGEKOMEN,
        \App\Enums\PakketStatus::REGIONAAL_GESORTEERD, \App\Enums\PakketStatus::KLAAR_VOOR_BEZORGING,
        \App\Enums\PakketStatus::MEEGEGEVEN_AAN_BEZORGER,
    ], true))
        <p class="muted-text">Afleveren wordt als optie beschikbaar nadat dit pakket de status <strong>Onderweg naar ontvanger</strong> heeft gekregen.</p>
    @endif
@endif
@if($toonVolledigeRoute)
@php
    $hoofdstappen = \App\Enums\PakketStatus::hoofdstappen();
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
@endif
