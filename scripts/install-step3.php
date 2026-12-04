<?php

declare(strict_types=1);

// Installeert uitsluitend de bestanden uit de geteste stap 3-manifestatie.
// Start via de reeds vertrouwde projectlokale PHP-installatie, niet via PowerShell-scripts.
if (PHP_SAPI !== 'cli' || PHP_VERSION_ID < 80300) {
    fwrite(STDERR, "Gebruik de PHP-installatie uit stap 2 in de opdrachtprompt.\n");
    exit(1);
}

function insidePath(string $base, string $path): bool
{
    $base = rtrim(str_replace('\\', '/', $base), '/');
    $path = str_replace('\\', '/', $path);
    if (PHP_OS_FAMILY === 'Windows') {
        $base = strtolower($base);
        $path = strtolower($path);
    }
    return $path === $base || str_starts_with($path, $base.'/');
}

function filePath(string $base, string $relative): string
{
    if (! preg_match('~^(?:app/|bootstrap/|config/|database/migrations/|docs/|lang/|public/css/|public/js/|resources/views/|routes/|scripts/|tests/).+\z|^(?:README\.md|\.env\.example)$~D', $relative)
        || preg_match('~(?:^|/)\.\.?(?:/|$)~', $relative) || str_contains($relative, '\\') || str_contains($relative, ':')) {
        throw new RuntimeException('Ongeldig bestandspad in installatiemanifest.');
    }
    $path = $base.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    $existing = $path;
    while (! file_exists($existing) && ! is_link($existing)) {
        $existing = dirname($existing);
    }
    $resolved = realpath($existing);
    if ($resolved === false || ! insidePath($base, $resolved)) {
        throw new RuntimeException('Een bestandspad verwijst buiten de projectmap: '.$relative);
    }
    return $path;
}

function makeDirectory(string $path): void
{
    if (! is_dir($path) && ! mkdir($path, 0700, true) && ! is_dir($path)) {
        throw new RuntimeException('Map kon niet worden aangemaakt.');
    }
}

function runProcess(array $arguments, string $cwd, array $environment, ?string $outputFile = null, ?string $errorFile = null): void
{
    $streams = $outputFile === null
        ? [0 => STDIN, 1 => STDOUT, 2 => STDERR]
        : [0 => ['pipe', 'r'], 1 => ['file', $outputFile, 'wb'], 2 => ['file', $errorFile, 'ab']];
    $process = proc_open($arguments, $streams, $pipes, $cwd, $environment, ['bypass_shell' => true]);
    if (! is_resource($process)) {
        throw new RuntimeException('Een installatieopdracht kon niet worden gestart.');
    }
    foreach ($pipes as $pipe) {
        fclose($pipe);
    }
    if (proc_close($process) !== 0) {
        throw new RuntimeException($outputFile === null ? 'Een Artisan-opdracht is mislukt.' : 'De database-back-up is mislukt. Er wordt niets overschreven.');
    }
}

$maintenance = false;
$changesStarted = false;
$backup = null;
$artisan = null;
try {
    $source = realpath(dirname(__DIR__));
    $targetArgument = $argv[1] ?? 'C:\\xampp\\htdocs\\pakketdienst';
    $checkOnly = in_array('--check', $argv, true);
    if ($targetArgument === '--check') {
        $targetArgument = 'C:\\xampp\\htdocs\\pakketdienst';
    }
    $target = realpath($targetArgument);
    if (! $source || ! $target || strcasecmp($source, $target) === 0 || strcasecmp(basename($target), 'pakketdienst') !== 0
        || ! is_file($target.'/artisan') || ! is_file($target.'/vendor/autoload.php') || ! is_file($target.'/.env')) {
        throw new RuntimeException('Kies de bestaande XAMPP-map pakketdienst waarin stap 2 is geïnstalleerd.');
    }
    $project = json_decode(file_get_contents($target.'/composer.json'), true, 512, JSON_THROW_ON_ERROR);
    if (($project['name'] ?? null) !== 'speedypacket/pakketdienst') {
        throw new RuntimeException('Dit is niet het verwachte SpeedyPackage-project.');
    }
    if (is_file($target.'/storage/framework/down')) {
        throw new RuntimeException('Het project staat al in onderhoudsmodus. Controleer eerst een eventuele eerdere installatie.');
    }

    $manifest = json_decode(file_get_contents(__DIR__.'/step3-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    if (($manifest['version'] ?? null) !== 3 || empty($manifest['files'])) {
        throw new RuntimeException('Het stap 3-manifest ontbreekt of is ongeldig.');
    }
    $pending = [];
    $conflicts = [];
    foreach ($manifest['files'] as $entry) {
        $relative = $entry['path'];
        $sourceFile = filePath($source, $relative);
        $targetFile = filePath($target, $relative);
        if (! is_file($sourceFile) || hash_file('sha256', $sourceFile) !== $entry['after']) {
            throw new RuntimeException('Een geleverd bronbestand is gewijzigd of ontbreekt: '.$relative);
        }
        $actual = is_file($targetFile) ? hash_file('sha256', $targetFile) : null;
        if ($actual === $entry['after']) {
            continue;
        }
        if ($actual !== $entry['before'] || (file_exists($targetFile) && ! is_file($targetFile))) {
            $conflicts[] = $relative;
        } else {
            $pending[] = ['relative'=>$relative,'source'=>$sourceFile,'target'=>$targetFile,'before'=>$actual];
        }
    }
    if ($conflicts) {
        throw new RuntimeException("De volgende bestanden zijn intussen gewijzigd. Niets is overschreven:\n".implode("\n", $conflicts));
    }

    require $target.'/vendor/autoload.php';
    $settings = \Dotenv\Dotenv::parse(file_get_contents($target.'/.env'));
    if (($settings['APP_ENV'] ?? '') !== 'local' || ! in_array($settings['DB_CONNECTION'] ?? '', ['mysql','mariadb'], true)
        || ($settings['DB_DATABASE'] ?? '') !== 'pakketdienst' || ! in_array($settings['DB_HOST'] ?? '', ['127.0.0.1','localhost'], true)
        || (! empty($settings['DB_URL']) && $settings['DB_URL'] !== 'null')) {
        throw new RuntimeException('De update is alleen bedoeld voor de bestaande lokale pakketdienst-database.');
    }
    $port = filter_var($settings['DB_PORT'] ?? '3306', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>65535]]);
    if ($port === false) {
        throw new RuntimeException('De databasepoort is ongeldig.');
    }
    $database = $settings['DB_DATABASE'];
    $user = $settings['DB_USERNAME'] ?? '';
    $password = $settings['DB_PASSWORD'] ?? '';
    $pdo = new PDO('mysql:host='.$settings['DB_HOST'].';port='.$port.';dbname='.$database.';charset=utf8mb4', $user, $password, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('SET SESSION TRANSACTION READ ONLY');
    $pdo->beginTransaction();
    $statusCount = (int) $pdo->query('SELECT COUNT(*) FROM shipment_statuses')->fetchColumn();
    $shipmentCount = (int) $pdo->query('SELECT COUNT(*) FROM shipments')->fetchColumn();
    $pdo->rollBack();
    $pdo = null;
    if (! in_array($statusCount, [5,18], true)) {
        throw new RuntimeException('De pakketstatussen passen niet bij stap 2 of stap 3.');
    }

    $xamppRoot = dirname($target, 2);
    $dumpExecutable = $xamppRoot.'/mysql/bin/mysqldump.exe';
    if (! is_file($dumpExecutable)) {
        throw new RuntimeException('XAMPP mysqldump ontbreekt. Maak geen update zonder database-back-up.');
    }
    printf("Controle geslaagd: %d bestanden te installeren, %d bestaande pakketten, %d statussen.\n", count($pending), $shipmentCount, $statusCount);
    if ($checkOnly) {
        exit(0);
    }

    echo "De website gaat tijdelijk in onderhoud. Er wordt een back-up gemaakt van bronbestanden en database.\n";
    echo "De .env, PHP-installatie, Composer-pakketten en bestaande pakketgegevens blijven behouden.\n";
    echo 'Typ JA om de update uit te voeren: ';
    if (strtoupper(trim((string) fgets(STDIN))) !== 'JA') {
        echo "Installatie geannuleerd. Er is niets gewijzigd.\n";
        exit(0);
    }

    $backup = $xamppRoot.'/speedypackage-backups/stap3-'.date('Ymd-His').'-'.bin2hex(random_bytes(3));
    makeDirectory($backup);
    if (! insidePath($xamppRoot, realpath($backup))) {
        throw new RuntimeException('De back-upmap ligt buiten de XAMPP-map.');
    }
    $env = getenv();
    foreach (['APP_ENV','APP_KEY','APP_URL','QR_SIGNING_SECRET','DB_CONNECTION','DB_HOST','DB_DATABASE','DB_USERNAME','DB_PASSWORD','DB_PORT'] as $key) {
        if (array_key_exists($key, $settings)) {
            $env[$key] = (string) $settings[$key];
        }
    }
    $env['DB_URL'] = '';
    $artisan = fn (array $args) => runProcess([PHP_BINARY, $target.'/artisan', ...$args, '--no-interaction'], $target, $env);
    $artisan(['down','--retry=60']);
    $maintenance = true;

    // mysqldump ontvangt het bestaande databasewachtwoord uitsluitend in zijn procesomgeving.
    $dumpEnv = array_replace($env, ['MYSQL_PWD'=>$password]);
    runProcess([$dumpExecutable, '--host='.$settings['DB_HOST'], '--port='.$port, '--user='.$user,
        '--default-character-set=utf8mb4','--single-transaction','--skip-lock-tables','--routines','--events','--triggers','--databases',$database],
        $target, $dumpEnv, $backup.'/database.sql', $backup.'/backup-errors.log');
    unset($dumpEnv, $password, $settings);
    if (! is_file($backup.'/database.sql') || filesize($backup.'/database.sql') < 100) {
        throw new RuntimeException('De database-back-up is niet compleet.');
    }
    foreach ($pending as $file) {
        if ($file['before'] !== null) {
            $savedFile = $backup.'/bestanden/'.$file['relative'];
            makeDirectory(dirname($savedFile));
            if (! copy($file['target'], $savedFile) || hash_file('sha256',$savedFile) !== $file['before']) {
                throw new RuntimeException('Een bronbestand kon niet veilig worden geback-upt.');
            }
        }
    }
    echo 'Back-up: '.$backup."\n";

    $changesStarted = true;
    foreach ($pending as $file) {
        // Hercontrole voorkomt overschrijven van bestanden die tussen controle en installatie zijn veranderd.
        $current = is_file($file['target']) ? hash_file('sha256',$file['target']) : null;
        if ($current !== $file['before']) {
            throw new RuntimeException('Bestand intussen gewijzigd: '.$file['relative']);
        }
        makeDirectory(dirname($file['target']));
        if (! copy($file['source'], $file['target']) || hash_file('sha256',$file['target']) !== hash_file('sha256',$file['source'])) {
            throw new RuntimeException('Kopiëren mislukt: '.$file['relative']);
        }
    }

    $artisan(['config:clear']);
    $artisan(['route:clear']);
    $artisan(['view:clear']);
    $artisan(['migrate','--path=database/migrations/2026_11_27_000001_expand_speedypackage_workflow.php','--force']);
    $artisan(['route:list','--path=pakketten']);
    $artisan(['up']);
    $maintenance = false;
    echo "\nSTAP 3 VOLTOOID. Open http://127.0.0.1:8000 en vernieuw de pagina.\n";
    echo 'Eerste beheerder maken: '.PHP_BINARY.' artisan speedy:maak-beheerder (in '.$target.").\n";
} catch (Throwable $error) {
    // Geef geen configuratie of credentials weer, ook niet bij een databaseverbindingsfout.
    $message = $error instanceof PDOException ? 'Kan de lokale database niet bereiken. Controleer of MySQL in XAMPP draait en de .env klopt.' : $error->getMessage();
    fwrite(STDERR, "\nInstallatie gestopt: ".$message."\n");
    if ($maintenance && ! $changesStarted && $artisan) {
        try { $artisan(['up']); } catch (Throwable) { fwrite(STDERR, "Onderhoudsmodus kon niet automatisch worden afgesloten.\n"); }
    } elseif ($maintenance) {
        fwrite(STDERR, "De website blijft in onderhoudsmodus. Verwijder geen tabellen; gebruik zo nodig de gemaakte back-up.\n");
    }
    if ($backup) {
        fwrite(STDERR, 'Back-upmap: '.$backup."\n");
    }
    exit(1);
}
