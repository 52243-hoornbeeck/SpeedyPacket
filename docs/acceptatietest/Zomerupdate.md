# Technische testnotitie – zomerupdate SpeedyPackage

Datum: 1 december 2026  
Omgeving: afzonderlijke testinstallatie, met fictieve accounts en pakketten.

## Uitgevoerde controles

| Onderdeel | Resultaat |
| --- | --- |
| Geautomatiseerde PHPUnit-suite | Geslaagd: 16 tests, 230 assertions |
| De 13 hoofdstappen, zes afwijkingen en zes aanvullende ERD-statussen | Gecontroleerd in de workflow en statuscatalogus |
| Ongeldige en dubbele scans, rollen en statusvolgorde | Gecontroleerd in de tests |
| Facturatie na afleverregistratie en werkelijke bevestiging | Gecontroleerd met testintegratie |
| Migratie van een bestaande MariaDB-database | Geslaagd: vijf oorspronkelijke statussen uitgebreid naar 25; fictieve bestaande zending behouden |
| Installer, bronbestanden- en databaseback-up, migraties en Blade-cache | Geslaagd in een afzonderlijke XAMPP-testinstallatie |
| QR-herkenning met lokaal geïnstalleerde jsQR-bibliotheek | Gegenereerde testcode succesvol gedecodeerd |
| Startpagina, pakketdetails en scanformulier | Visueel gecontroleerd op desktop en in mobiele browserweergave |
| Aanmelding inclusief Fortify-2FA | Gecontroleerd met een tijdelijk testaccount en herstelcode |
| Verzendlabel | PDF succesvol gegenereerd en visueel gecontroleerd |

## Nog te controleren op de eigen installatie

- Controleer de installatie-uitvoer, de bestaande gebruikers en de bestaande pakketten.
- Test de live camera met toestemming op een geschikte telefoon en browser.
- Doorloop één compleet testpakket met QR en één met Track & Trace; test ook alle uitzonderingen.
- Controleer de daadwerkelijke externe e-mail-, verkeers- en facturatie-integraties. De tests gebruiken fictieve gegevens; een werkende externe dienst wordt hiermee niet bewezen.
- Laat de opdrachtgever en een collega de definitieve acceptatietest uitvoeren.

Dit is een technische testnotitie, geen door de opdrachtgever goedgekeurd acceptatierapport. Gebruik voor alle vervolgtests uitsluitend fictieve persoonsgegevens.
