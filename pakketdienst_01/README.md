# SpeedyPackage — deeloplevering 2/5

Afgebakende deelversie op basis van de huidige SpeedyPackage-code. Dit is een selectie voor een inhoudelijke oplevering, geen teruggedateerde versie of reconstructie van de commitgeschiedenis.

## Functionaliteit in deze deelversie

| PVE | Onderdeel |
| --- | --- |
| FE01, FE02 | Digitaal pakket aanmelden met adres-, postcode- en pakketgegevens |
| FE03 | Verzendlabel als PDF |
| FE04 | Unieke Track & Trace-code en QR-code genereren |
| FE06 | Provincie en rayon bepalen; bevestigde noodprocedure bij een PDOK-storing |
| FE14 | Geauthenticeerde ontvanger ziet uitsluitend eigen zendingen |
| FE17 | Inloggen met verplichte 2FA en herstelcodes |
| FE20 | Track & Trace-mail voorbereiden en verzenden via Laravel; lokaal gelogd |

Daarnaast: een responsive dashboard, pakketoverzicht, handmatig opzoeken met een Track & Trace-code en opslag van de eerste status aangemeld.

## Volgende deelopleveringen

- QR-code scannen of de handmatige Track & Trace-invoer als scanalternatief (FE05).
- Distributie en sorteerproces, automatische statusovergangen, dubbele scans, chauffeurs, afleverregistratie en uitzonderingen.
- Retourbonnen, gebruikersbeheer en facturatie.
- ANWB-integratie, echte SMTP-configuratie en volledige acceptatietest.

De gekozen scope komt overeen met acht van de twintig functionele PVE-onderdelen. Dit is geen claim dat veertig procent van de ontwikkeltijd of alle deelcriteria is voltooid.

## Lokaal starten

Pak het project uit in een **nieuwe, afzonderlijke map**. Overschrijf de volledige website niet. Vereist: PHP 8.4 met de extensies voor Laravel, GD en PDO SQLite; Composer. Gebruik dezelfde PHP-installatie voor Composer en Artisan.

Voer vanuit de uitgepakte projectmap uit:

```powershell
composer install
php scripts/setup-deel2.php
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8015
```

Open http://127.0.0.1:8015. De CSS en JavaScript staan al in public; een frontend-build is niet nodig.

Voor een lokale demonstratie zonder echte e-mailadressen:

```powershell
php artisan speedy:demo-klanten
```

Bevestig het aanmaken van twee fictieve testaccounts. Dit commando genereert lokaal testwachtwoorden; stel daarna voor beide accounts 2FA in met een authenticator-app. Je kunt ook zelf registreren. Lokale verificatie- en Track & Trace-mails worden opgeslagen in `storage/logs/laravel.log`. Gebruik alleen fictieve gegevens voor een demonstratie.

## Testen

```powershell
php artisan test
```

De geautomatiseerde tests gebruiken een tijdelijke SQLite-database in het geheugen. De app gebruikt alleen `database/deel2.sqlite`, niet de bestaande XAMPP/MySQL-database. De ZIP bevat geen .env, wachtwoorden, pakketgegevens, databasebestand, Composer vendor-map, node_modules of logbestanden. De lokale instellingen en database worden gegenereerd bij installatie en zijn uitgesloten van versiebeheer.

## Git

Commit de bronbestanden van deze deeloplevering. Houd de gegenereerde lokale bestanden buiten Git. Voorbeeld van een beschrijvend commitbericht: `Deeloplevering 2: klantportaal en pakketregistratie`. Gebruik de echte commitdatum en laat deze commit aansluiten op je bestaande projectgeschiedenis.
