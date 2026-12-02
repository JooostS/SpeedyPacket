# SpeedyPacket LVS – opzet (bron: PvE, FO, TO in `C:\xampp\htdocs\Leerjaar-3\Project-09`)

Stack: Laravel 13 (MVC), MySQL, Tailwind, Tahoma, herfstpalet (`#F6C26C #FFA624 #C8B847 #CA5B0A #C53C08 #8F2404`).
Responsive webapp, geen native app. Alles achter 2FA.

## Wat we in totaal maken

1. **Fundament**: rollen (verzender, ontvanger, DC-medewerker, DC-coördinator, koerier, admin), login, registratie, 2FA (TOTP + 8 herstelcodes), middleware `role:` + `two_factor`, policies.
2. **Referentiedata**: provincies, postcodereeksen, opslagplekken, prijsklassen, 25 statussen + toegestane overgangen.
3. **Pakketten**: aanmelden (verzender), prijs uit prijstabel, QR-token + label, trackcode per mail.
4. **Statusproces**: `StatusService` (overgang controleren, loggen, neveneffecten), scannen + handmatig, correcties door coördinator.
5. **Distributiecentrum**: scan, rayon (provincie) + opslagplek, lijst per provincie, bewerken (niet datum/adres).
6. **Koerier (mobiel)**: bezorglijst, eigen volgorde, adresdetail, QR-scan bij aflevering, niet thuis (buren/terug), verkeersmeldingen.
7. **Ontvanger**: volgen (status, tijd, locatie), datum/adres wijzigen, retour + retourbon-PDF (30 dagen).
8. **Facturatie-API**: Bearer-token, JSON, geen dubbele facturatie (401/404/409).
9. **Verkeers-API**: NDW of ANWB (keuze nog open, bespreken met docent), `traffic:import` elke 5 min.
10. **Beheer**: gebruikersbeheer, prijsklassen, dashboard (could have).
11. **Testdata + tests**: seeders (10 accounts, ~60 pakketten, afwijkend proces voor demo), Pest feature tests, acceptatietest.

Buiten scope: meertaligheid, offline-modus, cloud, betalingen.

## Voorgestelde bouwvolgorde

1. Migraties + models + seeders voor de referentietabellen en `users`/`roles`
2. Login, registratie, 2FA, rollen
3. Pakket aanmelden + QR + label (verzender)
4. `StatusService` + scannen (DC)
5. Koerierronde + aflevering
6. Ontvanger: volgen, wijzigen, retour
7. Facturatie-API
8. Verkeers-API
9. Beheer + dashboard
10. Huisstijl/polish, acceptatietest

## Open punten (nog niet beslist)

Verkeers-API (NDW/ANWB), retourbon-inhoud, routeplanning (RouteXL?), retourkosten, e-mailverificatie ontvangers, bewaartermijn/AVG.
