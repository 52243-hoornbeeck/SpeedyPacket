@echo off
setlocal
set "SPEEDY_TARGET=C:\xampp\htdocs\pakketdienst"
if not exist "%SPEEDY_TARGET%\.runtime\php-8.4.28\php.exe" (
    echo PHP 8.4 uit stap 2 is niet gevonden. Controleer de XAMPP-map.
    pause
    exit /b 1
)
"%SPEEDY_TARGET%\.runtime\php-8.4.28\php.exe" "%~dp0install-step3.php" "%SPEEDY_TARGET%"
if errorlevel 1 (
    echo.
    echo De installatie is gestopt. Lees de foutmelding hierboven.
) else (
    echo.
    echo Volg de getoonde startinstructie.
)
pause
