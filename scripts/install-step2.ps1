[CmdletBinding()]
param(
    [string]$PhpPath,
    [string]$ComposerPhar
)

$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$runtimeDir = Join-Path $projectRoot '.runtime'
$requiredExtensions = @(
    'ctype', 'curl', 'dom', 'fileinfo', 'hash', 'intl', 'mbstring',
    'openssl', 'pdo', 'pdo_mysql', 'pdo_sqlite', 'session',
    'simplexml', 'tokenizer', 'xml', 'xmlwriter', 'zip'
)

function Invoke-Checked {
    param([string]$Program, [string[]]$Arguments)

    & $Program @Arguments
    if ($LASTEXITCODE -ne 0) {
        throw "Opdracht mislukt: $Program (exitcode $LASTEXITCODE)."
    }
}

function Test-PhpRuntime {
    param([string]$Executable)

    if (-not $Executable -or -not (Test-Path -LiteralPath $Executable -PathType Leaf)) {
        return $false
    }

    $modules = @(& $Executable -m 2>$null)
    if ($LASTEXITCODE -ne 0) { return $false }

    $result = @(& $Executable -r 'echo PHP_VERSION_ID;' 2>$null)
    if ($LASTEXITCODE -ne 0 -or $result.Count -ne 1 -or [int]$result[0] -lt 80300) {
        return $false
    }

    return @($requiredExtensions | Where-Object { $_ -notin $modules }).Count -eq 0
}

Push-Location -LiteralPath $projectRoot
$originalPath = $env:Path
try {
    [void][IO.Directory]::CreateDirectory($runtimeDir)
    $phpDirectory = Join-Path $runtimeDir 'php-8.4.28'
    $portablePhp = Join-Path $phpDirectory 'php.exe'

    if ($PhpPath) {
        $PhpPath = (Resolve-Path -LiteralPath $PhpPath).Path
        if (-not (Test-PhpRuntime $PhpPath)) {
            throw 'De opgegeven PHP-installatie is ouder dan 8.3 of mist benodigde extensies.'
        }
    } else {
        $pathPhp = Get-Command php.exe -ErrorAction SilentlyContinue
        if ($pathPhp -and (Test-PhpRuntime $pathPhp.Source)) {
            $PhpPath = $pathPhp.Source
        } else {
            # Installeer PHP projectlokaal, zodat XAMPP zijn eigen PHP behoudt.
            if (-not (Test-Path -LiteralPath $portablePhp -PathType Leaf)) {
                $phpZip = Join-Path $runtimeDir 'php-8.4.28-nts-Win32-vs17-x64.zip'
                $downloadUrl = 'https://downloads.php.net/~windows/releases/archives/php-8.4.28-nts-Win32-vs17-x64.zip'
                $expectedHash = 'c1f9280588b7b6ad7b518969022f0b0175f106fab9d0639ad0e4ce7cd47ac1ed'

                if (-not (Test-Path -LiteralPath $phpZip -PathType Leaf)) {
                    Write-Host 'PHP 8.4.28 ophalen van php.net...'
                    $partialArchive = $phpZip + '.partial'
                    Invoke-WebRequest -Uri $downloadUrl -OutFile $partialArchive -UseBasicParsing
                    if ((Get-FileHash -LiteralPath $partialArchive -Algorithm SHA256).Hash -ne $expectedHash) {
                        throw 'De SHA256-controle van het PHP-archief is mislukt.'
                    }
                    Move-Item -LiteralPath $partialArchive -Destination $phpZip -Force
                }

                if ((Get-FileHash -LiteralPath $phpZip -Algorithm SHA256).Hash -ne $expectedHash) {
                    throw 'De SHA256-controle van het PHP-archief is mislukt.'
                }

                Expand-Archive -LiteralPath $phpZip -DestinationPath $phpDirectory -Force
            }

            $ini = Join-Path $phpDirectory 'php.ini'
            if (-not (Test-Path -LiteralPath $ini -PathType Leaf)) {
                $iniText = [IO.File]::ReadAllText((Join-Path $phpDirectory 'php.ini-production'))
                $extDir = (Join-Path $phpDirectory 'ext').Replace('\', '/')
                $iniText += [Environment]::NewLine + '[PHP]' + [Environment]::NewLine + ('extension_dir = "{0}"' -f $extDir) + [Environment]::NewLine
                foreach ($extension in @('curl','fileinfo','gd','intl','mbstring','openssl','pdo_mysql','pdo_sqlite','sodium','zip')) {
                    if (Test-Path -LiteralPath (Join-Path $phpDirectory "ext\php_$extension.dll") -PathType Leaf) {
                        $iniText += ('extension=' + $extension + [Environment]::NewLine)
                    }
                }
                $iniText += ('date.timezone=UTC' + [Environment]::NewLine)
                [IO.File]::WriteAllText($ini, $iniText, [Text.UTF8Encoding]::new($false))
            }

            $PhpPath = $portablePhp
            if (-not (Test-PhpRuntime $PhpPath)) {
                throw 'De projectlokale PHP-installatie kon niet starten of mist extensies. Controleer de Visual C++ Redistributable.'
            }
        }
    }

    # Composer en Vite zien dezelfde PHP-installatie in dit proces.
    $env:Path = (Split-Path -Parent $PhpPath) + ';' + $originalPath

    if (-not $ComposerPhar) {
        $composerCommand = Get-Command composer.bat -ErrorAction SilentlyContinue
        if ($composerCommand) {
            $ComposerPhar = Join-Path (Split-Path -Parent $composerCommand.Source) 'composer.phar'
        }
    }
    if (-not $ComposerPhar -or -not (Test-Path -LiteralPath $ComposerPhar -PathType Leaf)) {
        throw 'Composer is nog niet beschikbaar. Gebruik -ComposerPhar met het pad naar composer.phar.'
    }
    if (-not (Get-Command npm.cmd -ErrorAction SilentlyContinue)) {
        throw 'Node.js en npm zijn nodig voor de frontend.'
    }

    Invoke-Checked $PhpPath @('-v')
    Invoke-Checked $PhpPath @('scripts/configure-env.php')

    # Installeer de vereiste versies uit composer.json; alle automatische scripts staan uit.
    $validLock = $false
    if (Test-Path -LiteralPath (Join-Path $projectRoot 'composer.lock') -PathType Leaf) {
        & $PhpPath $ComposerPhar validate --check-lock --no-check-publish --no-interaction
        $validLock = $LASTEXITCODE -eq 0
    }
    if ($validLock) {
        Invoke-Checked $PhpPath @($ComposerPhar, 'install', '--prefer-dist', '--no-interaction', '--no-scripts')
    } else {
        Invoke-Checked $PhpPath @($ComposerPhar, 'update', '--prefer-dist', '--no-interaction', '--no-scripts')
    }

    Invoke-Checked $PhpPath @('artisan', 'package:discover', '--ansi')

    # De publicatie mag bestaande aangepaste Fortify-bestanden niet vervangen.
    $customPaths = @('config\fortify.php', 'config\sanctum.php', 'bootstrap\providers.php', 'app\Providers\FortifyServiceProvider.php')
    $customPaths += @(Get-ChildItem -LiteralPath (Join-Path $projectRoot 'app\Actions\Fortify') -Filter '*.php' -File |
        ForEach-Object { 'app\Actions\Fortify\' + $_.Name })
    $customContents = @{}
    foreach ($relative in $customPaths) {
        $full = Join-Path $projectRoot $relative
        if (Test-Path -LiteralPath $full -PathType Leaf) {
            $customContents[$full] = [IO.File]::ReadAllBytes($full)
        }
    }

    $migrationDirectory = Join-Path $projectRoot 'database\migrations'
    [void][IO.Directory]::CreateDirectory($migrationDirectory)
    $existingMigrations = @(Get-ChildItem -LiteralPath $migrationDirectory -File -Filter '*.php' | Select-Object -ExpandProperty Name)

    try {
        Invoke-Checked $PhpPath @('artisan', 'fortify:install', '--no-interaction')
        Invoke-Checked $PhpPath @('artisan', 'vendor:publish', '--provider=Laravel\Sanctum\SanctumServiceProvider', '--no-interaction')
    } finally {
        foreach ($path in $customContents.Keys) {
            [IO.File]::WriteAllBytes($path, $customContents[$path])
        }

        # Archiveer alleen door het framework of de packages meegeleverde migraties.
        $archiveDirectory = Join-Path $projectRoot 'database\published-migrations'
        $published = @(Get-ChildItem -LiteralPath $migrationDirectory -File -Filter '*.php' |
            Where-Object {
                $_.Name -notin $existingMigrations -or
                $_.Name -match '^\d{4}_\d{2}_\d{2}_\d{6}_(create_users_table|create_cache_table|create_jobs_table|add_two_factor_columns_to_users_table|create_personal_access_tokens_table|create_passkeys_table)\.php$'
            })

        if ($published.Count -gt 0) {
            [void][IO.Directory]::CreateDirectory($archiveDirectory)
            foreach ($migration in $published) {
                $target = Join-Path $archiveDirectory $migration.Name
                if (Test-Path -LiteralPath $target) {
                    $target = Join-Path $archiveDirectory (([IO.Path]::GetFileNameWithoutExtension($migration.Name)) + '-' + [guid]::NewGuid().ToString('N') + '.php')
                }
                Move-Item -LiteralPath $migration.FullName -Destination $target
            }
        }
    }

    Invoke-Checked $PhpPath @('artisan', 'config:clear')
    Invoke-Checked (Get-Command npm.cmd).Source @('install', '--no-fund')
    Invoke-Checked (Get-Command npm.cmd).Source @('run', 'build')

    # Lees de bestaande database uit; er worden geen migraties uitgevoerd.
    Invoke-Checked $PhpPath @('artisan', 'about')
    Invoke-Checked $PhpPath @('artisan', 'tinker', '--execute=echo \App\Models\Region::count();')
    Invoke-Checked $PhpPath @('scripts/verify-models.php')

    Write-Host 'Stap 2 voltooid. De bestaande SQL-database is gebruikt.'
    Write-Host "Start de ontwikkelserver met: & '$PhpPath' artisan serve"
} finally {
    $env:Path = $originalPath
    Pop-Location
}
