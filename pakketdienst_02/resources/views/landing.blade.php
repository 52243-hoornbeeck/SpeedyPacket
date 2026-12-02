@extends('layouts.guest')
@section('title', 'Snel en veilig verzenden')
@section('content')
<section class="hero public-wrap">
    <div class="hero-copy">
        <span class="eyebrow summer-kicker"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="4.3" fill="#f9cc58"/><path d="M12 1v3m0 16v3M1 12h3m16 0h3M4.2 4.2l2.2 2.2m11.2 11.2 2.2 2.2m0-15.6-2.2 2.2M6.4 17.6l-2.2 2.2"/></svg> HELDER ZICHT OP JE ZENDING</span>
        <h1>Je pakket,<br>in goede <em>handen.</em></h1>
        <p>Van je eerste verzendlabel tot de laatste aflevering: volg je pakket door heel Nederland met SpeedyPackage.</p>
        <div class="button-row">
            @auth
                <a class="button primary" href="{{ route('dashboard') }}">Naar mijn dashboard</a>
            @else
                <a class="button primary" href="{{ route('register') }}">Pakket aanmelden</a>
                <a class="button secondary" href="{{ route('login') }}">Mijn pakket volgen</a>
            @endauth
        </div>
        <div class="hero-trust"><span>Veilige toegang met 2FA</span><span>Unieke Track &amp; Trace</span><span>12 provincies</span></div>
    </div>
    <div class="hero-visual" aria-label="Illustratie van het pakketproces">
        <div class="mock-top"><span class="mock-icon"><img src="{{ asset('images/speedypackage-logo.svg') }}" width="36" alt=""></span><div><strong>Van kust tot stad</strong><small>Illustratie van de pakketreis</small></div><span class="badge blue">Track &amp; Trace</span></div>
        <div class="mock-map"><div class="map-grid"></div>
            <svg viewBox="0 0 320 154" role="img" aria-label="Route van verzender naar ontvanger">
                <circle cx="263" cy="31" r="32" fill="#f9cc58" opacity=".8"/>
                <path d="M0 113Q50 91 100 117T205 115T320 112V154H0Z" fill="#b9e3ed" opacity=".8"/>
                <path d="M0 133Q55 115 103 136T213 133T320 130V154H0Z" fill="#88c6db" opacity=".8"/>
                <path d="M27 112C61 112 57 38 105 50S155 129 197 80 260 32 293 47" fill="none" class="route-light" stroke-width="12" stroke-linecap="round" stroke-dasharray="1 17"/>
                <path d="M27 112C61 112 57 38 105 50S155 129 197 80 260 32 293 47" fill="none" class="route-main" stroke-width="3" stroke-linecap="round" stroke-dasharray="6 9"/>
                <circle cx="27" cy="112" r="11" fill="#3156a4" stroke="white" stroke-width="4"/><circle cx="293" cy="47" r="11" fill="#f9cc58" stroke="white" stroke-width="4"/>
                <rect x="145" y="80" width="32" height="32" rx="8" fill="#fff" stroke="#3156a4" stroke-width="2"/>
                <path d="m151 89 10-5 10 5v12l-10 5-10-5Zm0 0 10 5 10-5m-10 5v12" fill="none" stroke="#3156a4" stroke-width="1.5" stroke-linejoin="round"/>
            </svg><span>Verzender</span><span>Ontvanger</span></div>
        <div class="mock-progress"><span class="step-bubble done">1</span><span class="step-line"></span><span class="step-bubble done">2</span><span class="step-line"></span><span class="step-bubble current">3</span><span class="step-line muted"></span><span class="step-bubble">4</span></div>
        <div class="mock-labels"><span>Aangemeld</span><span>Gesorteerd</span><span>Onderweg</span><span>Afgeleverd</span></div>
        <div class="mock-notice"><span class="secure-dot"></span> Elke geldige scan telt mee.</div>
    </div>
</section>
<section class="public-wrap features">
    <div class="section-heading"><span class="eyebrow">Een duidelijk pakketproces</span><h2>Alles op de juiste plek</h2><p>Van aanmelden naar sorteren, bezorgen en factureren.</p></div>
    <div class="feature-grid">
        <article class="feature"><span class="feature-icon">01</span><h3>Digitaal aanmelden</h3><p>Vul het adres en de pakketgegevens in. Je krijgt een label met een unieke QR-code.</p></article>
        <article class="feature"><span class="feature-icon">02</span><h3>Track &amp; Trace</h3><p>Bekijk de geregistreerde stappen van je pakket met je beveiligde account.</p></article>
        <article class="feature"><span class="feature-icon">03</span><h3>Bezorgen en verwerken</h3><p>Scans begeleiden het pakket naar het juiste rayon. Ook afwijkingen en retouren blijven zichtbaar.</p></article>
    </div>
</section>
<section class="public-wrap journey-overview" aria-label="Pakketstatussen">
    <div class="section-heading"><span class="eyebrow">De pakketreis</span><h2>Van de eerste tot de dertiende stap</h2><p>Dit zijn de hoofdstappen die een pakket doorloopt. Je ziet de werkelijk geregistreerde status na inloggen.</p></div>
    <ol class="journey-steps">
        @foreach(\App\Enums\PakketStatus::hoofdstappen() as $stap)
            <li class="journey-step"><span class="journey-number">{{ $loop->iteration }}</span><span class="journey-label"><strong>{{ $stap->label() }}</strong></span></li>
        @endforeach
    </ol>
    <details class="journey-extra"><summary>Ook bij een afwijking weten waar je pakket is</summary>
        <div class="journey-extra-grid">
            @foreach(\App\Enums\PakketStatus::afwijkingen() as $stap)
                <div class="extra-step">{{ $stap->label() }}</div>
            @endforeach
        </div>
    </details>
</section>
@endsection
