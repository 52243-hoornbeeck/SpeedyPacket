<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>@yield('title', 'Dashboard') | SpeedyPackage</title>
    <link rel="stylesheet" href="{{ asset('css/speedypackage.css') }}">
    <link rel="stylesheet" href="{{ asset('css/zomer.css') }}?v=4">
    <link rel="stylesheet" href="{{ asset('css/examen.css') }}?v=5">
    <link rel="icon" href="{{ asset('images/speedypackage-logo.svg') }}" type="image/svg+xml">
    @stack('scripts')
    <script defer src="{{ asset('js/speedypackage.js') }}?v=3.1"></script>
</head>
<body class="app-body">
@php($user = auth()->user())
@php($roles = ['klant' => 'Klant', 'distributie' => 'Distributiemedewerker', 'koerier' => 'Chauffeur', 'beheerder' => 'ICT-beheerder'])
<a href="#main-content" class="skip-link">Ga naar de inhoud</a>
<aside class="sidebar" id="sidebar">
    <x-brand />
    <span class="sidebar-label">WERKOMGEVING</span>
    <nav aria-label="Werkmenu" class="sidebar-nav">
        <a class="{{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}"><span class="nav-icon" aria-hidden="true">⌂</span> Overzicht</a>
        @unless($user->hasRole('beheerder'))
            <a class="{{ request()->routeIs('shipments.index','shipments.show','shipments.edit') ? 'active' : '' }}" href="{{ route('shipments.index') }}"><span class="nav-icon" aria-hidden="true">▤</span> {{ $user->hasRole('koerier') ? 'Mijn bezorgingen' : 'Pakketten' }}</a>
            @if($user->hasRole('klant') || $user->hasRole('distributie'))
                <a class="{{ request()->routeIs('shipments.create') ? 'active' : '' }}" href="{{ route('shipments.create') }}"><span class="nav-icon" aria-hidden="true">＋</span> Pakket aanmelden</a>
            @endif
            <a class="{{ request()->routeIs('shipments.lookup') ? 'active' : '' }}" href="{{ route('shipments.lookup') }}"><span class="nav-icon" aria-hidden="true">⌕</span> Track & Trace</a>
            <a class="{{ request()->routeIs('scans.*') ? 'active' : '' }}" href="{{ route('scans.index') }}"><span class="nav-icon" aria-hidden="true">▦</span> Pakket scannen</a>
        @endunless
        @if($user->hasRole('koerier'))<a class="{{ request()->routeIs('courier.route*') ? 'active' : '' }}" href="{{ route('courier.route') }}"><span class="nav-icon" aria-hidden="true">⌖</span> Mijn route</a>@endif
        @if($user->hasRole('distributie'))<a class="{{ request()->routeIs('depot.sorting') ? 'active' : '' }}" href="{{ route('depot.sorting') }}"><span class="nav-icon" aria-hidden="true">▧</span> Sorteercentrum</a>@endif
        @if($user->hasRole('beheerder'))<a class="{{ request()->routeIs('admin.users') ? 'active' : '' }}" href="{{ route('admin.users') }}"><span class="nav-icon" aria-hidden="true">♙</span> Gebruikersbeheer</a>@endif
    </nav>
    <div class="sidebar-bottom"><span class="secure-label"><span class="secure-dot"></span> 2FA actief</span><a href="{{ route('security.setup') }}">Accountbeveiliging</a><form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="sign-out">Uitloggen ↗</button></form></div>
</aside>
<div class="app-main">
    <header class="topbar">
        <button type="button" class="mobile-menu" data-menu-toggle aria-expanded="false" aria-controls="sidebar">☰ <span>Menu</span></button>
        <div class="breadcrumb">SpeedyPackage <span>/</span> @yield('title', 'Overzicht')</div>
        <div class="profile"><span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span><span><strong>{{ $user->name }}</strong><small>{{ $roles[$user->account_role] ?? 'Gebruiker' }}</small></span></div>
    </header>
    <main class="content" id="main-content">
        <x-flash />
        @yield('content')
    </main>
    <footer class="app-footer">SpeedyPackage &copy; {{ date('Y') }} <span>Veilige werkruimte</span></footer>
</div>
</body>
</html>
