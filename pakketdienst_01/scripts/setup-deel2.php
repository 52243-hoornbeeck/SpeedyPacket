<?php

// Initialiseer uitsluitend de afzonderlijke deeloplevering.
declare(strict_types=1);

$root = dirname(__DIR__);
$envPath = $root.DIRECTORY_SEPARATOR.'.env';
$database = $root.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'deel2.sqlite';

if (!is_file($root.'/vendor/autoload.php')) {
    fwrite(STDERR, "Voer eerst composer install uit.\n");
    exit(1);
}

require $root.'/vendor/autoload.php';

if (!is_file($envPath) && !copy($root.'/.env.example', $envPath)) {
    fwrite(STDERR, "Het aanmaken van .env is mislukt.\n");
    exit(1);
}

$contents = file_get_contents($envPath);
try {
    $settings = \Dotenv\Dotenv::parse($contents);
} catch (\Throwable) {
    fwrite(STDERR, "De lokale .env is ongeldig.\n");
    exit(1);
}

if (($settings['DB_CONNECTION'] ?? null) !== 'sqlite'
    || ($settings['DB_DATABASE'] ?? null) !== 'database/deel2.sqlite') {
    fwrite(STDERR, "Gebruik alleen de .env van deze deeloplevering, niet die van de oorspronkelijke website.\n");
    exit(1);
}

$settingsToGenerate = [
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'QR_SIGNING_SECRET' => bin2hex(random_bytes(32)),
];

foreach ($settingsToGenerate as $key => $value) {
    if (trim($settings[$key] ?? '') === '') {
        $replacement = $key.'='.$value;
        if (preg_match('/^'.preg_quote($key, '/').'[ \t]*=/m', $contents)) {
            $contents = preg_replace_callback('/^'.preg_quote($key, '/').'[ \t]*=[^\r\n]*/m', fn () => $replacement, $contents);
        } else {
            $contents = rtrim($contents).PHP_EOL.$replacement.PHP_EOL;
        }
    }
}

if (file_put_contents($envPath, $contents, LOCK_EX) === false) {
    fwrite(STDERR, "Het opslaan van .env is mislukt.\n");
    exit(1);
}

if (!is_file($database) && !touch($database)) {
    fwrite(STDERR, "Het aanmaken van de eigen SQLite-database is mislukt.\n");
    exit(1);
}

echo "Lokale instellingen gereed. Voer php artisan migrate uit.\n";
