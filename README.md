# SpeedyPackage - NDW-update (stap 6)

Deze uitbreiding werkt uitsluitend met de openbare gegevens van het
Nationaal Dataportaal Wegverkeer (NDW). Er is geen GPS-route, RouteXL,
geolocatie van de telefoon of andere verkeersdienst toegevoegd.

## Installeren en testen

1. Pak de NDW-update uit in een aparte map. Start MySQL in XAMPP.
2. Dubbelklik op `Start_SpeedyPackage_NDW_Update.cmd`. Controleer het
   doel `C:\xampp\htdocs\pakketdienst` en typ **JA**.
3. Open de bestaande website, druk op Ctrl+F5 en log in als chauffeur.
4. Open **Mijn route**, kies Zuid-Holland en zet iedere weg op een eigen
   regel: IJsseldijk, Weegbree, Pluim-es en N219.
5. Gebruik **NDW-planning vernieuwen** zodra NDW weer beschikbaar is.
   Wacht tot de import klaar is; het bestand is groter dan de actuele feed.
6. Gebruik zo nodig ook **Actuele NDW vernieuwen**. Bekijk de
   gevonden meldingen en de laatste succesvolle import van beide bronnen.

De installer maakt een back-up van de bronbestanden en de lokale database
en voegt uitsluitend drie nullable velden toe aan wegafsluitingen:
`record_key`, `location_text`, `road_source`. Andere tabellen, accounts,
2FA, pakketten en statussen worden niet aangepast. De nieuwe velden zijn
nodig om locatieomschrijvingen te bewaren, de herkomst van de wegnaam te
tonen en dubbel weergegeven wegaanduidingen samen te voegen.

## Bronnen en zoekmethode

- Actueel: https://opendata.ndw.nu/tijdelijke_verkeersmaatregelen_afsluitingen.xml.gz
- Planning: https://opendata.ndw.nu/planningsfeed_wegwerkzaamheden_en_evenementen.xml.gz
- De planningsfeed bevat ook lokale, door wegbeheerders gemelde maatregelen.
  Alleen afsluitingsmaatregelen binnen de huidige en komende zeven dagen
  worden opgenomen; gewone werkzaamheden zonder afsluiting niet.
- De zoekfunctie gebruikt officiële wegnaamsvelden, roadNumber,
  locatieomschrijving en openbare toelichting. Een naam die alleen in een
  toelichting of bijbehorende werkzaamheden staat, is een **mogelijke
  overeenkomst**, geen vastgestelde afsluiting van die straat. Controleer
  de plaats, richting, periode en eventuele voorwaarden.
- Meldingen zonder leesbare wegnaam kunnen uitsluitend een locatiecode
  bevatten. Een lege lijst garandeert daarom niet dat een weg open is.
  Het rayon bepaalt welke pakketten de chauffeur mag zien; de
  NDW-straatnaamzoekopdracht zoekt landelijk.

## Als NDW tijdelijk niet bereikbaar is (429)

Klik niet herhaaldelijk op vernieuwen. De website bewaart de vorige
succesvolle import en respecteert Retry-After van NDW (of wacht minimaal
tien minuten wanneer NDW geen tijd aangeeft). De twee bronnen delen
dezelfde wachtperiode. Een foutieve of onvolledige import vervangt de
vorige snapshot niet.

Als het vernieuwen in de browser te lang duurt, open CMD:

```cmd
cd /d C:\xampp\htdocs\pakketdienst
.runtime\php-8.4.28\php.exe artisan speedy:wegplanning
```

Is het officiële NDW-planningsbestand eerder gedownload, dan kan het
zonder extra netwerkaanvraag worden ingelezen:

```cmd
.runtime\php-8.4.28\php.exe artisan speedy:wegplanning --bestand="C:\pad\naar\planningsfeed_wegwerkzaamheden_en_evenementen.xml.gz"
```

Optioneel voor Alert-C-locatiecodes: download de bijpassende officiële
VILD-tabel vanaf https://opendata.ndw.nu/ wanneer NDW weer bereikbaar is.
Maak zo nodig de map `storage\app\private\ndw` in het project. Plaats daar
het onuitgepakte bestand `VILD6.14.A.zip` (of de andere versie die in een
NDW-melding staat, bijvoorbeeld `VILD6.13.A.zip`). De volgende import leest
de tabel lokaal. Alleen een exact bijpassende versie wordt gebruikt;
VILD dekt niet iedere plaatselijke straat. Er wordt niet automatisch een
groot VILD-bestand gedownload.

De regressietests gebruiken duidelijk fictieve XML-records, waaronder
de vier gekozen straatnamen. Live beschikbaarheid van actuele meldingen
hangt af van NDW en kan niet door testgegevens worden gegarandeerd.

---

# SpeedyPackage - examenupdate (stap 5)

## Nieuwe functies volgens beoordelingsschema P09

Installeer deze update alleen nadat de zomerupdate (25 pakketstatussen) en
het statusmenu zijn geïnstalleerd. Pak het ZIP-bestand uit in een aparte
map, start MySQL in XAMPP en dubbelklik op
`Start_SpeedyPackage_Examenupdate.cmd`. Typ **JA**. De installer maakt
een bronbestanden- en databaseback-up buiten de webroot en voert één
gegevensbehoudende migratie uit. De bestaande accounts, 2FA en pakketten
blijven behouden.

- Brievenbuspakket en Handtekening nodig zijn nieuwe verplichte Ja/Nee-keuzes bij nieuwe pakketregistraties. Bij oude pakketten staat Niet opgegeven totdat een bevoegde medewerker de keuze heeft vastgelegd.
- Een chauffeur kan afleveren op het afleveradres, in de toegestane brievenbus, bij de buren of op een andere afgesproken locatie. Behoud de geldige scanvolgorde. Bij een andere locatie is de reden verplicht.
- Bij een verplichte handtekening moet de ontvanger tekenen met muis of touch voordat de scan wordt verwerkt. De handtekening wordt versleuteld opgeslagen en niet als afbeelding in openbare of JSON-uitvoer getoond.
- Mijn route heeft een rayonkeuze voor openbare verkeersinformatie en een filter op routewegen. Alleen de werkelijk toegewezen pakketten zijn zichtbaar. De officiële NDW-open-datafeed is beschikbaar via vernieuwen; een directe ANWB-koppeling en volledige GPS-routeanalyse zijn niet ingericht.
- Voer na installatie `Maak_Demodata.cmd` uit om na bevestiging acht fictieve pakketten en vijftien fictieve wegafsluitingen toe te voegen. Nieuwe demoaccounts krijgen eigen willekeurige wachtwoorden, bestaande worden niet overschreven. 2FA blijft verplicht. Deel de wachtwoorden niet. Demopakketten worden nooit naar echte facturatie of mail gestuurd.
- Voor periodiek ophalen van NDW-meldingen kun je als lokale beheerder `NDW_REFRESH_ENABLED=true` in de bestaande .env instellen en daarna de Laravel-scheduler starten (`artisan schedule:work` met de projectlokale PHP). Handmatig vernieuwen werkt zonder deze instelling.

Zie `docs/ontwerp/Uitleg_Beoordelingscriteria.md` voor de demonstratie en
de uitleg van MVC, CRUD, beveiliging, responsive ontwerp en designprincipes.

---

# SpeedyPackage - zomerupdate (stap 4)

## Statusworkflow, huisstijl en domeinmodel

Start de aparte zomerupdate met `Start_SpeedyPackage_Zomer.cmd` uit het
uitgepakte updatepakket, terwijl MySQL in XAMPP draait. Controleer het
doel `C:\xampp\htdocs\pakketdienst` en typ **JA**. De installer maakt
een database- en bronbestandenback-up buiten de webroot en voert alleen
de drie benodigde, gegevensbehoudende migraties uit. Gebruik niet
`migrate:fresh` op de bestaande database.

Open daarna http://127.0.0.1:8000 en vernieuw met Ctrl+F5. Alle 13
PvE-hoofdstappen en alle 25 enumwaarden van het ERD zijn zichtbaar in
de statuscatalogus, filters en Track & Trace. Facturatie wordt afgeleid
van de aflevering en de echte bevestiging; medewerkers kunnen deze
statussen niet zelf instellen. Zie `docs/ontwerp/Domeinmodel_en_statussen.md`
voor de koppeling tussen het aangeleverde klassendiagram en de bestaande
SQL-tabellen.

Het aangeleverde SP-logo is als schaalbare vectorweergave nagebouwd en
gecombineerd met een zomerse huisstijl. Het staat ook op de PDF-labels.

De bestaande gebruikers, inloggegevens, 2FA, pakketten, QR-sleutel,
statusgeschiedenis en facturatiegegevens blijven behouden.

De volgende secties beschrijven de eerdere installatiestappen; voer de
oude update-installers niet opnieuw uit nadat stap 4 is geïnstalleerd.

## Herstelupdate postcode en QR (stap 3.1)

Gebruik vanuit de Nakijkagent-projectmap **`Start_SpeedyPackage_PostcodeCamera.cmd`**, of vanuit een uitgepakte update `scripts/install-postcode-camera.cmd`. Typ `JA`. Alleen de bronbestanden voor deze correcties worden bijgewerkt. De installer maakt een back-up van de bestaande database en voert de nog ontbrekende stap 3-migratie en de kleine provincie-uitbreiding uit. Je inlogaccounts, 2FA-sleutels, zendingen en `.env` blijven behouden.

- **Postcode:** PDOK gebruikt gewone HTTPS-certificaatcontrole met de gecontroleerde publieke CA-bundel en, indien ondersteund, de Windows-vertrouwensketen. Bij een storing blijft de adresinvoer behouden. Je kunt dan bij de ontvanger de noodprocedure openen, zelf de juiste provincie kiezen en de keuze bevestigen. Een succesvolle PDOK-lookup blijft altijd leidend; een bereikbaar PDOK dat een adres niet herkent wordt niet genegeerd. Handmatige provincies worden zichtbaar gemarkeerd voor de sortering.
- **QR:** de updater haalt zo nodig de vastgezette `jsqr@1.4.0`-bibliotheek op via het officiële npm-register, controleert het pakket en test of een werkelijk gegenereerde QR-code wordt gelezen. Er worden geen npm-installatiescripts uitgevoerd. Na installatie draait de herkenning lokaal in de browser, zonder afbeeldingsupload of CDN.
- Open `http://127.0.0.1:8000` en vernieuw de pagina met Ctrl+F5. Gebruik bij **Pakket scannen** Live camera openen en geef zelf cameratoestemming in een geschikte browser. Als live cameratoegang ontbreekt, kies Maak een QR-foto of Kies QR-afbeelding. Op een telefoon over onbeveiligde HTTP is live camera niet toegestaan; de fotoknop gebruikt de gewone bestands-/camerakiezer. Schakel browserbeveiliging niet uit.
- Als het officiële npm-register niet bereikbaar is, kan de updater de database- en postcodecorrectie wel installeren. Herhaal de updater zodra de QR-bibliotheek bereikbaar is. De handmatige Track & Trace-noodprocedure blijft beschikbaar. Zie `docs/acceptatietest/Herstel_Postcode_QR.md` voor de controles.

Laravel 13-project voor de bestaande MariaDB-database `pakketdienst`. Het schema uit stap 1 is leidend (13 tabellen en 2 views).

## Installatie op Windows

Open PowerShell in deze map (`pakketdienst`). Laat MySQL in XAMPP draaien en voer uit:

```powershell
.\scripts\install-step2.ps1
```

Het script gebruikt een bestaande PHP-installatie met minimaal PHP 8.3 als die de benodigde extensies heeft. Zo nodig haalt het de officiële PHP 8.4.28 NTS-build projectlokaal op in `.runtime` en controleert het de gepubliceerde SHA-256-hash. Het wijzigt XAMPP of de Windows-installatie niet. Een expliciet PHP-pad kan worden opgegeven met `-PhpPath`.

De installatie heeft een internetverbinding, Composer en Node.js/npm nodig. Ze installeert Laravel 13, Fortify, Sanctum, Dompdf en BaconQrCode. Simple QrCode 4.2 vereist BaconQrCode 2, terwijl Fortify BaconQrCode 3 nodig heeft. Daarom gebruikt dit project rechtstreeks `bacon/bacon-qr-code:^3.0`.

Het script publiceert Fortify en Sanctum, behoudt de aangepaste configuratie en archiveert de standaardmigraties in `database/published-migrations`. Het voert geen migraties uit. `.env` wordt lokaal aangemaakt of bijgewerkt en bevat een eigen applicatiesleutel en QR-ondertekeningssleutel. XAMPP's MariaDB blijft op de bekende poort 3306.

Na installatie worden `npm run build`, `php artisan about`, `php artisan tinker --execute="echo \\App\\Models\\Region::count();"` en de leesbare modelcontrole uitgevoerd. Er moeten twaalf provincies worden gelezen. Start de ontwikkelserver met de PHP-opdracht die de installateur aan het einde toont. De webserver van XAMPP blijft zijn oorspronkelijke PHP gebruiken.

## Databasemodellen

| Model | Bestaande tabel |
| --- | --- |
| Region | regions |
| User | users |
| BillingClient | billing_clients |
| ShipmentStatus | shipment_statuses |
| Shipment | shipments |
| ShipmentScan | shipment_events |
| TrafficIncident | traffic_reports |
| BillingExport | billing_exports |
| BillingExportItem | billing_export_items |

De eigenschap `ShipmentScan::scanned_at` verwijst naar `occurred_at`. De verkeerskoppelingen gebruiken `traffic_report_regions`. De bezorgstatus volgt `shipment_progress` en de laatste scan. De facturatiestatus houdt rekening met de unieke exportregel.

De database en installatie uit stap 2 vormen de basis. Stap 3 voegt de startpagina, authenticatieschermen, verplichte 2FA, pakketregistratie, beperkte gebruikersrollen, Track & Trace, QR-scans, sortering, bezorgafwijkingen, PDF's en facturatiekoppeling toe. De al aanwezige demoaccounts uit stap 1 blijven uitgeschakeld.

## Stap 3 installeren op de bestaande XAMPP-versie

Gebruik de update uit deze projectkopie. Dubbelklik op `scripts/install-step3.cmd` of voer in PowerShell de PHP-installer uit met als argument de bestaande XAMPP-map. Laat MySQL in XAMPP draaien. Typ `JA` na de controle. De installer maakt een back-up buiten de webroot en voert uitsluitend de nieuwe migratie uit. Gebruik nooit `migrate:fresh` op de bestaande database.

De update behoudt de bestaande `.env`, applicatiesleutels, PHP 8.4-runtime, `vendor`, zendingen en statusgeschiedenis. Een bestaande PHP-server kan na de update worden vernieuwd. Start hem zo nodig vanuit `C:\xampp\htdocs\pakketdienst`:

```powershell
& .\.runtime\php-8.4.28\php.exe artisan serve
```

Open `http://127.0.0.1:8000`. Je ziet nu de SpeedyPackage-startpagina in plaats van de Laravel-welkomstpagina.

### Eerste accounts en demonstratie

Maak vanuit de XAMPP-projectmap je eigen beheerder aan:

```powershell
& .\.runtime\php-8.4.28\php.exe artisan speedy:maak-beheerder
```

Log in met je eigen wachtwoord en stel met je authenticator-app de verplichte 2FA in. Met de beheerdersrol kun je andere gebruikers aanmaken en chauffeurs aan een provincie koppelen. Klanten kunnen zichzelf registreren. De lokale mailer is standaard `log`; verificatie- en Track & Trace-mails worden dan in `storage/logs/laravel.log` geschreven, niet naar een externe mailbox verzonden. Voor echte bezorging moet een SMTP- of andere mailprovider worden ingesteld.

Voor een lokale demonstratie met fictieve testgebruikers kun je optioneel `artisan speedy:demo-accounts` uitvoeren met dezelfde PHP-opdracht. Dit maakt uitsluitend na bevestiging nieuwe demoaccounts met willekeurige wachtwoorden, en ook deze vereisen 2FA. Gebruik fictieve adres- en contactgegevens bij acceptatietests.

### Externe koppelingen

- De openbare PDOK Locatieserver bepaalt de provincie aan de hand van het ontvangstpostcodegebied en huisnummer. Bij een storing wordt geen verkeerde provincie opgeslagen.
- Scans werken met een QR-lezer, een ondersteunde browsercamera of de Track & Trace-code. Cameratoegang op een telefoon vereist een beveiligde HTTPS-verbinding en voldoende browserondersteuning. Schakel browserbeveiliging niet uit.
- Facturatie: `POST /api/facturatie/exports` gebruikt een tijdelijk, beperkt Sanctum-token en een unieke `request_key` (UUID). Gebruik `artisan speedy:facturatietoken <naam>` voor een nieuwe facturatieclient. Met de pull-API kan het externe systeem automatisch de afgeleverde pakketten ophalen. Met `BILLING_MODE=push` kunnen `BILLING_PUSH_URL` (HTTPS), `BILLING_PUSH_TOKEN` en `BILLING_PUSH_CLIENT_ID` worden ingesteld voor een ontvanger die de sleutel in de bevestiging terugstuurt (`accepted: true`, `request_key`). Zet geen tokens in broncode.
- Voer `artisan schedule:work` met de projectlokale PHP uit in een aparte terminal voor automatische herhaalpogingen van e-mail en geconfigureerde push-facturatie. In productie hoort dit in een beheerde scheduler.
- Het chauffeursdashboard toont ingelezen verkeersmeldingen uit de aanwezige tabellen. Voor de live ANWB-koppeling zijn het overeengekomen endpoint, de gegevensstructuur en eventuele toegangsgegevens nog nodig. Er worden geen live meldingen verzonnen.
- Voor productie: HTTPS, een echte maildienst, back-ups, beperkte databasegebruikersrechten, bewaartermijnen en de AVG-afspraken met de opdrachtgever afstemmen. De lokale ontwikkelinstallatie is geen productiecertificering.

## Verificatie

`scripts/verify-models.php` voert alleen leesquery's uit en controleert in het geheugen de normalisatie van invoer, wachtwoordhashing en veilige mass assignment. De database is al door het SQL-bestand ingericht.
