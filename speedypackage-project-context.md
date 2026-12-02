# Projectcontext: SpeedyPackage B.V. – Logistiek Volgsysteem (LVS)

Dit bestand is de samenvatting van het hele project. Lees het volledig voordat je iets doet. De gebruiker geeft daarna zelf de opdrachten.

## Waar vind je de rest van de informatie

**Kijk voor details altijd in de projectmap `C:\xampp\htdocs\Leerjaar-3\Project-09\`.** Dit bestand is een samenvatting; de documenten in die map zijn leidend. Bij twijfel of tegenstrijdigheid: lees het brondocument.

| Bestand in de map | Inhoud | Lees dit voor |
|---|---|---|
| `Antwoorden-Vragenlijst-SpeedyPackage.docx` | Antwoorden uit het klantgesprek (V1–V51) | Wat de klant echt zei, onduidelijkheden |
| `PvE-SpeedyPackage.docx` / `.pdf` | Programma van Eisen (MoSCoW, 59 must-eisen) | Eisen, rechtentabel, statusverloop |
| `FO-SpeedyPackage.docx` / `.pdf` | Functioneel Ontwerp: 43 user stories, 43 use cases (UC-01…43), validatieregels, bedrijfsregels BR-01…12 | Gedrag per use case, foutmeldingen |
| `Schermontwerpen-SpeedyPackage.docx` | Sitemap en wireframes S-01…S-22 (mobiel en desktop) | Schermen per rol |
| `TO-SpeedyPackage.docx` / `.pdf` | Technisch Ontwerp: rollen/beveiliging, statusdiagram, ERD (20 tabellen), klassendiagram, services, routes, API's, testdata | Database, klassen, controllers, routes |
| `Testplan-SpeedyPackage.docx` / `.pdf` | Testplan en testrapport: 10 scenario's, 49 testgevallen | Acceptatietest |
| `Codingconventies-SpeedyPackage.docx` / `.pdf` | Naamgeving, MVC-lagen, veiligheid, testen, git, controle voor oplevering | Hoe de code eruit moet zien |
| `Huisstijl-SpeedyPackage.docx` + `Logo-SpeedyPackage.png` | Herfstpalet, Tahoma, nieuw SP-logo | Styling |
| `ReflectieFeedback_p09.docx` | Reflectieformulier (gedragsresultaten, verbeterpunten) | Alleen voor de reflectie |
| `Planning.url` | Link naar de planning in Notion | Planning |

Let op: de `.docx`-bestanden zijn leidend, de `.pdf`-versies zijn exports. De `.docx` is te lezen door `word/document.xml` uit het zip-bestand te halen.

## Werkafspraken voor Claude Code

- Wacht op de opdrachten van de gebruiker. Begin niet uit jezelf met bouwen.
- Dit is een schoolopdracht met een authenticiteitsverklaring: het werk moet eigen werk van de gebruiker zijn. Code die alleen door een AI-tool is gegenereerd is niet toegestaan. Leg dus uit wat je doet en waarom, geef bij voorkeur uitleg, voorbeelden en reviews, en schrijf niet ongevraagd het hele project voor de gebruiker.
- Verzin geen eisen. Als iets niet in dit bestand of de documenten staat, vraag het of markeer het als open vraag.
- Volg de Codingconventies (zie hieronder en het document).
- Schrijf in het Nederlands (code en database in het Engels, zie Codingconventies).

## 1. Opdrachtgever en achtergrond

- Opdrachtgever: dhr. V.E.R. Stuur, oprichter van transportbedrijf SpeedyPackage B.V.
- Opdrachtnemer: Joost Schreuders (Leerjaar 3, Project 09).
- Context: na corona is de online markt enorm gegroeid; logistieke bedrijven bloeien maar de marges staan onder druk. Wat vandaag besteld is, moet liefst dezelfde dag nog bezorgd worden.
- Doel: de markt winnen met goede software. Het systeem moet eenvoudig blijven ("de kunst van het weglaten").
- Volume: nu ca. 5 pakketten per dag, over 2 jaar ca. 150 per dag.

## 2. Het proces

1. **Versturen**: bij aanmelden krijgt het pakket een QR-code (alleen een onraadbare token) met een verzendlabel.
2. **Sorteercentrum (DC)**: op basis van de QR wordt het pakket in het juiste rayon (= provincie) en op de juiste plek gezet.
3. **Koerier**: mobiele webapp met bezorglijst, doorklik naar details, verkeersinfo (wegafsluitingen, files, vertragingen) en QR-scan bij aflevering.
4. **Volgen**: ontvanger en verzender zien status, verwachte bezorgtijd en locatie van de koerier.
5. **Facturatie**: extern facturatiesysteem leest bezorgde pakketten via een beveiligde API; status verandert zodat er nooit dubbel gefactureerd wordt. Na betaling wordt het pakket "Afgerond".

### Statusverloop (25 statussen, zie TO par. 3 voor het diagram)

- **Bij de verzender**: Besteld → Aangemeld bij verzender → Bij verzender inpakken → Bij verzender sorteren → Verzender heeft het klaarstaan → Opgehaald bij verzender
- **Distributiecentrum**: Bezorgd bij DC → Aangemeld bij DC → Sorteren in DC → Klaargezet bij DC → Meegegeven aan koerier
- **Verzamelpunt provincie**: Afgeleverd bij verzamelpunt provincie → Aangemeld bij provincie → Sorteren provincie → Klaarzetten voor koerier → Meegegeven aan bezorgkoerier
- **Bezorging**: Afgeleverd bij klant (handtekening optioneel) / Afgeleverd bij buren / Niet thuis, terug naar verzamelpunt (dan nieuwe poging)
- **Facturatie**: Uitgelezen door facturatie → Afgerond
- **Retour (binnen 30 dagen na aflevering)**: Retour aangemeld → Retour ontvangen in DC → Retour verzonden naar verzender → Retour afgeleverd bij verzender

Overgangen staan in de tabellen `statuses` en `status_transitions` (met rol), zodat het verloop zonder code te wijzigen is. Alles loopt via `StatusService::set()` in één transactie met een regel in `status_logs`.

## 3. Rollen en rechten

| Rol | Mag | Apparaat |
|---|---|---|
| Verzender (webshop) | Registreren, pakketten aanmelden (ook meerdere tegelijk), label met QR printen, status volgen; ziet alleen eigen pakketten | Computer/mobiel |
| Ontvanger (klant) | Registreren, status + verwachte bezorgtijd + koerierlocatie zien, **alleen** bezorgdatum en adres wijzigen, retourbon als PDF | Computer/mobiel |
| DC-medewerker | Pakketten scannen (of handmatig invoeren), gegevens raadplegen | Scanner/mobiel |
| DC-coördinator | Erft medewerker; pakketgegevens bewerken **behalve** bezorgdatum en adres; status corrigeren (met reden, gelogd) | Computer/mobiel |
| Koerier | Bezorglijst, adresdetails, eigen volgorde, verkeersinfo, scannen bij ophalen/afleveren, niet-thuis, locatie delen, optioneel handtekening | Alleen mobiel (privételefoon) |
| Beheerder (admin) | Alles, incl. gebruikersbeheer van álle gebruikers | Computer |
| Facturatiesysteem | Extern: leest via API bezorgde pakketten uit en meldt betaling (Bearer-token, geen 2FA) | API |

Elke gebruiker heeft precies één rol. Testaccounts volgens PvE eis 9: 1 DC-medewerker, 1 DC-coördinator, 1 verzender, 1 koerier, 1 admin.

## 4. Technische eisen en keuzes

**Verplicht** (ontbreekt een van deze, dan geen voldoende voor het technische deel):
- Veiligheid: invoervaliditeit, bescherming tegen injections, 2FA voor iedereen.
- Voldoende en relevante testdata.
- Oplevering met een uitgebreide acceptatietest.
- MVC-concept en een framework.

**Gekozen stack** (Codingconventies/TO): Laravel 13 (PHP 8.5), MySQL (XAMPP lokaal), Blade (MVC), Tailwind CSS (mobile-first), Pest voor tests, Laravel Pint (PSR-12), Git/GitHub. Responsive webapp, geen native app.

**Beveiliging (TO par. 2.2)**: bcrypt-hash, max. 5 inlogpogingen per minuut, altijd dezelfde neutrale foutmelding, gedeactiveerde accounts geweigerd; 2FA via TOTP (6 cijfers) plus 8 eenmalige herstelcodes, secret versleuteld; Form Requests, CSRF, alleen Eloquent/parameter-queries; HTTPS; middleware `auth`, `two_factor`, `role:...` plus `PackagePolicy`; pakket van een ander geeft 404; `Gate::before()` voor admin; locatie koerier wordt na de ronde gewist; gebruikers worden gedeactiveerd, niet verwijderd.

**Architectuur (TO par. 5)**: controllers roepen alleen services aan; bedrijfslogica staat alleen in services (`PackageService`, `StatusService`, `ProvinceService`, `PricingService`, `QrService`, `TrackingCodeService`, `PackageReturnService`, `DeliveryRoundService`, `BillingService`, `TrafficImportService`). Verkeersbron via interface `TrafficSource` met `NdwSource` en `AnwbSource`.

**Database**: 20 tabellen, o.a. `roles, users, change_logs, recovery_codes, provinces, postcode_ranges, storage_locations, price_classes, statuses, status_transitions, packages, status_logs, tracking_codes, package_returns, delivery_rounds, delivery_stops, signatures, billing_readouts, api_clients, traffic_reports`. Echte foreign keys; dubbele facturatie wordt afgedwongen met een unieke sleutel op `billing_readouts.package_id`.

**Facturatie-API (TO par. 6.1)**: REST/JSON, Bearer-token (SHA-256-hash opgeslagen), 60 aanvragen/min. `GET /api/v1/facturatie/pakketten`, `POST …/{pakketnummer}/uitgelezen`, `POST …/betaald`. Responses: 200, 401 (token ongeldig), 404 (onbekend), 409 (al uitgelezen / verkeerde status).

**Verkeers-API (TO par. 6.2)**: scheduler elke 5 minuten (`traffic:import`), upsert op (`source`, `external_id`), koppelen aan provincie, verlopen meldingen verwijderen, bij storing blijven oude meldingen staan. Keuze NDW (`https://opendata.ndw.nu/wegwerkzaamheden.xml.gz`, XML) of ANWB (`https://api.anwb.nl/`, JSON) is nog open.

**Routes (TO par. 5.3)**: URL-paden Nederlands, kebab-case (`/mijn-pakketten`, `/dc/pakketten`, `/koerier`, `/beheer/gebruikers`); routenamen Engels (`packages.index`). Schermnummers S-01…S-22 staan in Schermontwerpen.

## 5. Bedrijfsregels (FO par. 7.2)

- BR-01 Elke QR hoort bij precies één pakket en bevat alleen een onraadbare token.
- BR-02 Een pakket wordt nooit twee keer gefactureerd (unieke registratie in de database).
- BR-03 Retour kan binnen 30 dagen na aflevering.
- BR-04 Retourkosten zijn voor de klant als het pakket is afgeleverd maar de klant het niet wil houden.
- BR-05 Rayon = provincie; opslagplek in het DC volgt uit de provincie.
- BR-06 Ontvanger wijzigt alleen datum en adres; coördinator alles behalve datum en adres; admin alles.
- BR-07 Bij elke wijziging van datum of adres volgt een nieuwe track-and-tracecode (anders eenmalig verstuurd per e-mail).
- BR-08 Elke statuswijziging wordt gelogd (tijdstip, gebruiker/systeem, methode: scan/handmatig/systeem).
- BR-09 Zonder geslaagde 2FA geen toegang tot gegevens.
- BR-10 Verzender ziet eigen pakketten, ontvanger de zijne, koerier alleen pakketten in zijn rayon op zijn bezorgdag.
- BR-11 Locatie koerier wordt alleen gedeeld tijdens een actieve ronde.
- BR-12 Alleen toegestane statusovergangen; correcties door de coördinator zijn gelogd.

**Validatie (FO par. 7.1)**: naam 2–100 tekens; postcode `1234 AB` (niet beginnend met 0); telefoon 10 cijfers of +31; e-mail uniek; wachtwoord min. 8 tekens; 2FA-code precies 6 cijfers; gewicht > 0 en binnen prijstabel; afmetingen hele cm; bezorgdatum niet in het verleden; opslagplek moet bij provincie van pakket horen. Foutmeldingen staan letterlijk in het FO.

## 6. Eisenoverzicht (MoSCoW, uit het PvE)

- **Must** (59 eisen): inloggen/registreren/2FA, gebruikersbeheer, statusverloop, rayon/plek, niet-thuis, retour (30 dagen, retourkosten), geen dubbele facturatie, demo met afwijkend proces, pakket aanmelden + QR + label, ontvanger volgen/wijzigen/retourbon-PDF, DC scannen/handmatig/bewerken, koerier-app + verkeersinfo + scan, facturatie-API, veiligheid, responsive, herfstachtig modern design in Tahoma, testdata, acceptatietest, **10% van alle functies testen**.
- **Should**: prijstabel (publieke info), meerdere pakketten tegelijk aanmelden (elk eigen QR), routeplanning (RouteXL of ander hulpmiddel).
- **Could**: handtekening bij aflevering, dashboard (aantal pakketten, afleversnelheid, breuk).
- **Won't**: meerdere talen/internationaal, offline-modus/backup bij wifi- of data-uitval, cloud-hosting, betalingsconfiguratie.

## 7. Design

- Framework: Laravel Blade + Tailwind CSS. Lettertype: **Tahoma**. Uitstraling: herfstachtig en modern, warme kleuren, afgeronde hoeken, veel witruimte.
- Palet (Tailwind-themakleuren, geen losse hexcodes in views, bv. `bg-autumn-gold`):

| Kleur | HEX | Gebruik |
|---|---|---|
| Zacht herfstgoud | #F6C26C | Lichte accenten, badges, gemarkeerde rijen |
| Warm oranje | #FFA624 | Actieve tab, secundaire knop, "nu"-markering |
| Mosterd / olijfgoud | #C8B847 | Succesbadges, voltooide stappen |
| Gebrand oranje | #CA5B0A | Primaire knop, tussenkoppen, genummerde stops |
| Herfstrood | #C53C08 | Foutmeldingen, waarschuwingen |
| Donker roestbruin | #8F2404 | Menubalk, koppen, tekstcontrast, logo |

- Logo: SP-beeldmerk in gebrand oranje en donker roestbruin (`Logo-SpeedyPackage.png`), in de menubalk op een witte achtergrond.
- Vereist maar nog niet vastgelegd: **minimaal 2 designprincipes en 1 archetype kiezen en beschrijven** (PvE eis 54; staat nog niet in FO of schermontwerpen). Voorbeelden van principes: Form Follow Function, Gulden Snede, Zelfsimilariteit, Symmetrie, Gestalt, Gutenberg-diagram, Horror Vacui, Affordance, Wet van Fitts, Nudging.

## 8. Codingconventies (samenvatting)

- Code, tabellen, kolommen, routenamen Engels; teksten voor de gebruiker en URL-paden Nederlands. Laravel-conventies winnen, behalve namen die het TO vastlegt (bv. `delivery_date`, `max_weight_g`).
- PSR-12 met `vendor/bin/pint --dirty` voor elke commit; types overal; property promotion; geen magic numbers (bv. retourtermijn 30 dagen in enum/config); geen `dd()`, `dump()` of uitgecommentarieerde code.
- MVC met servicelaag: view alleen presentatie, controller dun, Form Request voor validatie (alleen `validated()`), service voor logica en `DB::transaction()`, policy/middleware voor autorisatie, `with()` tegen N+1.
- Beveiliging: `#[Fillable]` per model, `{{ }}` (nooit `{!! !!}`), `@csrf`, geheimen in `.env`, `APP_DEBUG=false` bij oplevering.
- Git: branch per onderdeel (`feature/statusservice`), kleine commits met kort Nederlands bericht in gebiedende wijs ("Voeg statusovergangen toe").
- Tests: Pest feature tests in `tests/Feature` met `RefreshDatabase`; Engelse beschrijving (`it('picks the cheapest price class that fits')`). Minimaal: rechten per rol, 2FA, statusovergangen, prijsgrenzen, retourtermijn, facturatie-API (401 en 409), verkeersimport.
- Controle voor oplevering: `vendor/bin/pint --dirty`, `php artisan test --compact`, `php artisan migrate:fresh --seed` zonder fouten, geen debugcode, eisenlijst afvinken tegen de werkende applicatie.

## 9. Testdata en testen

- Seeders (TO par. 6.3): rollen, provincies, postcodereeksen, opslagplekken, prijsklassen, 25 statussen met overgangen, 10 testaccounts, ca. 60 pakketten in alle statussen, verkeersmeldingen.
- Demo-afwijkingen (PvE eis 17) moeten erin zitten: niet thuis (buren en terug), gewijzigd adres met vervallen trackcode, retour op tijd en te laat, dubbele facturatie, ongeldige postcode, dubbele scan, correctie door de coördinator.
- Testplan: handmatige black-box acceptatietest, 10 scenario's (TS-01…TS-10), 49 testgevallen (TC-xx.y), dekt 39 van 43 use cases. Niet getest: UC-27, UC-32, UC-42, UC-43. Acceptatiecriteria: alle gevallen van TS-01 (toegang/2FA) en TS-10 (facturatie) geslaagd, overige geslaagd of afgestemd, geen open bevindingen die het systeem onbruikbaar of onveilig maken.

## 10. Stand van zaken

Afgerond (documenten, versie 1.0): klantgesprek, PvE (19 nov 2026), FO (12 nov), Schermontwerpen (18 nov), Huisstijl, Technisch Ontwerp (24 nov), Testplan (25 nov), Codingconventies (25 nov).
**Nog te doen: de applicatie bouwen volgens het TO**, dan testen volgens het Testplan, daarna reflectie en presentatie/demo. Er is geen applicatiecode aanwezig in de map.

## 11. Open punten

- Verkeers-API: NDW of ANWB (of alternatief): afstemmen met de docent; ontwerp is onafhankelijk van de keuze. De provincie van een melding wordt bepaald uit de coördinaten: de provincie met het dichtstbijzijnde midden (zie TrafficImportService), niet met grenzen.
- Designprincipes en archetype kiezen en beschrijven (PvE eis 54).
- Reactietijd "binnen 3 seconden" (V11): onduidelijk waarop dit slaat.
- Retourbon: minimale inhoud nog uitzoeken; retourkostenbedrag niet bepaald (voorstel: prijs van de heenreis).
- "Breuk" voor het dashboard: voorstel = aantal retouren met reden "beschadigd".
- Retour na facturatie: kan voorkomen als het pakket al is uitgelezen; in het FO te bevestigen.
- Routeplanning: RouteXL of ander hulpmiddel, niet definitief.
- E-mailverificatie: ontvangers worden via e-mail aan pakketten gekoppeld; zonder verificatie kan iemand andermans pakketten zien (advies: verificatie toevoegen).
- Bewaartermijn/AVG niet besproken: tot dan wordt niets verwijderd. Ook niet beantwoord: digitale vaardigheid (V7), apparaten/browsers (V45), wat in versie 1 moet (V47).
- Telefoonnummer ontvanger is een optioneel veld (`recipient_phone`), de koerier ziet het.
- Naam "Meegegeven aan bezorgkoerier" (FO) = "Meegeven koerier" (PvE); zo gekozen om verwarring te voorkomen.
- Het FO verwijst naar "par. 6.4" voor het statusdiagram, maar dat staat in het TO (par. 3.1).
- Betekenis klantantwoorden "de wortel van alles testen" (V50) en "Knooppunt routes" (V25) onduidelijk.

## 12. Materialen en authenticiteit

Hardware: computer met ontwikkelomgeving, back-up, versiebeheer (GitHub). Software: VS Code/PHPStorm, Officepakket, git, eventueel een AI-tool voor code-snippets. **Bij gebruik van AI-tools moet de authenticiteitsverklaring "getekend" worden**: het werk moet eigen werk zijn, alleen door AI gegenereerde code is niet toegestaan.
