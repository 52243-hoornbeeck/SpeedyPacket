# Uitleg bij de beoordeling P09

## Demonstratie

1. Installeer de examenupdate op de bestaande lokale XAMPP-website.
2. Voer `Maak_Demodata.cmd` uit om na toestemming fictieve gegevens toe te voegen. Bestaande accounts en wachtwoorden worden niet vervangen.
3. Log in als demo-verzender, demo-distributiemedewerker en demo-chauffeur met de eigen testaccounts. Stel voor ieder nieuw account 2FA in.
4. Open een pakket, laat het Track & Trace-overzicht en de sorteerlaan zien. Laat het PDF-label en de QR-code zien.
5. Als chauffeur: kies bij aflevering het afleveradres, de brievenbus (alleen als toegestaan) of een andere afgesproken locatie. Een verplichte handtekening moet vóór aflevering op het scherm zijn gezet. Een aflevering bij buren loopt via Ontvanger niet thuis.
6. Open Mijn route. Kies rayon Utrecht, weg A12 en zet DEMO aan. Er verschijnen twaalf fictieve afsluitingen op deze weg. Gebruik zonder DEMO de NDW-knop om openbare meldingen te vernieuwen en kies de wegen van je werkelijke traject.
7. Toon bij het demopakket met retourstatus de retourbon. De echte e-mail en facturatie ontvangen geen demopakketten.

## MVC uitleggen met mijn code

Laravel verdeelt de website in drie delen.

- Model: `app/Models/Pakket.php` leest en bewaart de pakketgegevens. Het model heeft relaties met de scans, het rayon en de gebruikers.
- View: `resources/views/shipments/form.blade.php` toont het formulier. `show.blade.php` toont de pakketdetails. De scanview bevat het bezorgbewijs.
- Controller: `app/Http/Controllers/ShipmentController.php` ontvangt de formulierinvoer, controleert deze en geeft de uitkomst door aan een service en de view.

Voorbeeld: een verzender klikt op Pakket aanmelden. De route POST /pakketten gaat naar ShipmentController::store(). Die valideert de invoer. ShipmentRegistration slaat het pakket en de eerste status op. Daarna opent de detailview.

## CRUD uitleggen

| Letter | Betekenis | Voorbeeld in de website |
| --- | --- | --- |
| C | Create, maken | ShipmentRegistration::create() maakt een pakket aan. |
| R | Read, lezen | ShipmentController::index() en show() tonen de toegestane pakketten. |
| U | Update, wijzigen | ShipmentController::update() en ShipmentRegistration::update() wijzigen pakketgegevens na controle van rechten. |
| D | Delete, verwijderen | Delete betekent een record verwijderen. SpeedyPackage verwijdert pakketten niet zomaar: de scan- en aflevergeschiedenis moet bewaard blijven. De beheerder kan een account uitschakelen via UserController::update(). Dit is deactiveren, geen fysieke DELETE. Laravel-modelcode ondersteunt delete() waar verwijderen wel passend is. |

## SQL-injection uitleggen

De website gebruikt Laravel Eloquent en de Query Builder. Bij bijvoorbeeld `Shipment::where('tracking_code', $code)->first()` houdt Laravel de zoekwaarde los van de SQL-opdracht via gebonden parameters. Ook valideert de controller de invoer op lengte, type en toegestane waarden.

Vul gebruikersinvoer nooit in een zelf samengestelde SQL-string in. De drie raw-queryfragmenten in de applicatie zijn vaste constanten (1 of 1 = 0), zonder gebruikersinvoer. Gebruikersrechten en 2FA zijn aanvullende beveiligingslagen; zij vervangen parameterbinding niet.

## Responsive ontwerp

- De layout bevat een viewport-instelling zodat de breedte van een telefoon wordt gebruikt.
- CSS Grid en Flexbox verdelen kaarten en formulieren. Media queries in `public/css/zomer.css` en `public/css/examen.css` zetten de indeling op kleine schermen om.
- Brede tabellen hebben een eigen scrollcontainer. Een chauffeur ziet adres, brievenbusaanduiding en handtekeningvereiste ook in het mobiele overzicht.
- Het handtekeningveld ondersteunt muis en touch. Het scanformulier behoudt de QR-camera, foto en Track & Trace als terugval.

## Designprincipe

Separation of concerns: elk onderdeel heeft een eigen verantwoordelijkheid. De controller verwerkt HTTP-invoer, ShipmentWorkflow controleert de statusvolgorde en rollen, Bezorgbewijs controleert de afleverlocatie en handtekening, en NdwWegafsluitingen leest de verkeersbron. De views hoeven die regels niet zelf uit te voeren. Daardoor zijn de onderdelen los te testen en eenvoudiger te onderhouden.

## Databron voor verkeersinformatie

NDW levert openbare tijdelijke weg-, rijbaan-, rijstrook- en brugafsluitingen van wegbeheerders. De bron is https://opendata.ndw.nu/tijdelijke_verkeersmaatregelen_afsluitingen.xml.gz (DATEX II v3). Zie https://docs.ndw.nu/producten/situatieberichten-v3/vm-afsluitingen/.

De routepagina toont alle actuele matches op ingevoerde wegnummers en straatnamen, zonder een limiet van tien. Zij is geen routeplanner met GPS-geometrie: meldingen zonder herkenbare wegnaam kunnen niet automatisch worden gekoppeld. De importdatum wordt getoond. Bij een storing blijft een eerdere succesvolle import beschikbaar. De directe ANWB-koppeling moet nog met de opdrachtgever worden afgestemd als die specifieke bron verplicht is.

De bovenstaande uitleg is bedoeld om te oefenen. Laat tijdens de eindbeoordeling zelf zien hoe de code werkt en geef je uitleg in je eigen woorden.
