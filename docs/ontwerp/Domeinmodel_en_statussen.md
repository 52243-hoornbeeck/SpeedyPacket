# SpeedyPackage domeinmodel en conventies

De website gebruikt de aangeleverde UML/ERD als logisch domeinmodel. De
bestaande SQL-tabellen en numerieke interne sleutels blijven behouden om
accounts, 2FA, bestaande QR-labels en de pakketgeschiedenis niet te breken.
De nieuwe migratie voegt unieke UUID's en relaties toe. Er worden geen
bestaande pakketten, gebeurtenissen of accounts verwijderd of herschreven.

| ERD onderdeel | Implementatie | Opslag |
| --- | --- | --- |
| Gebruiker | Abstracte Gebruiker; concreet User voor Fortify; Gebruikersrol en ShipmentPolicy | users.gebruiker_id, account_role |
| Verzender / Ontvanger | Zelfde klantaccount in twee pakketgebonden rollen; isVerzenderVan, sender, recipient | users, shipments.sender_id / recipient_id |
| Chauffeur, Distributiemedewerker, ICTBeheerder | Rolcontexten met afzonderlijke bevoegdheden en route-middleware | users.account_role |
| Pakket | Pakket; Shipment is compatibele Laravel-subklasse | shipments.pakket_id |
| Adres | Onveranderlijk Adres-object; verzendAdres() en afleverAdres() | Bestaande adresvelden van shipments |
| Distributiecentrum | Distributiecentrum | distributiecentra.centrum_id |
| Sorteerlaan | Sorteerlaan met provincie(), rayon() en centrumrelaties | regions.laan_id, distributiecentrum_id, provinciaal_centrum_id |
| StatusWijziging | StatusWijziging; ShipmentScan blijft de compatibele opslagklasse | shipment_events.wijziging_id |
| Scan en ScanType | Scan-projectie van QR/Track & Trace-gebeurtenissen; ScanType-enum | shipment_events |
| Bezorgpoging en BezorgResultaat | Bezorgpoging-projectie en resultaat-enum | shipment_events met bezorguitkomst |
| Retour | Retour-projectie per geregistreerde retourgebeurtenis | shipment_events |
| Verzendlabel | Verzendlabel-object; unieke afgeleide UUID, QR-payload en beveiligde PDF-route | gegenereerd uit shipments en de bestaande QR-ondertekeningssleutel |
| Notificatie | Notificatie met onderwerp en werkelijk geregistreerde mailtijd | notificaties |
| Facturatie | Facturatie-object met stabiele UUID, export en werkelijke bevestiging | billing_export_items.factuur_id, confirmed_at |
| VerkeersService | haalWegafsluitingenOp() leest uitsluitend bestaande verkeersmeldingen | traffic_reports, traffic_report_regions |

Adres, scan, bezorgpoging en retour zijn domeinprojecties van de bestaande
gegevens (geen tweede, inconsistente kopie). De koppeling van accounts aan
pakketten, rollen en QR-bewijs blijft dezelfde. Het diagram toont logische
centra; er worden geen fysieke adressen of ANWB-meldingen verzonnen. Het
bestaande nullable ontvangersaccount blijft mogelijk zolang een ontvanger
zich nog niet heeft geregistreerd.

## Statusworkflow

App/Enums/PakketStatus.php is de centrale catalogus met alle 25 enumwaarden
uit het diagram. De 13 hoofdstappen staan in de volgorde van het PvE:

1. Pakket aangemeld.
2. Pakket wordt ingepakt.
3. Klaar voor ophalen.
4. Opgehaald door koerier.
5. Aangekomen bij distributiecentrum.
6. Pakket wordt gesorteerd.
7. Onderweg naar provinciaal verzamelpunt.
8. Aangekomen bij provinciaal verzamelpunt.
9. Klaar voor bezorging.
10. Meegegeven aan chauffeur.
11. Onderweg naar ontvanger.
12. Pakket afgeleverd (of geldig afgeleverd bij buren).
13. Pakket kan gefactureerd worden.

Aanvullende ERD-controlepunten zijn DC geregistreerd, Klaar voor transport,
Regionaal gesorteerd, Retour aangemeld, Retour ontvangen en Gefactureerd.
De drie tussenstappen en Retour aangemeld zijn optionele fijnmazige
controlepunten; de bestaande hoofdovergangen blijven geldig voor
compatibiliteit met de eerdere werkprocessen. Een hoofdcontrolepunt kan
niet willekeurig worden overgeslagen, en eerder geregistreerde stappen
worden niet achteraf ingevuld. Alle zes PvE-afwijkingen zijn beschikbaar
via de passende rol en voorganger. Voor afwijkingen is een reden verplicht.

De aflevergebeurtenis blijft onveranderlijk. Factureerbaar en Gefactureerd
zijn afgeleide standen. Een geldige aflevering (ook bij buren) maakt een
pakket factureerbaar. Een export alleen is geen bewijs van facturering.
Gefactureerd wordt pas getoond na expliciete bevestiging door de betrokken
facturatieclient.

De bestaande beveiligde API voor export blijft compatibel. Als het
facturatiesysteem daadwerkelijk heeft gefactureerd, kan het binnen de
bestaande bevoegdheid billing:export een bevestiging sturen naar
POST /api/facturatie/exports/bevestigingen met de eigen request_key (UUID)
en tracking_codes (lijst van codes uit die export).
Bij push kan een bevestigde reactie daarnaast invoiced: true bevatten.
De bevestiging is idempotent en beperkt tot de eigen export. Een echte
externe facturatie- of ANWB-koppeling moet met de opdrachtgever worden
afgestemd.

## Naamgeving

- Klassen, modellen, enums en services: PascalCase en enkelvoud.
- Methoden en variabelen: camelCase; enum-cases volgen de hoofdletters van het UML-diagram.
- Tabellen: meervoud en snake_case, bestaande Engelse tabelnamen blijven
  leidend voor compatibiliteit. Nieuwe kolommen gebruiken snake_case.
- Publieke routes: kleine letters en leesbare Nederlandse URL's.
- Laravel MVC: Domeinmodellen en services verzorgen de bedrijfsregels;
  controllers valideren en sturen de uitvoer, Blade verzorgt de weergave.
- Auth, verificatie, verplichte 2FA en rollen blijven actief. Gebruik geen
  echte klantgegevens voor tests en commit geen .env of geheime sleutels.
