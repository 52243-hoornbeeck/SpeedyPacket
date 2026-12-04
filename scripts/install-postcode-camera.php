<?php

declare(strict_types=1);

// Herstelupdate 3.1: postcodecontrole, QR-decoder en ontbrekende databasemigraties.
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
    if (! preg_match('~^(?:app/|bootstrap/|config/|database/migrations/|docs/|lang/|public/css/|public/js/|resources/(?:views|certs)/|routes/|scripts/|tests/).+\z|^(?:README\.md|\.env\.example)$~D', $relative)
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
        throw new RuntimeException($outputFile === null ? 'Een installatieopdracht is mislukt.' : 'De database-back-up is mislukt. Er wordt niets overschreven.');
    }
}


function addPreparedAsset(array &$pending, string $target, string $relative, string $prepared): void
{
    if (!is_file($prepared)) {
        throw new RuntimeException('Een voorbereid hulpbestand ontbreekt.');
    }
    $destination = filePath($target, $relative);
    $before = is_file($destination) ? hash_file('sha256', $destination) : null;
    if (file_exists($destination) && !is_file($destination)) {
        throw new RuntimeException('Onverwachte map voor '.$relative);
    }
    if ($before !== hash_file('sha256', $prepared)) {
        $pending[] = ['relative'=>$relative, 'source'=>$prepared, 'target'=>$destination, 'before'=>$before];
    }
}

function prepareTrustedAssets(string $source, string $target, array &$pending, bool $download): bool
{
    $stage = rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'speedypackage-assets-'.bin2hex(random_bytes(6));
    makeDirectory($stage);

    // De openbare CA-bundel is gepind; gebruik niet zomaar een bestand uit een willekeurige bron.
    $caHash = 'f1407d974c5ed87d544bd931a278232e13925177e239fca370619aba63c757b4';
    $caSource = $source.'/resources/certs/cacert.pem';
    if (!is_file($caSource) || hash_file('sha256',$caSource) !== $caHash) {
        $caSource = 'phar://C:/ProgramData/ComposerSetup/bin/composer.phar/vendor/composer/ca-bundle/res/cacert.pem';
    }
    $existingCa = filePath($target,'resources/certs/cacert.pem');
    if (is_file($existingCa) && hash_file('sha256',$existingCa) === $caHash) {
        echo "Publieke CA-bundel is al aanwezig en gecontroleerd.\n";
    } elseif (is_file($caSource) && hash_file('sha256',$caSource) === $caHash
        && copy($caSource,$stage.'/cacert.pem') && hash_file('sha256',$stage.'/cacert.pem') === $caHash) {
        addPreparedAsset($pending,$target,'resources/certs/cacert.pem',$stage.'/cacert.pem');
        echo "Publieke CA-bundel gecontroleerd. HTTPS-verificatie blijft actief.\n";
    } else {
        echo "De specifieke CA-bundel is niet gevonden; PHP gebruikt de gewone vertrouwde certificaten en Windows-vertrouwensketen.\n";
    }

    // Gebruik uitsluitend de vastgezette npm-distributie. Geen scripts uit packages uitvoeren.
    $archiveHash = 'dxLob7q65Xg2DvstYkRpkYtmKm2sPJ9oFhrhmudT1dZvNFFTlroai3AWSpLey/w5vMcLBXRgOJsbXpdN9HzU/A==';
    $node = 'C:/Program Files/nodejs/node.exe';
    $npm = 'C:/Program Files/nodejs/node_modules/npm/bin/npm-cli.js';
    $libraryRel = 'public/js/vendor/jsQR-1.4.0.js';
    $markerRel = 'public/js/vendor/jsQR-1.4.0.verified.json';
    $licenseRel = 'public/js/vendor/jsQR-LICENSE.txt';
    $existingLibrary = filePath($target,$libraryRel);
    $existingMarker = filePath($target,$markerRel);
    $existingLicense = filePath($target,$licenseRel);
    $npmEnv = getenv();
    foreach (['APP_KEY','DB_PASSWORD','QR_SIGNING_SECRET','BILLING_PUSH_TOKEN','MAIL_PASSWORD','MYSQL_PWD'] as $secretName) {
        unset($npmEnv[$secretName]);
    }

    try {
        if (!is_file($node) || !is_file($npm)) {
            throw new RuntimeException('Node.js/npm kon niet worden gevonden.');
        }
        $marker = is_file($existingMarker) ? json_decode(file_get_contents($existingMarker),true) : null;
        if (is_file($existingLibrary) && is_file($existingLicense) && is_array($marker)
            && ($marker['archive_sha512'] ?? null) === $archiveHash && ($marker['asset_sha256'] ?? null) === hash_file('sha256',$existingLibrary)) {
            // Bevestig op een synthetische QR-code dat de eerder geïnstalleerde bibliotheek nog werkt.
            runProcess([$node,$source.'/tests/Js/qr-scanner.test.cjs','--library',$existingLibrary],$source,$npmEnv);
            echo "De lokale QR-bibliotheek is al geïnstalleerd en getest.\n";
            return true;
        }

        $archive = $stage.'/jsqr-1.4.0.tgz';
        $provided = $source.'/scripts/jsqr-1.4.0.tgz';
        if (is_file($provided) && base64_encode(hash_file('sha512',$provided,true)) === $archiveHash) {
            if (!copy($provided,$archive)) throw new RuntimeException('Het lokale npm-archief kon niet worden gekopieerd.');
        } else {
            if (!$download) {
                echo "Offline installatiemodus: de lokale QR-bibliotheek wordt nu niet opgehaald.\n";
                return false;
            }
            echo "QR-bibliotheek jsqr 1.4.0 ophalen van het officiële npm-register...\n";
            runProcess([$node,$npm,'pack','jsqr@1.4.0','--ignore-scripts','--registry=https://registry.npmjs.org',
                '--cache',$stage.'/npm-cache','--pack-destination',$stage,'--fetch-retries=0','--fetch-timeout=25000','--loglevel=error'],
                $stage,$npmEnv);
        }
        if (!is_file($archive) || base64_encode(hash_file('sha512',$archive,true)) !== $archiveHash) {
            throw new RuntimeException('De SHA-512-controle van het QR-pakket is mislukt.');
        }

        // Lees uitsluitend de verwachte bestanden uit het geverifieerde archief.
        $package = new PharData($archive);
        if (!isset($package['package/package.json']) || !isset($package['package/dist/jsQR.js'])) {
            throw new RuntimeException('Het geverifieerde npm-pakket heeft een onverwachte inhoud.');
        }
        $metadata = json_decode($package['package/package.json']->getContent(),true,512,JSON_THROW_ON_ERROR);
        if (($metadata['name'] ?? '') !== 'jsqr' || ($metadata['version'] ?? '') !== '1.4.0') {
            throw new RuntimeException('Onverwachte npm-packageversie.');
        }
        $license = null;
        foreach (['LICENSE','LICENSE.md','LICENSE.txt','license'] as $candidate) {
            if (isset($package['package/'.$candidate])) {
                $license = $package['package/'.$candidate]->getContent();
                break;
            }
        }
        if (!is_string($license) || strlen($license)<100) {
            throw new RuntimeException('De open-sourcelicentie ontbreekt.');
        }
        $javascript = $package['package/dist/jsQR.js']->getContent();
        $preparedLib = $stage.'/jsQR-1.4.0.js';
        $preparedLicense = $stage.'/jsQR-LICENSE.txt';
        $preparedMarker = $stage.'/jsQR-1.4.0.verified.json';
        if (strlen($javascript)<10000 || file_put_contents($preparedLib,$javascript,LOCK_EX)!==strlen($javascript)
            || file_put_contents($preparedLicense,$license,LOCK_EX)!==strlen($license)) {
            throw new RuntimeException('De decoderbestanden konden niet worden voorbereid.');
        }
        runProcess([$node,$source.'/tests/Js/qr-scanner.test.cjs','--library',$preparedLib],$source,$npmEnv);
        $markerData = json_encode(['package'=>'jsqr@1.4.0','archive_sha512'=>$archiveHash,'asset_sha256'=>hash_file('sha256',$preparedLib)],JSON_THROW_ON_ERROR);
        if (file_put_contents($preparedMarker,$markerData."\n",LOCK_EX)===false) {
            throw new RuntimeException('De verificatiegegevens konden niet worden opgeslagen.');
        }
        addPreparedAsset($pending,$target,$libraryRel,$preparedLib);
        addPreparedAsset($pending,$target,$licenseRel,$preparedLicense);
        addPreparedAsset($pending,$target,$markerRel,$preparedMarker);
        echo "QR-decoder gecontroleerd en getest; geen npm-bouw of CDN nodig.\n";
        return true;
    } catch (Throwable $error) {
        // De postcode- en databasecorrectie mag desondanks veilig worden uitgevoerd.
        echo "WAARSCHUWING: de lokale QR-bibliotheek kon niet worden voorbereid. De postcodecorrectie wordt wel uitgevoerd.\n";
        echo "Reden: ".$error->getMessage()."\n";
        echo "Herhaal deze updater zodra npm bereikbaar is. Alleen native QR-herkenning of Track & Trace is voorlopig beschikbaar.\n";
        return false;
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

    $manifest = json_decode(file_get_contents(__DIR__.'/postcode-camera-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    if (($manifest['version'] ?? null) !== 31 || empty($manifest['files'])) {
        throw new RuntimeException('Het herstelmanifest ontbreekt of is ongeldig.');
    }
    if (!is_file($target.'/app/Services/Shipments/ShipmentWorkflow.php') || !is_file($target.'/routes/api.php')) {
        throw new RuntimeException('De stap 3-bronbestanden zijn nog niet aanwezig. Installeer eerst stap 3.');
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
    if (! in_array($statusCount, [5,18], true)) {
        throw new RuntimeException('De pakketstatussen passen niet bij stap 2 of stap 3.');
    }

    $xamppRoot = dirname($target, 2);
    $dumpExecutable = $xamppRoot.'/mysql/bin/mysqldump.exe';
    if (! is_file($dumpExecutable)) {
        throw new RuntimeException('XAMPP mysqldump ontbreekt. Maak geen update zonder database-back-up.');
    }
    printf("Controle geslaagd: %d bestanden te installeren, %d bestaande pakketten, %d statussen.\n", count($pending), $shipmentCount, $statusCount);
    if ($statusCount === 5) {
        echo "De oorspronkelijke database heeft stap 3 nog niet gekregen; de ontbrekende migratie wordt meegenomen.\n";
    }
    if ($checkOnly) {
        echo "Bij een echte installatie worden de QR-afhankelijkheid en publieke CA-bundel gecontroleerd.\n";
        exit(0);
    }

    echo "De website gaat tijdelijk in onderhoud. Er wordt een back-up gemaakt van bronbestanden en database.\n";
    echo "De .env, PHP-installatie, Composer-pakketten en bestaande pakketgegevens blijven behouden.\n";
    echo 'Typ JA om de update uit te voeren: ';
    if (strtoupper(trim((string) fgets(STDIN))) !== 'JA') {
        echo "Installatie geannuleerd. Er is niets gewijzigd.\n";
        exit(0);
    }

    $qrReady = prepareTrustedAssets($source,$target,$pending,!in_array('--offline',$argv,true));
    $backup = $xamppRoot.'/speedypackage-backups/herstel-3.1-'.date('Ymd-His').'-'.bin2hex(random_bytes(3));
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
    // Begin met de bestaande stap 3-migratie: in de actieve installatie waren deze kolommen nog niet aangemaakt.
    $artisan(['migrate','--path=database/migrations/2026_11_27_000001_expand_speedypackage_workflow.php','--force']);
    $artisan(['migrate','--path=database/migrations/2026_11_27_000002_add_region_resolution_to_shipments.php','--force']);
    $pdo->beginTransaction();
    $newStatuses = (int) $pdo->query('SELECT COUNT(*) FROM shipment_statuses')->fetchColumn();
    $newShipments = (int) $pdo->query('SELECT COUNT(*) FROM shipments')->fetchColumn();
    $columns = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='shipments' AND COLUMN_NAME IN ('weight_grams','length_cm','width_cm','height_cm','package_type','tracking_mail_sent_at','region_resolution')")->fetchColumn();
    $eventDetails = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='shipment_events' AND COLUMN_NAME='details'")->fetchColumn();
    $pdo->rollBack();
    if ($newStatuses !== 18 || $columns !== 7 || $eventDetails !== 1 || $newShipments < $shipmentCount) {
        throw new RuntimeException('De databasecontrole na de migratie is niet geslaagd; de gemaakte back-up is beschikbaar.');
    }
    printf("Database gecontroleerd: %d statussen en %d behouden pakketten.\n", $newStatuses,$newShipments);
    $artisan(['route:list','--path=pakketten']);
    $artisan(['up']);
    $maintenance = false;
    if ($qrReady) {
        echo "\nHERSTELUPDATE VOLTOOID. Postcode, database en QR-scanner zijn geïnstalleerd.\n";
    } else {
        echo "\nDATABASE EN POSTCODEUPDATE VOLTOOID. De lokale QR-decoder moet nog via npm worden opgehaald.\n";
    }
    echo "Open http://127.0.0.1:8000 en druk op Ctrl+F5. Je bestaande accounts blijven werken.\n";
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
