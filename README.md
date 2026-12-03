# SpeedyPacket – Logistiek Volgsysteem

SpeedyPacket is een webapplicatie waarmee transportbedrijf SpeedyPackage B.V. pakketten volgt van aanmelding tot factuur. Een verzender meldt een pakket aan en plakt er een label met QR-code op, het distributiecentrum scant en sorteert het, de koerier bezorgt het en de ontvanger kan meekijken.

Dit is een schoolproject (Leerjaar 3, Project 09).

## Het proces

1. **Aanmelden**: de verzender voert het pakket in; het systeem bepaalt de prijs en maakt een QR-label.
2. **Sorteren**: het distributiecentrum scant het pakket en geeft het een provincie (rayon) en opslagplek.
3. **Bezorgen**: de koerier krijgt een bezorglijst en scant het pakket bij aflevering.
4. **Volgen**: de ontvanger ziet de status en de locatie van de koerier.
5. **Factureren**: een extern facturatiesysteem leest bezorgde pakketten uit via een API.
6. **Retour**: tot 30 dagen na aflevering kan de ontvanger een retour aanmelden.

Elke statuswijziging wordt gecontroleerd tegen een tabel met toegestane overgangen en komt in de geschiedenis van het pakket.

## Wie doet wat

| Rol | Kan |
|---|---|
| Verzender | Pakketten aanmelden, labels printen, eigen pakketten volgen |
| Ontvanger | Pakketten volgen, bezorgdatum en adres wijzigen, retour aanmelden |
| DC-medewerker | Pakketten scannen of handmatig verwerken, gegevens bekijken |
| DC-coördinator | Alles van de medewerker, plus pakketten bewerken, statussen corrigeren en cijfers bekijken |
| Koerier | Bezorglijst, kaart, eigen volgorde, verkeersinfo, afleveren of "niet thuis" |
| Beheerder | Alles, plus gebruikers en prijsklassen beheren |

Verzenders en ontvangers kunnen zich zelf registreren. De beheerder maakt de overige accounts aan.

## Techniek

- Laravel 13 (PHP 8.4.1 of hoger), MVC met Blade
- MySQL
- Tailwind CSS 4 en Vite
- Leaflet (kaart) en qr-scanner (camera)
- Pest (tests) en Laravel Pint (codestijl)

Externe, gratis bronnen: [NDW](https://opendata.ndw.nu) voor verkeersmeldingen en de [PDOK Locatieserver](https://www.pdok.nl) om adressen op de kaart te zetten.

## Installeren

Nodig: PHP 8.4.1 of hoger (bijvoorbeeld uit Herd), Composer, Node.js en een draaiende MySQL-server (bijvoorbeeld uit XAMPP).

1. Maak een lege database met de naam `speedypacket`.
2. Installeer het project. Dit maakt ook `.env` aan; pas daarin zo nodig de databasegegevens aan.

   ```bash
   composer setup
   ```

3. Vul de database met testdata. **Let op:** dit wist alles wat er al in staat.

   ```bash
   php artisan migrate:fresh --seed
   ```

4. Start de server, de wachtrij en Vite.

   ```bash
   composer run dev
   ```

De applicatie draait op <http://localhost:8000>.

E-mails worden lokaal niet verstuurd, maar in `storage/logs/laravel.log` geschreven.

Camera en locatie werken in de browser alleen via `localhost` of HTTPS. Test je op een telefoon, dan is dus HTTPS nodig.

## Inloggen met testaccounts

Alle testaccounts hebben het wachtwoord `Welkom123!`. Bij de eerste keer inloggen koppel je een authenticator-app (2FA is voor iedereen verplicht).

| Rol | E-mailadres |
|---|---|
| Beheerder | `verstu@speedypacket.nl` |
| Verzender | `sanbak@speedypacket.nl`, `timjan@speedypacket.nl` |
| Ontvanger | `lotmei@speedypacket.nl`, `emmboe@speedypacket.nl` |
| DC-medewerker | `piedij@speedypacket.nl`, `brasmi@speedypacket.nl` |
| DC-coördinator | `annvri@speedypacket.nl` |
| Koerier Utrecht | `keebri@speedypacket.nl` |
| Koerier Zuid-Holland | `fatyil@speedypacket.nl` |

Deze accounts zijn alleen voor lokaal testen.

## Verkeersmeldingen

Eén keer ophalen:

```bash
php artisan traffic:import
```

Automatisch elke 5 minuten (in een eigen terminal laten draaien):

```bash
php artisan schedule:work
```

## Facturatie-API

Elke aanvraag heeft een Bearer-token nodig, met maximaal 60 aanvragen per minuut. Het seeden toont één keer een token. Een nieuw token maak je zo:

```bash
php artisan api-client:create Facturatie
```

| Methode | Adres | Doet |
|---|---|---|
| GET | `/api/v1/facturatie/pakketten` | Afgeleverde pakketten die nog niet zijn uitgelezen |
| POST | `/api/v1/facturatie/pakketten/{pakketnummer}/uitgelezen` | Pakket als uitgelezen melden |
| POST | `/api/v1/facturatie/pakketten/{pakketnummer}/betaald` | Betaling melden; het pakket wordt afgerond |

Antwoorden: `200` gelukt, `401` token ongeldig, `404` onbekend pakket, `409` al uitgelezen of verkeerde status.

## Testen

```bash
php artisan test
vendor/bin/pint --test
```

De tests gebruiken een SQLite-database in het geheugen en raken je MySQL-gegevens niet.

## Waar staat wat

| Map of bestand | Inhoud |
|---|---|
| `app/Services` | De bedrijfslogica, zoals statuswijzigingen, aanmelden en de bezorgronde |
| `app/Http` | Controllers, middleware en validatie |
| `app/Models` | De databasemodellen |
| `database` | Migraties en testdata |
| `resources` | Schermen (Blade), CSS en JavaScript |
| `routes` | `web.php` (schermen), `api.php` (facturatie), `console.php` (planning) |
| `tests/Feature` | De geautomatiseerde tests |
