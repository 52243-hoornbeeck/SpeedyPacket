# Herstelupdate 3.1 — postcode en QR-scans

## Oorzaak en oplossing

Het project gebruikte een externe PDOK-verbinding zonder een expliciete lokale CA-bundel en had geen noodprocedure wanneer de verbinding niet beschikbaar was. De portable PHP-installatie had geen ingevulde `curl.cainfo` of `openssl.cafile`. De daadwerkelijke database bevatte op het controlemoment ook nog vijf oorspronkelijke statussen en niet de pakketafmetingskolommen uit stap 3. De scanner testte uitsluitend de aanwezigheid van de beperkte browser-API `BarcodeDetector`.

Deze update houdt TLS-verificatie actief, gebruikt een gecontroleerde publieke CA-bundel en laat alleen bij een echte dienststoring een expliciet bevestigde provincie toe. Een geldig online resultaat of een eerder gevalideerd adres uit de cache blijft leidend. Een onvindbaar adres bij een beschikbare dienst wordt afgewezen. Handmatige toewijzing wordt met bron `handmatig` vastgelegd en toont een controlewaarschuwing in de pakketlijst, details en sorteeromgeving. De database-update behoudt bestaande rijen en accounts.

De scanner kan de native browserdecoder en de afzonderlijke lokale jsQR-bibliotheek gebruiken. De foto-optie gebruikt de bestandskiezer of de gewone camera-app en werkt zonder afbeeldingsupload. Cameratoegang wordt nooit automatisch gevraagd of stilzwijgend toegestaan. Servercontrole van QR-handtekening, rollen en statusvolgorde blijft ongewijzigd.

## Uitgevoerde tests

- Laravel/PHPUnit op SQLite :memory:: **13 tests, 136 assertions geslaagd**. Hieronder vallen succesvolle postcodecontrole, dienststoring, expliciete bevestiging, een niet-bestaand adres, cache, inloggen, 2FA, scanvolgorde, PDF's en facturatie.
- Node-tests voor QR-logica: native decoder, fallbackdecoder, gemockte livecamera, geweigerde cameratoestemming, scherpe foto en het vrijgeven van de camera zijn geslaagd. Geen echte camera of live klantgegevens gebruikt.
- De complete herstelinstaller is zonder netwerk uitgevoerd op een aparte XAMPP-kopie met een replica van het oude MariaDB-schema en één fictieve zending. De database- en bestandsback-up, publieke CA-bundel, beide migraties, routecontrole en afsluiting van onderhoudsmodus zijn geslaagd. Na afloop waren er 18 statussen, alle noodzakelijke kolommen en dezelfde bestaande testzending.
- De npm-download en de directe PDOK-verbinding konden in de ontwikkelomgeving niet daadwerkelijk naar internet. Daarom is de real-life decoderrooktest onderdeel van de installatieprocedure op de eigen computer: het vastgezette pakket wordt gedownload, op integriteit gecontroleerd en met een synthetische, door BaconQrCode gegenereerde testcode getest. De fysieke camera moet daarna door de gebruiker worden toegestaan en getest.

## Acceptatie op de eigen computer

1. Start de herstelupdate, typ JA, en wacht op de uitkomst van de database-upgrade en QR-bibliotheek.
2. Registreer een pakket met een geldig adres. Indien PDOK onbereikbaar is, kies de provincie bij de noodprocedure en vink de bevestiging aan. Controleer dat de waarschuwing zichtbaar is en het label toch wordt gegenereerd.
3. Open Pakket scannen in een normale browser op `http://127.0.0.1:8000`. Geef zelf toestemming voor je camera. Houd een verzendlabel in beeld totdat de scanner de volledige code toont.
4. Test daarnaast een foto of PNG van een echt verzendlabel. De code wordt ingevuld, de status verandert pas na verwerking van een geautoriseerde scan. Bij een onleesbare QR blijft Track & Trace-invoer beschikbaar.

Bronnen: PDOK Locatieserver (https://www.pdok.nl/pdok-locatieserver), curl TLS-verificatie (https://curl.se/docs/sslcerts.html), jsQR 1.4.0 (https://www.npmjs.com/package/jsqr), MediaDevices getUserMedia (https://developer.mozilla.org/en-US/docs/Web/API/MediaDevices/getUserMedia).
