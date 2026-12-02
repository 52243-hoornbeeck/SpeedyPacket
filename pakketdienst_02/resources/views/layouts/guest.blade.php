<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>@yield('title', 'SpeedyPackage') | SpeedyPackage</title>
    <link rel="stylesheet" href="{{ asset('css/speedypackage.css') }}">
    <link rel="stylesheet" href="{{ asset('css/zomer.css') }}?v=4">
    <link rel="icon" href="{{ asset('images/speedypackage-logo.svg') }}" type="image/svg+xml">
    <script defer src="{{ asset('js/speedypackage.js') }}"></script>
</head>
<body class="guest-body">
<header class="public-header"><div class="public-header-inner">
    <x-brand />
    <nav aria-label="Hoofdnavigatie" class="public-nav">
        @auth
            <a href="{{ route('dashboard') }}" class="button secondary small">Dashboard</a>
            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="button ghost small">Uitloggen</button></form>
        @else
            <a href="{{ route('login') }}" class="button ghost small">Inloggen</a>
            <a href="{{ route('register') }}" class="button primary small">Account maken</a>
        @endauth
    </nav>
</div></header>
<main id="main-content">@yield('content')</main>
<footer class="public-footer"><div><strong>SpeedyPackage</strong><span>Van aanmelding tot aflevering.</span></div><span>Veilig pakketbeheer · Nederland</span></footer>
</body>
</html>
