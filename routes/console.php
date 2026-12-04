<?php

use App\Models\BillingClient;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Billing\BillingPush;
use App\Services\Demo\DemoDataService;
use App\Services\Traffic\NdwFeedFout;
use App\Services\Traffic\NdwWegafsluitingen;
use App\Services\Shipments\TrackingMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\Facades\Artisan;

Artisan::command('speedy:maak-beheerder', function () {
    if (User::where('account_role', 'beheerder')->where('is_active', true)->exists()) {
        $this->error('Er bestaat al een actieve beheerder. Gebruik het gebruikersbeheer.');
        return 1;
    }
    $name = $this->ask('Naam');
    $email = strtolower(trim((string) $this->ask('Je eigen e-mailadres')));
    $password = $this->secret('Nieuw wachtwoord (minimaal 12 tekens)');
    $confirmation = $this->secret('Herhaal wachtwoord');
    $validator = Validator::make(['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirmation], [
        'name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email:rfc', 'max:254', 'unique:users,email'],
        'password' => ['required', 'string', Password::min(12), 'confirmed', 'max:72'],
    ]);
    if ($validator->fails() || strlen((string) $password) > 72) {
        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }
        $this->error('Gebruik een nieuw account en een geldig wachtwoord van maximaal 72 bytes.');
        return 1;
    }
    $created = DB::transaction(function () use ($name, $email, $password) {
        if (User::where('account_role', 'beheerder')->where('is_active', true)->lockForUpdate()->exists()) {
            return false;
        }
        $user = new User(['name' => $name, 'email' => $email, 'password' => Hash::make($password)]);
        // De eigenaar van deze lokale installatie bevestigt hier zelf zijn eigen adres.
        $user->forceFill(['account_role' => 'beheerder', 'is_active' => true, 'email_verified_at' => now()])->save();
        return true;
    });
    $this->info($created ? 'Beheerder aangemaakt. Log in en stel je verplichte 2FA in.' : 'Er bestaat inmiddels al een beheerder.');
    return $created ? 0 : 1;
})->purpose('Maak de eerste beheerder interactief aan, zonder standaardwachtwoord');

Artisan::command('speedy:facturatietoken {naam}', function (string $naam) {
    $client = BillingClient::firstOrCreate(['name' => $naam]);
    if (! $client->is_active) {
        $this->error('Deze facturatieclient is uitgeschakeld.');
        return 1;
    }
    if (! $this->confirm('Een nieuw tijdelijk facturatietoken maken?', false)) {
        return 0;
    }
    $issued = $client->createToken('facturatie');
    $this->line('Client-ID: '.$client->id);
    $this->line('Token (24 uur geldig, bewaar dit veilig):');
    $this->line($issued->plainTextToken);
    return 0;
})->purpose('Maak een beperkt API-token voor een facturatiesysteem');

Artisan::command('speedy:demo-accounts', function () {
    if (! app()->environment('local') || config('mail.default') !== 'log') {
        $this->error('Demoaccounts zijn alleen beschikbaar in de lokale ontwikkelomgeving met mail naar het logbestand.');
        return 1;
    }
    if (! $this->confirm('Vier fictieve accounts toevoegen voor de acceptatietest? Verplichte 2FA blijft actief.', false)) {
        return 0;
    }
    $accounts = [
        ['Voorbeeld verzender', 'demo-verzender@speedypackage.test', 'klant', null],
        ['Voorbeeld ontvanger', 'demo-ontvanger@speedypackage.test', 'klant', null],
        ['Voorbeeld distributie', 'demo-depot@speedypackage.test', 'distributie', null],
        ['Voorbeeld chauffeur', 'demo-chauffeur@speedypackage.test', 'koerier', 'UT'],
    ];
    foreach ($accounts as [$name, $email, $role, $region]) {
        if (User::where('email', $email)->exists()) {
            $this->line($email.' bestaat al; niet gewijzigd.');
            continue;
        }
        $password = bin2hex(random_bytes(16));
        $user = new User(['name' => $name, 'email' => $email, 'password' => Hash::make($password)]);
        $user->forceFill(['account_role' => $role, 'courier_region_code' => $region, 'is_active' => true, 'email_verified_at' => now()])->save();
        $this->line($email.' — tijdelijk testwachtwoord: '.$password);
    }
    $this->info('Bewaar de tijdelijke wachtwoorden veilig. Stel per account bij het inloggen 2FA in.');
    return 0;
})->purpose('Maak op verzoek fictieve lokale accounts met willekeurige wachtwoorden');

Artisan::command('speedy:demo-data', function (DemoDataService $demo) {
    if (! app()->environment('local') || config('mail.default') !== 'log') {
        $this->error('Demodata is uitsluitend beschikbaar in de lokale testomgeving met de logmailer.');
        return 1;
    }
    if (! $this->confirm('Fictieve pakketten en verkeersmeldingen toevoegen? Bestaande pakketten en 2FA blijven behouden.', false)) {
        return 0;
    }
    try {
        $result = $demo->maak();
    } catch (\RuntimeException $error) {
        $this->error($error->getMessage());
        return 1;
    }
    foreach ($result['accounts'] as $account) {
        $this->line($account['email'].' - nieuw tijdelijk testwachtwoord: '.$account['password']);
    }
    $this->info($result['created'].' nieuwe pakketten; '.$result['packets'].' demopakketten en '.$result['closures'].' fictieve wegafsluitingen beschikbaar.');
    $this->line('Log in met een demoaccount en stel 2FA in. Open als demo-chauffeur Mijn route, kies Utrecht, A12 en DEMO.');
    $this->line('Bestaande demoaccounts en hun wachtwoorden zijn niet gewijzigd. Demopakketten worden nooit naar echte facturatie of mail gestuurd.');
    return 0;
})->purpose('Maak veilige fictieve gegevens voor de P09-demonstratie');

Artisan::command('speedy:wegafsluitingen', function (NdwWegafsluitingen $ndw) {
    try {
        $import = $ndw->vernieuw();
        $this->info($import->record_count.' wegaanduidingen/meldingen ingelezen uit NDW Open Data.');
        return 0;
    } catch (NdwFeedFout $error) {
        $this->error($error->getMessage().' Een eerdere import blijft behouden.');
        return 1;
    } catch (\Throwable) {
        $this->error('De NDW-feed kon niet worden ingelezen. Een eerdere import blijft behouden.');
        return 1;
    }
})->purpose('Werk de openbare wegafsluitingen bij');

Artisan::command('speedy:wegplanning {--bestand= : Pad naar een gedownload officieel NDW-planningsbestand}', function (NdwWegafsluitingen $ndw) {
    try {
        $import = $ndw->vernieuwPlanning($this->option('bestand'));
        $this->info($import->record_count.' wegaanduidingen/meldingen uit de NDW-planning ingelezen.');
        $this->line($import->unknown_road_count.' zonder afzonderlijke wegnaam; de locatieomschrijving blijft doorzoekbaar.');
        return 0;
    } catch (NdwFeedFout $error) {
        $this->error($error->getMessage().' Een eerdere import blijft behouden.');
        return 1;
    } catch (\Throwable) {
        $this->error('De NDW-planning kon niet worden ingelezen. Een eerdere import blijft behouden.');
        return 1;
    }
})->purpose('Lees de actuele openbare NDW-planning; optioneel vanuit een lokaal NDW-bestand');

Artisan::command('speedy:trackingmail', function (TrackingMail $mail) {
    // Oude voorbeeldzendingen uit stap 1 worden niet automatisch gemaild.
    $shipments = Shipment::whereNull('demo_key')->whereNotNull('package_type')->whereNull('tracking_mail_sent_at')->orderBy('id')->limit(30)->get();
    $sent = $shipments->filter(fn (Shipment $shipment) => $mail->send($shipment))->count();
    $this->info($sent.' Track & Trace-mails verwerkt.');
})->purpose('Probeer nog niet verzonden Track & Trace-mails opnieuw');

Artisan::command('speedy:facturatie-push', function (BillingPush $push) {
    $this->info($push->dispatch().' afleveringen door het facturatiesysteem bevestigd.');
})->purpose('Verstuur afgeleverde pakketten naar een ingestelde HTTPS-koppeling');

Schedule::command('speedy:trackingmail')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('speedy:facturatie-push')->everyMinute()->withoutOverlapping()->when(fn () => config('speedy.billing.mode') === 'push');
Schedule::command('speedy:wegafsluitingen')->everyTenMinutes()->withoutOverlapping()->when(fn () => config('speedy.traffic.refresh_enabled', false));
