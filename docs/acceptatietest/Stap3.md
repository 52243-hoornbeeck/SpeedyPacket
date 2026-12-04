# SpeedyPackage — acceptatievoorstel stap 3

## Uitgevoerde technische controles

De automatische tests zijn uitgevoerd met PHP 8.4 en PHPUnit 12 op een aparte SQLite-geheugendatabase: **10 tests, 100 geslaagde assertions**. De testgegevens en mail-/HTTP-antwoorden zijn fictief. Op een afzonderlijke MariaDB 10.4-testinstantie is het schema uit stap 2 zonder klantgegevens nagebouwd. De nieuwe migratie is succesvol uitgevoerd; een bestaande testzending bleef behouden. Ook de volledige scanvolgorde, aflevering bij buren via Track & Trace en de unieke facturatie-export werkten op MariaDB.

De start- en inlogpagina zijn gecontroleerd in de browser. De startpagina is eveneens op een viewport van 390 pixels breed bekeken; de layout heeft geen horizontale overloop.

De volledige stap 3-installatie is bovendien uitgevoerd op een aparte XAMPP-kopie met een eigen MariaDB-testdatabase: onderhoudsmodus, database- en bronbestandenback-up, kopiëren, migratie, routecontrole en afsluiten van onderhoudsmodus waren succesvol. De originele XAMPP-installatie is niet aangepast door deze proef.

## Functionele eisen

| Eis | Implementatie en acceptatie | Status |
|---|---|---|
| FE01–FE02 | Pakket aanmelden met verplichte naam-, adres- en postcodevelden; ontvangersmail. | Geïmplementeerd, automatische registratie getest |
| FE03–FE04 | PDF-label met adressen, gewicht, afmetingen, type, unieke Track & Trace-code en ondertekende QR. | PDF en registratie getest |
| FE05 | Handmatige Track & Trace-invoer op het scanstation; geldige QR vereist een bijpassende handtekening. | Getest |
| FE06–FE07 | PDOK-postcodecontrole, twaalf bestaande provincierayons, sorteerbakken en sorteercentrum. | Automatische toewijzing met testantwoord getest; echte PDOK-bereikbaarheid nog controleren |
| FE08–FE09 | Vaste volgorde van scanhandelingen en rollen; een onjuiste overgang wordt geweigerd. Status is afgeleid uit de laatste gebeurtenis. | Getest |
| FE10 | Responsief chauffeursdashboard, pakketdetails en afleveradres voor toegewezen zendingen. | Roltoegang en pagina getest; fysieke telefoonproef nog doen |
| FE11 | Chauffeurs zien actuele meldingen voor hun rayon uit de verkeersdatatabellen. | Live ANWB-contract/feed nog nodig (Should) |
| FE12–FE13 | Afwijking niet thuis, buurbezorging, verzamelpunt, schade en retour. Afleverregistratie met actor, locatie, tijd en invoermethode. | Normale aflevering, buurbezorging en retour getest |
| FE14 | Alleen geverifieerde, ingelogde klanten kunnen hun eigen zendingen bekijken. | Getest |
| FE15 | PDF-retourbon voor niet-leverbare of geretourneerde zendingen. | Getest; opmaak met opdrachtgever bevestigen |
| FE16 | Distributie heeft pakket- en sorteertaken, maar geen gebruikersbeheer. | Getest |
| FE17 | Fortify, verplichte bevestigde TOTP en eenmalige herstelcodes, geen optionele uitschakeling van 2FA. | Inschrijving en volgende login getest |
| FE18–FE19 | Automatische beschikbare facturatieregel na aflevering, pull-API en optionele push met herhaalpogingen en bevestiging. Geen dubbele export en geen export van niet-afgeleverde pakketten. | API, afgewezen en geaccepteerde push getest met gesimuleerde ontvanger; echte facturatiekoppeling configureren |
| FE20 | Track & Trace-mail bij registratie; mislukte verzending blijft beschikbaar voor retry. | Mailaanroep getest; lokale logmailer stuurt nog geen echte e-mail |

## Stappen en uitzonderingen

De database behoudt de vijf oorspronkelijke statuscodes en breidt deze uit tot achttien bezorg- en afwijkingsstatussen. De dertiende reguliere stap, 'pakket kan gefactureerd worden', is een aparte afgeleide facturatiestand. Daardoor blijft de oorspronkelijke afleverstatus met bewijs intact. Een chauffeur kan bij afwezigheid een aflevering bij buren registreren of het pakket naar een verzamelpunt of retour leiden. Beschadigde en niet-leverbare pakketten zijn niet factureerbaar zonder geldige aflevering.

## Acceptatie met docent en opdrachtgever

1. Start MySQL in XAMPP, installeer de stap 3-update en vernieuw `http://127.0.0.1:8000`.
2. Maak je eigen beheerder aan (`artisan speedy:maak-beheerder`). Gebruik voor een lokale demonstratie desgewenst `artisan speedy:demo-accounts` en stel per account verplichte 2FA in. Gebruik alleen fictieve persoons- en pakketgegevens.
3. Meld als verzender een pakket aan met een bestaand Nederlands adres. Controleer label, code, provincie, sorteervak en mail in de lokale mailomgeving.
4. Wijs als distributiemedewerker een chauffeur in het juiste rayon toe. Doorloop alle controlepunten met de juiste rol en scan. Probeer daarna dezelfde scan; verwacht geen tweede statusgebeurtenis. Probeer geen willekeurige status te bewerken.
5. Open als chauffeur het pakket op een telefoon; controleer het afleveradres, scan met een ondersteunde QR-lezer of gebruik de Track & Trace-code. Test drie aparte zendingen: niet thuis en buren/verzamelpunt; beschadigd; niet leverbaar en retour. Controleer de retourbon.
6. Log als ontvanger in en controleer uitsluitend de eigen zending. Controleer dat de distributierol geen accounts kan beheren en de ICT-rol geen pakketdetails kan ophalen.
7. Configureer een testfacturatieclient. Controleer dat uitsluitend afgeleverde zendingen één exportregel krijgen en dat een herhaalde request_key hetzelfde resultaat retourneert.
8. Test de echte maildienst en facturatie met de opdrachtgever voordat het systeem wordt opgeleverd.

## Nog vast te leggen

- De ANWB-feed, exacte responstijdnormen, maximale pakketafmetingen/gewichten en de definitieve retourbonopmaak moeten met de opdrachtgever worden afgestemd. De huidige invoergrenzen (50 kg en 300 cm per zijde) zijn voorlopige validatiekeuzes.
- De lokale ontwikkelomgeving gebruikt standaard de logmailer. Voor echte mail en facturatie zijn een externe provider, het overeengekomen contract en een scheduler nodig. Camerascannen op een echte telefoon vereist HTTPS en browserondersteuning; de Track & Trace-noodprocedure blijft beschikbaar.
- De AVG vereist naast rolbeperking en gegevensminimalisatie ook organisatorische afspraken, productiebeveiliging, bewaartermijnen, toegangsbeheer en periodiek geteste back-ups. Dit document is geen AVG-certificering.
- Voer de eindacceptatie met de ICT'er en opdrachtgever uit. De automatische tests zijn geen vervanging van hun officiële acceptatiebeslissing.
