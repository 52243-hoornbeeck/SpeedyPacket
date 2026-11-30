@if (session('status'))
    @php($messages = ['verification-link-sent' => 'Er is een nieuwe verificatielink verstuurd.', 'two-factor-authentication-enabled' => 'Scan de QR-code en bevestig de extra beveiliging.', 'passwords.sent' => 'Als dit account bestaat, ontvangt het een herstellink.', 'passwords.reset' => 'Je wachtwoord is gewijzigd.'])
    <div class="notice success" role="status">{{ $messages[session('status')] ?? __(session('status')) }}</div>
@endif
@if ($errors->any())
    <div class="notice error" role="alert"><strong>Controleer de volgende gegevens.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
