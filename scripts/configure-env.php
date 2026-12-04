<?php

// Maak de lokale configuratie aan zonder sleutels naar de terminal te schrijven.
$projectRoot = dirname(__DIR__);
$envFile = $projectRoot.'/.env';
$sourceFile = is_file($envFile) ? $envFile : $projectRoot.'/.env.example';
$configuration = file_get_contents($sourceFile);

if ($configuration === false) {
    throw new RuntimeException('Het configuratiebestand kan niet worden gelezen.');
}

$settings = [
    'APP_NAME' => '"Pakketdienst"',
    'APP_LOCALE' => 'nl',
    'APP_FALLBACK_LOCALE' => 'en',
    'DB_CONNECTION' => 'mysql',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '3306',
    'DB_DATABASE' => 'pakketdienst',
    'DB_USERNAME' => 'root',
    'DB_CHARSET' => 'utf8mb4',
    'DB_COLLATION' => 'utf8mb4_unicode_ci',
    'DB_TIMEZONE' => '"+00:00"',
    'SESSION_DRIVER' => 'file',
    'SESSION_ENCRYPT' => 'true',
    'CACHE_STORE' => 'file',
    'QUEUE_CONNECTION' => 'sync',
];

// Behoud een eventueel al ingesteld lokaal databasewachtwoord.
if (! preg_match('/^DB_PASSWORD=.*$/m', $configuration)) {
    $settings['DB_PASSWORD'] = '';
}

// Behoud aanwezige sleutels, zodat versleutelde gegevens geldig blijven.
foreach (['APP_KEY', 'QR_SIGNING_SECRET'] as $name) {
    $pattern = '/^'.preg_quote($name, '/').'=(.*)$/m';
    $value = preg_match($pattern, $configuration, $matches)
        ? trim($matches[1], " \t\r\n\"'")
        : '';

    if ($value === '') {
        $settings[$name] = $name === 'APP_KEY'
            ? 'base64:'.base64_encode(random_bytes(32))
            : bin2hex(random_bytes(32));
    }
}

foreach ($settings as $name => $value) {
    $line = $name.'='.$value;
    $pattern = '/^'.preg_quote($name, '/').'=[^\r\n]*/m';

    if (preg_match($pattern, $configuration)) {
        $configuration = preg_replace_callback($pattern, fn () => $line, $configuration);
    } else {
        $configuration = rtrim($configuration)."\n".$line."\n";
    }
}

if (file_put_contents($envFile, $configuration, LOCK_EX) === false) {
    throw new RuntimeException('De lokale configuratie kan niet worden opgeslagen.');
}

echo "Lokale configuratie aangemaakt of bijgewerkt.\n";
