<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;

Artisan::command('speedy:demo-klanten', function () {
    if (!app()->environment('local') || config('mail.default') !== 'log') {
        $this->error('Demoaccounts zijn uitsluitend voor de afzonderlijke lokale deeloplevering.');
        return 1;
    }
    if (!$this->confirm('Twee fictieve klantaccounts maken in deze testdatabase?', false)) {
        return 0;
    }
    foreach (['verzender', 'ontvanger'] as $role) {
        $email = 'demo-'.$role.'@speedypackage.test';
        if (User::where('email',$email)->exists()) {
            $this->line($email.' bestaat al; niet gewijzigd.');
            continue;
        }
        $password = bin2hex(random_bytes(16));
        $account = new User(['name'=>'Demo '.$role,'email'=>$email,'password'=>$password]);
        $account->forceFill(['email_verified_at'=>now()])->save();
        $this->line($email.' — lokaal testwachtwoord: '.$password);
    }
    $this->info('Stel voor beide accounts bij de eerste login de verplichte 2FA in.');
    return 0;
})->purpose('Maak twee fictieve klanten aan in de lokale deeloplevering');
