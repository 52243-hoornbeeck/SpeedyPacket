@echo off
setlocal
set "SPEEDY_TARGET=C:\xampp\htdocs\pakketdienst"
if not exist "%SPEEDY_TARGET%\.runtime\php-8.4.28\php.exe" (
    echo PHP 8.4 uit stap 2 is niet gevonden.
    pause
    exit /b 1
)
"%SPEEDY_TARGET%\.runtime\php-8.4.28\php.exe" "%~dp0install-postcode-camera.php" "%SPEEDY_TARGET%"
if errorlevel 1 echo De herstelupdate is gestopt. Lees de foutmelding hierboven.
pause
