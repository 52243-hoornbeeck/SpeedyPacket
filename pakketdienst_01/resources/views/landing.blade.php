@extends('layouts.guest')
@section('title', 'Snel en veilig verzenden')
@section('content')
<section class="hero public-wrap">
    <div class="hero-copy">
        <span class="eyebrow"><span class="secure-dot"></span> SPEEDYPACKAGE · DEELOPLEVERING 2/5</span>
        <h1>Je pakket.<br>Iedere stap <em>in beeld.</em></h1>
        <p>Meld pakketten digitaal aan en bekijk je geregistreerde zendingen. Deze deelversie bevat het klantportaal, de eerste pakketstatus en het digitale verzendlabel.</p>
        <div class="button-row">@auth<a class="button primary" href="{{ route('dashboard') }}">Naar mijn dashboard →</a>@else<a class="button primary" href="{{ route('register') }}">Pakket aanmelden →</a><a class="button secondary" href="{{ route('login') }}">Mijn pakket volgen</a>@endauth</div>
        <div class="hero-trust"><span>✓ Veilige toegang</span><span>✓ Unieke Track & Trace</span><span>✓ 12 provincies</span></div>
    </div>
    <div class="hero-visual" aria-label="Illustratie van het geplande pakketproces">
        <div class="mock-top"><span class="mock-icon">↗</span><div><strong>Van aanmelden naar bezorgen</strong><small>Illustratie van het toekomstige pakketproces</small></div><span class="badge teal">Track & Trace</span></div>
        <div class="mock-map"><div class="map-grid"></div><svg viewBox="0 0 320 154" role="img" aria-label="Route van verzender naar ontvanger"><path d="M27 112 C61 112 57 38 105 50 S155 129 197 80 260 32 293 47" fill="none" stroke="#9ddacd" stroke-width="12" stroke-linecap="round" stroke-dasharray="1 17"/><path d="M27 112 C61 112 57 38 105 50 S155 129 197 80 260 32 293 47" fill="none" stroke="#008272" stroke-width="3" stroke-linecap="round" stroke-dasharray="6 9"/><circle cx="27" cy="112" r="11" fill="#008272" stroke="white" stroke-width="4"/><circle cx="293" cy="47" r="11" fill="#f5ba45" stroke="white" stroke-width="4"/><circle cx="161" cy="96" r="16" fill="#fff" stroke="#008272" stroke-width="3"/><path d="m154 96 4 4 9-9" stroke="#008272" fill="none" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Verzender</span><span>Ontvanger</span></div>
        <div class="mock-progress"><span class="step-bubble current">1</span><span class="step-line muted"></span><span class="step-bubble">2</span><span class="step-line muted"></span><span class="step-bubble">3</span><span class="step-line muted"></span><span class="step-bubble">4</span></div>
        <div class="mock-labels"><span>Aangemeld</span><span>Gesorteerd</span><span>Onderweg</span><span>Afgeleverd</span></div>
        <div class="mock-notice"><span class="secure-dot"></span> De eerste stap: pakket aangemeld.</div>
    </div>
</section>
<section class="public-wrap features"><div class="section-heading"><span class="eyebrow">ÉÉN PAKKETPROCES</span><h2>Alles op de juiste plek.</h2><p>In deze deeloplevering: van aanmelden tot het eerste label.</p></div>
    <div class="feature-grid">
        <article class="feature"><span class="feature-icon">▤</span><h3>Digitaal aanmelden</h3><p>Vul het adres en de pakketgegevens in. Je krijgt direct een label met een unieke QR-code.</p></article>
        <article class="feature"><span class="feature-icon">⌕</span><h3>Track & Trace</h3><p>Zoek je aangemelde pakketten, uitsluitend met je eigen beveiligde account.</p></article>
        <article class="feature"><span class="feature-icon">▦</span><h3>Provincie en rayon</h3><p>De postcodecontrole bepaalt de bestemming. Bij een storing kun je de provincie bevestigen.</p></article>
    </div>
</section>
@endsection
