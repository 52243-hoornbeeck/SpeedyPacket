@extends('layouts.app')
@section('title', 'Mijn route')
@section('content')
<div class="page-heading">
    <div><span class="eyebrow">CHAUFFEUR</span><h1>Mijn bezorgtraject</h1><p>Kies je rayon en de wegen waarover je rijdt. Bekijk alle passende wegafsluitingen.</p></div>
    <a class="button secondary" href="{{ route('shipments.index') }}">Mijn bezorgingen</a>
</div>
<section class="panel route-filter">
    <div class="panel-heading"><div><h2>Route instellen</h2><p>Vul de wegnummers of straatnamen in van je geplande traject.</p></div><span class="badge blue">Rayon</span></div>
    <form method="get" action="{{ route('courier.route') }}" class="form-stack">
        <div class="form-grid two">
            <label>Rayon kiezen
                <select name="rayon" required>
                    @foreach($regions as $region)
                        <option value="{{ $region->code }}" @selected($rayon === $region->code)>{{ $region->name }} · {{ $region->sorting_bin }}</option>
                    @endforeach
                </select>
            </label>
            <label>Wegen op je traject
                    <textarea name="wegen" rows="4" maxlength="1000" placeholder="N219&#10;IJsseldijk&#10;Weegbree">{{ implode("\n", $roads) }}</textarea>
            </label>
        </div>
        @if($demoBeschikbaar)
            <label class="checkbox-inline"><input type="checkbox" name="demo" value="1" @checked($demo)><span>Toon fictieve demomeldingen in plaats van actuele verkeersgegevens.</span></label>
        @endif
        <p class="muted-text">Je rayon bepaalt de eigen pakketten. NDW-meldingen worden landelijk gezocht op de ingevoerde wegen; controleer altijd de plaats en richting. Vul iedere straat op een aparte regel in.</p>
        <div><button class="button primary" type="submit">Traject bekijken</button></div>
    </form>
</section>
<div class="form-grid two">
    <section class="panel">
        <div class="panel-heading"><div><h2>Mijn stops in dit rayon</h2><p>Toegewezen, nog openstaande pakketten.</p></div><span class="badge blue">{{ $stops->count() }} stops</span></div>
        @forelse($stops as $stop)
            <article class="route-stop">
                <a class="tracking-link" href="{{ route('shipments.show', $stop) }}">{{ $stop->tracking_code }}</a>
                @if($stop->demo_key)<span class="badge amber">DEMO</span>@endif
                <p>{{ $stop->recipient_street }} {{ $stop->recipient_house_number }}{{ $stop->recipient_addition }}<br>{{ $stop->recipient_postcode }} {{ $stop->recipient_city }}</p>
                <div class="package-flags"><span class="badge neutral">Brievenbus: {{ $stop->brievenbusLabel() }}</span><span class="badge {{ $stop->signature_required ? 'amber' : 'neutral' }}">Handtekening: {{ $stop->handtekeningLabel() }}</span></div>
            </article>
        @empty
            <p class="muted-text">In dit rayon zijn geen openstaande pakketten aan jou toegewezen.</p>
        @endforelse
    </section>
    <section class="panel">
        <div class="panel-heading"><div><h2>Wegafsluitingen op je traject</h2><p>Actuele en geplande meldingen voor de opgegeven wegen.</p></div><span class="badge {{ $demo ? 'amber' : 'blue' }}">{{ $closures->count() }} meldingen</span></div>
        @if($demo)
            <div class="notice info"><strong>DEMO · fictieve informatie</strong><br>Deze meldingen zijn uitsluitend bedoeld om het traject en de werking van de website te demonstreren. Gebruik ze niet als verkeersadvies.</div>
        @else
            <p class="muted-text">Bron: <a href="https://opendata.ndw.nu/" target="_blank" rel="noopener noreferrer">NDW Open Data</a>. De planningsfeed bevat ook door gemeenten gemelde werkzaamheden en afsluitingen. In de planning kijken we naar nu en de komende zeven dagen.</p>
            @foreach(['ndw' => 'Actuele afsluitingen', 'ndw_planning' => 'Geplande afsluitingen'] as $source => $name)
                @php($import = $imports[$source])
                <article class="route-stop">
                    <strong>{{ $name }}</strong>
                    @if($import)
                        <p class="muted-text">Laatste succesvolle import: {{ $import->imported_at->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}.
                            @if($import->published_at) Publicatie: {{ $import->published_at->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}.@endif
                        </p>
                        <p class="muted-text">{{ $import->record_count }} ingelezen wegaanduidingen/meldingen.
                            @if($import->unknown_road_count) {{ $import->unknown_road_count }} melding(en) zonder afzonderlijke wegnaam. Een locatieomschrijving of toelichting kan nog wel doorzoekbaar zijn.@endif
                        </p>
                        @if($import->imported_at->lt(now()->subMinutes($source === 'ndw' ? 30 : 180)))
                            <span class="badge amber">Mogelijk verouderde gegevens</span>
                        @endif
                    @else
                        <p class="muted-text">Nog niet ingelezen.</p>
                    @endif
                </article>
            @endforeach
            @if($wachtTot)
                <p class="notice info">NDW beperkt tijdelijk het aantal aanvragen (429). De laatst ingelezen gegevens blijven zichtbaar. Vernieuwen is mogelijk na {{ $wachtTot->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}.</p>
            @endif
            @unless(count($roads))<p class="notice info">Vul de wegen op je traject in om landelijke NDW-meldingen te vinden.</p>@endunless
            <form method="post" action="{{ route('courier.route.refresh') }}" class="form-actions">
                @csrf
                <input type="hidden" name="rayon" value="{{ $rayon }}">
                <input type="hidden" name="wegen" value="{{ implode("\n", $roads) }}">
                <button class="button primary" type="submit" name="bron" value="planning" @disabled($wachtTot !== null)>NDW-planning vernieuwen</button>
                <button class="button secondary" type="submit" name="bron" value="actueel" @disabled($wachtTot !== null)>Actuele NDW vernieuwen</button>
            </form>
            <p class="muted-text">De planning is een groot NDW-bestand. Wacht tot het vernieuwen klaar is; klik niet meerdere keren. Een mislukte update overschrijft geen bestaande meldingen.</p>
            @if($wegnamen->isNotEmpty())
                <details>
                    <summary>Voorbeelden van wegnamen in de huidige NDW-import</summary>
                    <div class="route-road-list">@foreach($wegnamen as $weg)<span class="badge neutral">{{ $weg }}</span>@endforeach</div>
                </details>
            @endif
        @endif
        @if(count($roads))
            <div class="route-road-list">@foreach($roads as $road)<span class="badge blue">{{ $road }}</span>@endforeach</div>
        @endif
        <div class="route-results">
            @foreach($closures as $closure)
                <article class="route-closure">
                    <div class="route-meta"><span class="badge {{ $demo || $closure->match_rank === 1 ? 'amber' : 'blue' }}">{{ $closure->bronLabel() }}</span>
                        <span>{{ $closure->match_rank === 1 ? 'Mogelijke overeenkomst' : ($closure->source === 'ndw_planning' ? 'Afsluiting volgens planning' : 'Wegafsluitingsmelding') }}</span>
                    </div>
                    <h3>{{ $closure->road_name ?? ($closure->matched_roads ? implode(', ', $closure->matched_roads) : 'Weg onbekend') }}</h3>
                    @if(!$demo && $closure->matched_roads)
                        <p class="muted-text">Gevonden op: {{ implode(', ', $closure->matched_roads) }}. {{ $closure->match_basis }}.</p>
                    @endif
                    <strong>{{ $closure->location_label }}</strong>
                    <p>{{ $closure->description }}</p>
                    <div class="route-meta">
                        @if($closure->starts_at)<span>Vanaf {{ $closure->starts_at->timezone('Europe/Amsterdam')->format('d-m H:i') }}</span>@endif
                        @if($closure->ends_at)<span>Tot {{ $closure->ends_at->timezone('Europe/Amsterdam')->format('d-m H:i') }}</span>@else<span>Eindtijd niet bekend</span>@endif
                    </div>
                    @if($closure->source === 'ndw_planning')<p class="muted-text">Geplande periode; er kunnen afzonderlijke tijden of dagen gelden. Controleer de toelichting en situatie ter plaatse.</p>@endif
                </article>
            @endforeach
            @if($closures->isEmpty())
                <p class="muted-text">Geen passende afsluitingen gevonden in de beschikbare gegevens. NDW geeft niet bij iedere melding een leesbare wegnaam; een lege lijst is dus geen bewijs dat een weg open is.</p>
            @endif
        </div>
    </section>
</div>
@endsection
