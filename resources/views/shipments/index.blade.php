@extends('layouts.app')
@section('title', 'Pakketten')
@section('content')
@php
    $user = auth()->user();
@endphp
<div class="page-heading">
    <div><span class="eyebrow">PAKKETBEHEER</span>
        <h1>{{ $user->hasRole('koerier') ? 'Mijn bezorgingen' : 'Pakketten' }}</h1>
        <p>Zoek een pakket of stel je eigen werkvoorraad samen.</p>
    </div>
    @if($user->hasRole('klant') || $user->hasRole('distributie'))
        <a class="button primary" href="{{ route('shipments.create') }}">+ Pakket aanmelden</a>
    @endif
</div>
<section class="panel">
    <div class="panel-heading">
        <div><h2>Pakketten filteren</h2><p>Je ziet alleen pakketten waarvoor jouw account bevoegd is.</p></div>
        <span class="badge blue">{{ $shipments->total() }} gevonden</span>
    </div>
    <form method="GET" action="{{ route('shipments.index') }}" class="form-stack">
        <div class="form-grid two">
            <label>Zoeken
                <input name="zoek" maxlength="120" type="search" value="{{ $filters['zoek'] ?? $filters['code'] ?? '' }}" placeholder="Track &amp; Trace, naam, postcode of plaats">
            </label>
            <label>Huidige pakketstatus
                <select name="status">
                    <option value="">Alle beschikbare statussen</option>
                    @foreach($statuses as $code => [$step, $label])
                        <option value="{{ $code }}" @selected(($filters['status'] ?? '') === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <div class="form-grid three">
            <label>Provincie / rayon
                <select name="region">
                    <option value="">{{ $user->hasRole('koerier') ? 'Mijn rayon' : 'Alle provincies' }}</option>
                    @foreach($regions as $region)
                        <option value="{{ $region->code }}" @selected(($filters['region'] ?? '') === $region->code)>{{ $region->name }} · {{ $region->sorting_bin }}</option>
                    @endforeach
                </select>
            </label>
            <label>Pakkettype
                <select name="pakkettype">
                    <option value="">Alle pakkettypen</option>
                    @foreach($types as $type => $label)
                        <option value="{{ $type }}" @selected(($filters['pakkettype'] ?? '') === $type)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Bezorgoptie
                <select name="bezorgoptie">
                    <option value="">Alle bezorgopties</option>
                    @foreach(['brievenbus' => 'Brievenbuspakket', 'handtekening' => 'Handtekening nodig', 'geen_handtekening' => 'Geen handtekening nodig', 'niet_opgegeven' => 'Gegevens nog niet opgegeven'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['bezorgoptie'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        @if($user->hasRole('klant'))
            <label>Mijn pakketten
                <select name="richting">
                    <option value="">Verzonden en ontvangen</option>
                    <option value="verzonden" @selected(($filters['richting'] ?? '') === 'verzonden')>Door mij verzonden</option>
                    <option value="ontvangen" @selected(($filters['richting'] ?? '') === 'ontvangen')>Voor mij bestemd</option>
                </select>
            </label>
        @endif
        @if($roleOperations)
            @php
                $normaleHandelingen = array_filter($roleOperations, fn ($code) => !\App\Enums\PakketStatus::from($code)->isAfwijking(), ARRAY_FILTER_USE_KEY);
                $probleemHandelingen = array_filter($roleOperations, fn ($code) => \App\Enums\PakketStatus::from($code)->isAfwijking(), ARRAY_FILTER_USE_KEY);
            @endphp
            <label>Volgende handeling voor mijn rol
                <select name="handeling">
                    <option value="">Alle handelingen</option>
                    @foreach(['Normale stappen' => $normaleHandelingen, 'Problemen en retour' => $probleemHandelingen] as $groep => $keuzes)
                        @if($keuzes)
                            <optgroup label="{{ $groep }}">
                                @foreach($keuzes as $code => $label)
                                    <option value="{{ $code }}" @selected(($filters['handeling'] ?? '') === $code)>{{ $label }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                    @endforeach
                </select>
                <small>Hiermee vind je pakketten waarop je deze handeling nu echt kunt uitvoeren.</small>
            </label>
            @if($handelingVoorwaarden)
                <div class="notice info">
                    <strong>{{ $roleOperations[$filters['handeling']] }}</strong><br>
                    De huidige pakketstatus moet zijn: {{ implode(' of ', $handelingVoorwaarden) }}.
                    @if($user->hasRole('koerier')) Het pakket moet aan jou zijn toegewezen.@endif
                </div>
            @endif
        @endif
        @if($user->hasRole('distributie'))
            <label>Chauffeurstoewijzing
                <select name="toewijzing">
                    <option value="">Alle pakketten</option>
                    <option value="ontbreekt" @selected(($filters['toewijzing'] ?? '') === 'ontbreekt')>Open pakketten zonder geldige chauffeur</option>
                    <option value="geldig" @selected(($filters['toewijzing'] ?? '') === 'geldig')>Geldige chauffeur toegewezen</option>
                </select>
            </label>
        @endif
        <label class="checkbox-inline">
            <input type="checkbox" name="actie" value="1" @checked((bool) ($filters['actie'] ?? false))>
            <span>Toon alleen pakketten waarvoor ik nu een toegestane scanhandeling kan uitvoeren.</span>
        </label>
        <div class="button-row">
            <button type="submit" class="button primary">Filters toepassen</button>
            <a class="button secondary" href="{{ route('shipments.index') }}">Filters wissen</a>
        </div>
    </form>
</section>
<section class="panel">
    <div class="panel-heading"><div><h2>Gevonden pakketten</h2>
        <p>{{ $shipments->total() }} van {{ $totalVisible }} voor jou zichtbare pakketten.</p></div>
        @if(isset($filters['handeling']))<span class="badge teal">{{ $roleOperations[$filters['handeling']] }}</span>
        @elseif((bool) ($filters['actie'] ?? false))<span class="badge teal">Handeling mogelijk</span>@endif
    </div>
    @include('shipments.table', ['shipments' => $shipments])
    <x-pagination :paginator="$shipments" />
</section>
@endsection

