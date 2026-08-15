# Implementierungsplan: E-Mail-Adressen, Verifizierung und Passwortvergabe per E-Mail

Stand: 15. August 2026
Status: Implementiert, getestet und am 15. August 2026 produktiv ausgerollt

## Umsetzungsstand

- Schema, idempotente Vorwärtsmigrationen, geschützter Admin-Backfill und Migrationsjournal sind implementiert.
- Einladung, E-Mail-Bestätigung, Passwort-Reset, `auth_version`, Cooldowns und World4You-SMTP über PHPMailer sind implementiert.
- Die Benutzerverwaltung vergibt keine Passwörter mehr und kann Einladung, Einladungslink sowie Reset-Mail auslösen.
- Öffentliche Seiten für Einladung, Bestätigung und Reset sind ohne Anmeldung erreichbar; Tokens liegen im URL-Fragment.
- Frontend-Tests, TypeScript, Produktions-Build, PHP-Lint und lokale DB-/Integrationstests sind erfolgreich.
- API-, Betriebs-, Deployment- und Datenbankdokumentation sowie die integrierte Benutzerhilfe beschreiben den produktiven Einladungs-, Bestätigungs- und Reset-Ablauf.
- Nach dem Sicherheitsreview wurde `mail.remote.example.php` auf reine Platzhalter reduziert. Reale `.local.php`-/`.remote.php`-Dateien sind aus `dist/` ausgeschlossen; der Build prüft diese Invariante. Das SMTP-Passwort wurde rotiert und die produktive Konfiguration separat mit Rechten `600` ersetzt.
- Der Versand mit dem rotierten World4You-Passwort wurde anschließend produktiv per SMTP-Testmail an die Admin-Adresse bestätigt.
- Token-Cooldown und Token-Zeitstempel verwenden durchgehend `UTC_TIMESTAMP()`. Temporäre Recovery-Fehler behalten den Token im Seitenzustand und erlauben eine Wiederholung; Adminantworten unterscheiden `cooldown` von `failed`.
- Der produktive Rollout ist abgeschlossen: Vorher-Snapshot, zweistufige SSH-Migration, Admin-Backfill auf die geschützte Betreiberadresse, Deployment, öffentliche HTTP-Smoke-Tests und World4You-SMTP-Test waren erfolgreich.
- Folge-Deployments sind abgesichert: Das Build-Paket enthält DDL, Verifikation und Migrationen; der Schema-Status prüft die tatsächliche Struktur, und `src/scripts/deploy-world4you.ps1` bricht vor dem Upload ab, wenn das E-Mail-Schema nicht vollständig ist.
- Der Backfill hat die Admin-Adresse als bestätigt markiert und das vorhandene Passwort nicht verändert. Die einmalige Importdatei wurde lokal und auf dem Server entfernt.
- Der vollständige authentifizierte UI-Ablauf bleibt als Bedienungs-Abnahme mit dem bestehenden Admin-Passwort vorgesehen; die zugrunde liegenden Einladungs-, Bestätigungs-, Reset- und Session-Abläufe sind automatisiert abgedeckt.

## 1. Ziel und festgelegtes Verhalten

- Jeder Benutzer erhält eine eindeutige E-Mail-Adresse.
- **Passwörter werden ausschließlich über E-Mail-Links gesetzt.** Der Admin vergibt keine Passwörter mehr — weder bei der Neuanlage noch nachträglich. Das Passwortfeld verschwindet aus der Benutzerverwaltung, und `PATCH /api/v1/users/{id}` nimmt kein `password` mehr entgegen.
- Die Neuanlage erzeugt ein Konto **ohne Passwort** und versendet eine Einladung. Erst über den Link darin setzt der Benutzer sein Passwort; mit demselben Vorgang gilt seine Adresse als bestätigt. Ein Konto ohne Passwort kann sich nicht anmelden.
- Als Rückfallweg kann der Admin den Einladungslink stattdessen **anzeigen und kopieren**, um ihn persönlich zu übergeben. Gleiche Token-Mechanik, gleiche Frist, gleiche Einmalverwendung — nur ein anderer Übertragungsweg. Damit funktioniert die Neuanlage auch bei gestörtem SMTP oder wenn der Admin direkt neben dem neuen Benutzer sitzt, ohne dass der Admin ein Passwort vergibt. Für **Passwort-Resets bestehender Konten gibt es diesen Weg bewusst nicht** (siehe 4.5).
- Voraussetzung des gesamten Konzepts: Jeder Benutzer hat eine **persönliche** E-Mail-Adresse. Sammelpostfächer sind ausgeschlossen — bei einer geteilten Adresse wäre jeder Mitleser in der Lage, ein fremdes Konto zu übernehmen, und der Reset-Link verlöre seine Funktion als Identitätsnachweis.
- Die Anmeldung selbst bleibt unverändert bei Benutzername und Passwort.
- `aktiv`, `email_verified_at` und „Passwort gesetzt“ sind drei getrennte Zustände. Ein bestätigtes Konto kann weiterhin administrativ deaktiviert werden.
- Ändert ein Admin die E-Mail-Adresse, wird die Bestätigung zurückgesetzt, alle offenen Tokens werden ungültig und eine neue Bestätigungs-E-Mail geht heraus. Ein bereits gesetztes Passwort bleibt dabei erhalten.
- Die Login-Seite erhält „Passwort vergessen?“ **und** „Bestätigungs-E-Mail erneut senden“. Beide Anforderungen antworten unabhängig davon, ob ein Konto existiert, immer gleich.
- Ein erfolgreicher Passwort-Reset meldet bestehende Sitzungen des Benutzers ab.
- Die eigene Passwortänderung im angemeldeten Zustand (`POST /api/v1/auth/password` mit altem Passwort, `ChangePasswordDialog`) bleibt bestehen. Obsolet ist nur das Setzen *fremder* Passwörter durch den Admin.
- Das CLI-Bootstrap `api/bin/create-admin.php` behält seine Passwortvergabe über Umgebungsvariablen. Es läuft, bevor ein Konto und womöglich bevor SMTP existiert; ohne diese Ausnahme gäbe es keinen Weg in eine frische Installation.
- Der derzeit einzige Bestandsbenutzer `admin` erhält seine E-Mail-Adresse beim einmaligen Backfill. Die Adresse wird dabei als bestätigt markiert und das vorhandene Passwort bleibt gültig, damit sich der einzige Administrator nach dem Rollout weiterhin anmelden kann.
- In der Benutzerverwaltung kann ein Admin für jedes Konto die Einladung bzw. Bestätigung erneut senden und eine Passwort-Reset-E-Mail auslösen. Ein bestehendes Passwort wird dabei weder angezeigt noch verändert; geändert wird es erst, wenn der Empfänger den zeitlich begrenzten Link einlöst.

## 2. Betroffene bestehende Komponenten

- Datenmodell: `src/database/v2/01_ddl.sql`, neu `src/database/v2/migrations/`
- Benutzerzugriff: `src/api/src/BenutzerRepository.php`
- Anmeldung/Sitzung: `src/api/src/auth.php`
- Validierung: `src/api/src/validation.php`
- Benutzer-API: `src/api/v1/users/index.php`
- Auth-API: `src/api/v1/auth/index.php`
- Bootstrap-Admin: `src/api/bin/create-admin.php`
- Admin-Oberfläche: `src/client/src/app/pages/AdminPage.tsx`, `src/client/src/app/pages/admin/{UserDialog,UserList,userFormUtils}.tsx|ts`
- Login und Routing: `src/client/src/app/pages/LoginPage.tsx`, `src/client/src/app/routes.tsx`
- API-Typen/-Schemas: `src/client/src/app/api/{users,types,schemas}.ts`
- Integrationstests: `src/api/tests/integration/{benutzer,testumgebung}.php`
- Build/Deployment: `src/scripts/build.mjs`, `.gitignore`, `src/docs/development/deployment.md`

## 3. Datenbankentwurf

### 3.1 Erweiterung von `benutzer`

Bisher (`src/database/v2/01_ddl.sql:123-136`): `passwort_hash VARCHAR(255) NOT NULL`, Unique nur auf `benutzername`.

| Spalte | Typ | Zweck |
|---|---|---|
| `email` | `VARCHAR(254)` | normalisierte Adresse (`trim`, Kleinbuchstaben), nach dem Backfill `NOT NULL` |
| `email_verified_at` | `DATETIME NULL` | Zeitpunkt der erfolgreichen Bestätigung |
| `auth_version` | `INT UNSIGNED NOT NULL DEFAULT 1` | macht bestehende Sessions nach Passwortwechsel ungültig |

Geändert wird zusätzlich:

- `passwort_hash` wird auf `NULL` gelockert. `NULL` heißt eindeutig „eingeladen, aber noch kein Passwort gesetzt“. Der Alternativweg, `NOT NULL` zu belassen und einen unbrauchbaren Platzhalter-Hash einzutragen, verschleiert genau den Zustand, den Oberfläche und Login unterscheiden müssen.
- Eindeutiger Schlüssel `uq_benutzer_email (email)`. Die bestehende Kollation `utf8mb4_unicode_ci` vergleicht ohne Rücksicht auf Groß-/Kleinschreibung. `VARCHAR(254)` in `utf8mb4` belegt 1016 Byte und bleibt damit unter dem InnoDB-Limit von 3072 Byte für `DYNAMIC`-Zeilen.
- Beim Soft-Delete wird die Adresse anonymisiert: `email = CONCAT('geloescht+', id, '@invalid')`, `email_verified_at = NULL`. Damit bleibt der Unique-Schutz gegen eine Kontoübernahme über eine wiederverwendete Adresse bestehen, ohne dass die echte Adresse dauerhaft blockiert ist. Das ist nötig, weil `anlegen()` (`BenutzerRepository.php:83-118`) soft-gelöschte Konten ausschließlich über den *Benutzernamen* wiederbelebt — ohne Anonymisierung gäbe es für eine einmal gelöschte Adresse keinen Weg zurück über die Oberfläche.
- Bei Wiederbelebung eines soft-gelöschten Benutzernamens werden E-Mail, Rolle und Verifizierungszustand gemeinsam neu gesetzt, `passwort_hash` wird auf `NULL` zurückgesetzt und `auth_version` erhöht. Das wiederbelebte Konto ist damit ein eingeladenes Konto, kein Konto mit dem alten Passwort des Vorgängers.

### 3.2 Neue Tabelle `benutzer_token`

| Spalte | Typ | Zweck |
|---|---|---|
| `id` | `BIGINT UNSIGNED AUTO_INCREMENT` | Primärschlüssel |
| `benutzer_id` | `BIGINT UNSIGNED NOT NULL` | FK auf `benutzer(id)` mit `ON DELETE CASCADE` |
| `zweck` | `ENUM('initial_password','email_verification','password_reset') NOT NULL` | strikt getrennte Token-Arten |
| `token_hash` | `BINARY(32) NOT NULL` | SHA-256 des Tokens; der Klartext wird nie gespeichert |
| `expires_at` | `DATETIME NOT NULL` | Ablauf, siehe unten |
| `used_at` | `DATETIME NULL` | Einmalverwendung und Audit ohne Tokeninhalt |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` | Erstellzeit |

Indizes: eindeutig auf `token_hash`, zusätzlich `(benutzer_id, zweck, used_at, expires_at)`.

Drei Zwecke statt zwei, weil die drei Vorgänge unterschiedliche Wirkung haben und der Server sie nicht raten soll:

| Zweck | Wirkung beim Einlösen | Gültigkeit |
|---|---|---|
| `initial_password` | setzt Passwort **und** `email_verified_at` | 7 Tage |
| `email_verification` | setzt nur `email_verified_at` | 24 Stunden |
| `password_reset` | setzt nur das Passwort | 30 Minuten |

`initial_password` bekommt bewusst eine lange Frist: Empfänger sind ehrenamtliche Mitarbeiter, und eine Einladung, die über ein Wochenende verfällt, erzeugt nur Rückfragen. `password_reset` bleibt kurz, weil dort ein bestehendes Konto übernommen werden könnte. Jeder Link zeigt auf seine eigene Frontend-Seite, sodass die Oberfläche ohne Rückfrage an den Server weiß, ob sie ein Passwortformular zeigen muss — und der Server trotzdem strikt prüft, dass der eingelöste Token genau den erwarteten Zweck hat.

Token werden mit `random_bytes(32)` erzeugt und URL-sicher Base64-kodiert. Beim Erstellen eines neuen Tokens werden ältere offene Tokens desselben Benutzers und Zwecks ungültig gemacht. Eingelöst wird in einer Transaktion mit `SELECT ... FOR UPDATE`, Ablauf- und Zweckprüfung und binärem Hashvergleich.

### 3.3 Vorwärtsmigration statt Neuaufbau

Migrationen liegen laut Projektkonvention unter `src/database/v2/migrations/` (`01_ddl.sql:48`, `src/docs/database/Data_Migration.md:868`). Das Verzeichnis existiert noch nicht und wird angelegt.

1. `src/database/v2/migrations/20260815_01_email_auth_expand.sql`
   - `email`, `email_verified_at`, `auth_version` nullable ergänzen;
   - `passwort_hash` auf `NULL` lockern;
   - `benutzer_token` anlegen;
   - noch keine Login-Sperre aktivieren.
2. `src/database/v2/migrations/20260815_02_email_auth_enforce.sql`
   - Vorbedingungen prüfen: kein Benutzer ohne E-Mail, keine doppelten E-Mails;
   - `email` auf `NOT NULL` setzen und `uq_benutzer_email` anlegen.

Beide Skripte sind idempotent (Spalten- und Indexprüfung über `information_schema` vor jedem `ALTER`). Parallel wird `src/database/v2/01_ddl.sql` auf den Endzustand gebracht, damit Neuinstallationen sofort das fertige Schema erhalten. Das vorhandene `01_ddl.sql` darf auf Produktion nicht erneut laufen, weil es mit `DROP TABLE` beginnt.

## 4. Serverseitige Implementierung

### 4.1 E-Mail-Validierung und Repository

- `validation.php` erhält eine zentrale E-Mail-Validierung: Pflichtfeld, höchstens 254 Zeichen, `filter_var(..., FILTER_VALIDATE_EMAIL)`, Normalisierung auf `trim` und Kleinbuchstaben.
- `museum_password_validation_error()` (`validation.php:14-27`) bleibt inhaltlich bei acht Zeichen mit Buchstabe und Ziffer, misst die Mindestlänge aber künftig mit `museum_utf8_length()` statt `strlen()`. Heute zählt die Funktion Bytes, wodurch ein Passwort mit Umlauten die Grenze früher reißt als eines aus ASCII — das ist eine unbeabsichtigte Abschwächung und weicht von `passwordPolicyError()` im Client ab, der Zeichen zählt. Wird die Policy darüber hinaus verschärft, muss das gemeinsam für Bootstrap, Selbstbedienungsänderung, Einladung und Reset geschehen.
- `BenutzerRepository` liefert in allen Admin-Antworten zusätzlich `email`, `email_verified` und `password_set`.
- `anlegen()` nimmt die E-Mail entgegen und legt das Konto ohne `passwort_hash` an. Ein Passwortargument entfällt.
- `aktualisieren()` akzeptiert `email`, aber kein `password_hash` mehr aus der Admin-API. Der Verletzungsfall von `uq_benutzer_email` wird als `409 duplicate_email` abgebildet.
- Neu: `passwortSetzen(int $id, string $hash)` für den Token-Service, das gleichzeitig `auth_version` erhöht.
- `anmeldedaten()` liefert nur Konten, die aktiv, nicht gelöscht, bestätigt **und** mit gesetztem Passwort versehen sind. Die öffentliche Login-Antwort bleibt in allen Fällen `invalid_credentials`, damit kein Kontostatus verraten wird.
- `softLoeschen()` anonymisiert zusätzlich die Adresse (siehe 3.1) und erhöht `auth_version`.

### 4.2 Sitzungsversion

Die Session speichert `auth_version`; `museum_require_login()` (`auth.php:71-94`) vergleicht sie bei jedem geschützten Request mit der Datenbank. Erhöht wird sie bei Passwortänderung, Passwort-Reset, Ersteinrichtung, Deaktivierung und Löschung.

Zwei Punkte, die der Umsetzung sonst dem Zufall überlassen bleiben:

- **Bestandssessions.** Zum Zeitpunkt des Deployments offene Sessions enthalten keine `auth_version`. Ein fehlender Wert wird als gültig behandelt und beim nächsten geschützten Request aus der Datenbank nachgetragen. Ein stiller Zwangs-Logout aller Benutzer wäre die andere zulässige Variante, ist hier aber unnötig: die Version schützt vor gestohlenen Sitzungen nach einem Reset, nicht vor der Migration selbst.
- **`aktiverNachId()` prüft `email_verified_at` bewusst nicht.** Die Funktion läuft bei *jedem* geschützten Request (`auth.php:78`). Würde sie den Bestätigungszustand mitprüfen, flöge ein gerade arbeitender Benutzer mitten in der Erfassung mit 401 heraus, sobald ein Admin seine Adresse ändert. Die Sperre unbestätigter Konten gehört an den Login (`anmeldedaten()`), die Ungültigkeit nach einem Passwortwechsel erledigt `auth_version`.

### 4.3 Token-Service

Neue Klasse `src/api/src/BenutzerTokenService.php` mit:

- Token je Zweck erzeugen und ältere offene Tokens desselben Zwecks widerrufen;
- nur den SHA-256-Hash speichern, den Klartext ausschließlich an den Mailversand geben;
- Token atomar prüfen und verbrauchen, inklusive Zweck- und Ablaufprüfung;
- bei `initial_password` und `password_reset` die Passwort-Policy anwenden, den Hash setzen und `auth_version` erhöhen;
- bei `initial_password` und `email_verification` `email_verified_at = CURRENT_TIMESTAMP` setzen;
- abgelaufene und verbrauchte Tokens aufräumen — zunächst opportunistisch mit begrenztem `DELETE`, später im Nachtlauf (`api/bin/nachtlauf.php`).

### 4.4 SMTP-Versand

Für SMTP wird PHPMailer über Composer verwendet; eine eigene SMTP-Implementierung wird vermieden. Das Projekt hat bisher **kein** Composer-Setup — `src/api/composer.json` und `composer.lock` entstehen neu.

Ergänzungen:

- `src/api/src/Mailer.php` als schmale anwendungsinterne Schnittstelle, damit Tests einen Fake-Mailer einsetzen können;
- Text- und HTML-Vorlagen für Einladung, Bestätigung und Passwort-Reset, jeweils ohne Passwort und ohne personenbezogene Daten in Betreff oder Logs;
- korrekte UTF-8-Header, feste Absenderadresse, optional Reply-To;
- SMTP-Timeout und aussagekräftiges, aber geheimnisfreies Fehlerlogging.

Produktive Konfiguration in `src/config/mail.remote.php` (nicht versioniert), Vorlage in `src/config/mail.remote.example.php`:

```php
return [
    'host' => 'smtp.world4you.com',
    'port' => 587,
    'encryption' => 'starttls',
    'username' => 'vollstaendige-adresse@eigene-domain.at',
    'password' => 'provider-passwort',
    'from_email' => 'vollstaendige-adresse@eigene-domain.at',
    'from_name' => 'Museum-Archiv',
    'app_url' => 'https://<domain>/archiv',
];
```

World4You nennt aktuell `smtp.world4you.com`, Port `587`, `STARTTLS`; der Benutzername ist die vollständige E-Mail-Adresse. Quelle: <https://faq.world4you.com/de/articles/4616-welche-ports-und-mailserver-muss-ich-beim-einrichten-angeben>.

`.gitignore` listet Provider-Zugangsdaten heute einzeln auf (`db.remote.php`, `webdav.remote.php`, `storage.profile.php`). Ergänzt werden exakt `src/config/mail.remote.php` und `src/api/vendor/`. Passwort und Roh-Tokens dürfen weder im Repository noch in Kommandozeilen, API-Antworten oder Logs erscheinen. Lokal genügt der Fake-Mailer oder Mailpit; Integrationstests senden nie an World4You.

**Build:** `src/scripts/build.mjs:24-26` kopiert `src/api` vollständig nach `dist/api` und schließt nur `tests` aus. Ein lokal mit `composer install --no-dev --optimize-autoloader` erzeugtes `src/api/vendor/` landet damit ohne weitere Änderung im Paket. Genau so wird es gemacht — auf dem Webspace wird kein Composer ausgeführt. Der Build-Schritt prüft lediglich, dass `vendor/autoload.php` existiert, und bricht sonst mit einer verständlichen Meldung ab.

Vor dem Produktiv-Rollout wird über SSH mit `php82` geprüft, dass OpenSSL aktiv ist und eine TLS-Verbindung zu Port 587 aufgebaut werden kann.

### 4.5 API-Verträge

Admin-Endpunkte (`/api/v1/users`, Adminrolle und CSRF wie bisher):

- `POST /users`: `email` wird Pflichtfeld, `password` entfällt vollständig. Nach dem Commit wird ein `initial_password`-Token erzeugt und die Einladung versendet. Die Antwort enthält den Benutzer sowie `invitation_email_sent: boolean`.
- `PATCH /users/{id}`: `email` darf geändert werden, `password` wird **nicht mehr akzeptiert** und mit `validation_error` abgewiesen. Bei echter Adressänderung wird die Bestätigung zurückgesetzt, offene Tokens werden widerrufen und eine neue E-Mail versendet — ein `email_verification`-Token, wenn bereits ein Passwort gesetzt ist, sonst erneut `initial_password`.
- `POST /users/{id}/invitation` mit `{"deliver": "mail" | "link"}` (Default `mail`): Einladung bzw. Bestätigung erneut ausstellen. Der Token-Zweck ergibt sich aus dem Kontozustand; bei bereits bestätigter Adresse mit gesetztem Passwort passiert nichts und es entsteht kein neues Token.
  - `deliver=mail` versendet die E-Mail und antwortet mit `{"email_sent": true}`.
  - `deliver=link` versendet **keine** E-Mail und antwortet mit `{"invitation_url": "…"}`. Das ist die einzige Stelle im System, an der ein Token im Klartext eine API-Antwort verlässt.
- `POST /users/{id}/password-reset-email`: Reset-Token erzeugen und Reset-Mail an die hinterlegte Adresse senden. Auch für das eigene Admin-Konto zulässig; das aktuelle Passwort bleibt bis zum Einlösen unverändert. **Dieser Endpunkt gibt niemals einen Link zurück** — sonst könnte ein Admin jedes bestehende Konto übernehmen, ohne dass dessen Besitzer etwas davon bemerkt. Bei der Einladung besteht dieses Risiko nicht, weil das Konto noch nie benutzt wurde.

Kann ein Benutzer sein Passwort nicht zurücksetzen, weil sein Postfach nicht mehr erreichbar ist, ändert der Admin die hinterlegte Adresse. Das löst eine Bestätigungs-E-Mail an die neue Adresse aus, und der Benutzer nutzt danach selbst „Passwort vergessen“. Der Admin bekommt dabei zu keinem Zeitpunkt einen Reset-Link zu Gesicht.

Die Neuanlage (`POST /users`) versendet immer eine E-Mail und gibt keinen Link zurück. Wird er gebraucht, holt ihn der Admin über `POST /users/{id}/invitation` mit `deliver=link` — so gibt es genau einen Codepfad, an dem ein Klartext-Token ausgeliefert wird, und genau einen, der dafür protokolliert werden muss.

Öffentliche Auth-Endpunkte (`/api/v1/auth`):

- `POST /email-verification/request` mit E-Mail oder Benutzername: immer `202`, auch bei unbekanntem, bestätigtem, inaktivem oder gelöschtem Konto.
- `POST /email-verification/confirm` mit `token`: `204`.
- `POST /initial-password/confirm` mit `token` und `new_password`: `204`. Setzt Passwort und Bestätigung gemeinsam.
- `POST /password-reset/request` mit E-Mail: immer `202`.
- `POST /password-reset/confirm` mit `token` und `new_password`: `204`; alte Sessions sind danach über `auth_version` ungültig.

Ungültige, verbrauchte, abgelaufene und zweckfremde Tokens ergeben in allen `confirm`-Endpunkten denselben neutralen Fehler.

**CSRF:** Die öffentlichen Endpunkte prüfen **kein** CSRF-Token — genauso wie der bestehende Login (`v1/auth/index.php:36-68`), der bewusst darauf verzichtet. Der Grund: `museum_csrf_verify()` prüft gegen die PHP-Session (`csrf.php:36ff`), und für einen abgemeldeten Besucher müsste dafür erst eine Session angelegt werden. Der Client stört sich nicht daran, weil `apiFetch` das Token ohnehin automatisch mitschickt (`src/client/src/lib/api.ts:96-99`) und ein zusätzlicher Header serverseitig einfach ignoriert wird. Missbrauchsschutz leisten hier Rate-Limit und Cooldown, nicht CSRF. Die Admin-Endpunkte verlangen CSRF unverändert.

### 4.6 Missbrauchsschutz

`museum_apply_rate_limit()` (`src/api/src/http.php:92-105`) ist **wirkungslos, solange `MUSEUM_RATE_LIMIT_PER_MINUTE` nicht gesetzt ist**. Die Variable steht heute weder in `.env` noch in `.env.example` oder `docker-compose.yml`, sondern nur in `src/docs/api/api.md:30`. Produktiv greift die Bremse damit derzeit nirgends außer beim Login, der in `v1/auth/index.php:37` feste Werte übergibt.

Konsequenz für diesen Plan:

- Alle neuen Mail-auslösenden Endpunkte übergeben **explizite Grenzwerte** statt sich auf die Umgebungsvariable zu verlassen, etwa `museum_apply_rate_limit('auth_mail', 5, 600)`.
- Zusätzlich greift ein konto- bzw. adressbezogener Cooldown in der Datenbank: höchstens eine E-Mail je Konto und Zweck alle zehn Minuten, abgeleitet aus `created_at` des jüngsten Tokens. Das IP-Limit allein hilft nicht gegen verteilte Anfragen gegen dieselbe Adresse.
- `MUSEUM_RATE_LIMIT_PER_MINUTE` wird im Zuge des Rollouts produktiv gesetzt und in `src/docs/development/ENVIRONMENT.md` als empfohlen statt optional geführt.
- Beide administrativen Versandaktionen nutzen denselben kontobezogenen Cooldown und werden mit `actor_id`, `user_id`, Ereignistyp und Ergebnis protokolliert — ohne Adresse und ohne Roh-Token.
- Der Cooldown begrenzt den **Versand**, nicht die Ausstellung eines Links. `deliver=link` muss ein neues Token erzeugen, weil vom vorherigen nur der Hash existiert und der Klartext nicht rekonstruierbar ist. Ein Admin, der gerade eine Einladung gemailt hat und danach den Link braucht, darf daran nicht scheitern. Diese Aktion ist ohnehin adminpflichtig und CSRF-geschützt; sie bekommt ein eigenes, moderates IP-Limit.
- Die Link-Ausgabe wird als eigenes Ereignis `invitation_link_revealed` mit `actor_id` und `user_id` protokolliert — ohne Token. Wer einen Einladungslink außerhalb des Postfachs erhalten hat, soll später nachvollziehbar sein.

Der Cooldown darf die neutrale Antwort nicht verraten: Ein überschrittener Cooldown liefert weiterhin `202`, es wird lediglich keine E-Mail versendet.

Bei der Admin-Neuanlage wird das Konto auch dann gespeichert, wenn SMTP danach fehlschlägt. Die Oberfläche zeigt den fehlgeschlagenen Versand an und bietet „Einladung erneut senden“. Ein fehlgeschlagener administrativer Reset-Versand verändert weder Passwort noch Sessions. Ein SMTP-Ausfall erzeugt damit weder inkonsistente Konten noch Anreiz zu POST-Wiederholungen.

## 5. Frontend

### 5.1 Benutzerverwaltung

- `UserDialog` verliert das Passwortfeld samt Stärkeanzeige (`UserDialog.tsx:55-83`). In `AdminPage.tsx` entfallen `password` aus Schema, `defaultValues`, `form.reset`, `useWatch` und den beiden Mutations-Payloads (`AdminPage.tsx:26,54,59,83,86-101,113,120,173,209`).
- `passwordPolicyError()` und `getPasswordStrength()` in `admin/userFormUtils.ts` bleiben, wandern aber zu den öffentlichen Passwortseiten und zum `ChangePasswordDialog`. Der bestehende Test `src/client/src/__tests__/userFormUtils.test.ts` bleibt gültig.
- Neues Pflichtfeld `email` mit `autoComplete="email"` in Anlage und Bearbeitung.
- Liste und Detailansicht zeigen die Adresse sowie einen Statuschip: „Einladung offen“ (kein Passwort), „Bestätigung ausständig“ (Passwort gesetzt, Adresse unbestätigt) oder „Aktiv“.
- Aktionsmenü je Benutzer: „Einladung erneut senden“ (deaktiviert mit Erklärung, sobald Adresse bestätigt und Passwort gesetzt ist), „Einladungslink anzeigen“ und „Passwort-Reset per E-Mail senden“ mit vorheriger Bestätigung inklusive Empfängeradresse. Erfolg und SMTP-Fehler erscheinen als Toast.
- „Einladungslink anzeigen“ öffnet einen Dialog mit dem Link, einem Kopieren-Knopf, der Gültigkeitsdauer und dem deutlichen Hinweis, den Link wie ein Passwort zu behandeln und nur persönlich zu übergeben. Der Link wird nur dieses eine Mal angezeigt; nach dem Schließen ist er über die Oberfläche nicht mehr abrufbar, weil serverseitig nur der Hash existiert. Ein erneuter Aufruf stellt einen neuen Link aus und entwertet den vorherigen — das steht auch so im Dialog.
- Bei fehlgeschlagenem Mailversand nach der Neuanlage weist die Oberfläche direkt auf diesen Weg hin, statt den Admin mit einem Konto ohne Zugang stehen zu lassen.
- Die Reset-Aktion steht auch für das eigene Konto zur Verfügung; Passwort und laufende Sitzungen bleiben bis zum Einlösen unberührt.
- Bei Adressänderung deutlich darauf hinweisen, dass bis zur erneuten Bestätigung kein Login möglich ist.
- `User`-Typ (`types.ts:149-155`) und `UserSchema` (`schemas.ts:27-35`) um `email`, `email_verified` und `password_set` erweitern; `createUser`/`updateUser` in `api/users.ts` ohne `password`, dafür mit `email`. `duplicate_email` verständlich abbilden.

### 5.2 Öffentlicher Ablauf

Neue Seiten und Routen:

- `/passwort-setzen` — Einlösen von `initial_password`, Passwortformular
- `/passwort-vergessen` — Anforderung
- `/passwort-zuruecksetzen` — Einlösen von `password_reset`, Passwortformular
- `/email-bestaetigen` — Einlösen von `email_verification`

**Diese Routen müssen außerhalb von `RequireAuth` liegen.** In `routes.tsx:299` steht die Catch-all-Route `*` innerhalb des geschützten Baums; eine dort angelegte Seite würde den Empfänger eines Einladungslinks auf den Login werfen. Die neuen Seiten gehören in den `<Layout />`-Zweig neben `/login` und `/hilfe` (`routes.tsx:207-217`).

Weiteres:

- Die Login-Seite bekommt „Passwort vergessen?“ und, gut sichtbar, „Konto noch nicht bestätigt? Bestätigungs-E-Mail erneut senden“. Ohne diesen zweiten Einstieg sitzt jeder fest, dessen Einladung im Spam gelandet ist — die neutrale Fehlermeldung `invalid_credentials` weist ihn nicht darauf hin, und er bräuchte jedes Mal einen Admin.
- Anforderungsseiten antworten immer neutral: „Falls ein passendes Konto existiert, wurde eine E-Mail versendet.“
- E-Mail-Links transportieren das Token im URL-Fragment, z. B. `/passwort-setzen#token=…`. Fragmente erreichen weder Apache noch dessen Zugriffslogs. Die Anwendung nutzt `BrowserRouter` (`src/client/src/main.tsx:42`), der Hash ist also frei verfügbar. Die Seite liest das Token einmal, entfernt es sofort per `history.replaceState` aus der sichtbaren URL und sendet es per POST an die API.
- Passwortseiten verwenden dieselbe Policy und Stärkeanzeige wie der `ChangePasswordDialog`.
- Erfolg, Ablauf und ungültiges Token erhalten getrennte, verständliche Ansichten ohne technische Details. Bei abgelaufenem Token führt ein Link direkt zur passenden Neuanforderung.

## 6. Tests und Dokumentation

### Backend- und DB-Tests

- E-Mail ist Pflichtfeld, wird normalisiert und ist eindeutig; gleiche Adresse in anderer Schreibweise wird abgewiesen.
- Neu angelegtes Konto hat kein Passwort und kann sich nicht anmelden; nach Einlösen des `initial_password`-Tokens schon.
- `POST /users` mit `password` und `PATCH /users/{id}` mit `password` werden abgewiesen.
- Abgelaufene, falsche, verbrauchte und durch Neuanforderung widerrufene Tokens funktionieren nicht.
- Jeder Token-Zweck lässt sich ausschließlich am zugehörigen Endpunkt einlösen.
- Passwort-Reset akzeptiert nur Passwörter nach Policy, ändert den Hash und invalidiert alte Sessions über `auth_version`.
- Eine Session ohne gespeicherte `auth_version` bleibt gültig und wird nachgetragen.
- Adressänderung durch den Admin wirft eine laufende Sitzung des Benutzers **nicht** hinaus.
- Anforderungs-Endpunkte antworten für bekannte und unbekannte Adressen identisch, auch bei aktivem Cooldown.
- Soft-Delete anonymisiert die Adresse; danach lässt sich ein neues Konto mit derselben Adresse anlegen.
- Wiederbelebung eines soft-gelöschten Benutzernamens erzeugt ein Konto ohne Passwort.
- Admin kann Einladung und Reset-Mail auslösen, auch für das eigene Konto; vor dem Einlösen bleiben Passwort und Sessions gültig.
- `deliver=link` liefert einen einlösbaren Link, versendet keine E-Mail und entwertet ein zuvor ausgestelltes Token desselben Zwecks.
- `deliver=link` funktioniert auch unmittelbar nach einem Versand, also bei aktivem Cooldown.
- Der Reset-Endpunkt gibt unter keiner Parameterkombination einen Link zurück.
- Die Link-Aktion ist Nicht-Admins verwehrt und protokolliert `invitation_link_revealed` ohne Token.
- SMTP-Fehler werden mit dem Fake-Mailer getestet, ohne Token oder Passwort im Log.
- Migrationsskripte laufen auf einer v2-Testdatenbank zweimal durch und bleiben idempotent.

Zur Testinfrastruktur: `tests/integration/benutzer.php` arbeitet direkt gegen Repository und Session innerhalb einer Transaktion gegen `museum_v2` — dorthin gehören Repository- und Token-Service-Tests. Die neuen HTTP-Endpunkte werden im Stil von `tests/integration/exponat_http.php` geprüft. `museum_test_bremse_zuruecksetzen()` (`tests/integration/testumgebung.php:26`) muss um die neuen Rate-Limit-Scopes erweitert werden, sonst kippen Testläufe abhängig von der Maschinengeschwindigkeit in 429.

### Frontend-Tests

- `UserDialog`, `UserList`, Aktionsmenü und Bestätigungsdialoge; insbesondere, dass kein Passwortfeld mehr existiert und die Payloads keines mehr enthalten.
- Der Dialog „Einladungslink anzeigen“ zeigt den Link, kopiert ihn und weist auf Einmaligkeit und Frist hin; beim Reset gibt es diese Aktion nicht.
- API-Schemas und Formularvalidierung für `email`.
- Seiten für Passwort setzen, Passwort vergessen, Reset und Bestätigung mit gültigen und fehlerhaften API-Antworten.
- Token wird nach dem Einlesen aus der sichtbaren URL entfernt.
- Öffentliche Routen sind ohne Anmeldung erreichbar.
- Bestehende Login-, Benutzer- und Passwortänderungstests als Regression.

### Dokumentation

- `src/docs/api/api.md`, `api-contract.md` und `csrf-protection.md` aktualisieren — einschließlich der Feststellung, welche Endpunkte bewusst ohne CSRF auskommen.
- `src/docs/development/ENVIRONMENT.md` um Mail-Variablen und den empfohlenen Rate-Limit-Wert ergänzen.
- `src/docs/development/deployment.md` um Composer-Build, `vendor/`-Deployment, Mail-Konfiguration, World4You-SMTP-Test, Migration und Rollback ergänzen.
- Hilfeseite der Anwendung um Einladung, Bestätigung und Passwort-Reset ergänzen. Der Hinweis „Passwörter vergibt der Admin“ muss dort verschwinden, falls vorhanden. Für Admins beschreiben, wann der kopierbare Einladungslink der richtige Weg ist und wie er zu behandeln ist.

## 7. Produktionsmigration über den vorhandenen SSH-Zugang

Die bestehende World4You-Verbindung aus `src/scripts/run-world4you-maintenance.ps1:9-16,46` wird wiederverwendet: Host `www48.world4you.com`, Benutzer `meuse24`, Port `22`, Schlüssel `%USERPROFILE%\.ssh\museum_world4you_rsa`, Cipher `aes256-ctr`, MAC `hmac-sha2-256`, Remote-App `/home/.sites/128/site639/web/archiv`, PHP `php82`. Geheimnisse werden nicht in neue Skripte kopiert.

1. Vollständigen, verifizierten Snapshot mit der vorhandenen SSH-Funktion erstellen und lokal herunterladen.
2. Read-only-Vorprüfung per SSH: PHP und OpenSSL, DB-Verbindung, aktuelles Schema, exakt den erwarteten Bestandsbenutzer `admin` samt ID sowie SMTP-Erreichbarkeit auf Port 587.
3. Idempotenten CLI-Migrationsrunner `api/bin/migrate-email-auth.php` bereitstellen. Er liest die vorhandene `config/db.remote.php`; DB-Passwörter erscheinen weder in der Prozessliste noch in der Shell-History. Wie die übrigen Wartungsskripte verweigert er den Dienst außerhalb von `PHP_SAPI === 'cli'`.
4. Expansion-Migration ausführen:

   ```powershell
   ssh -p 22 -i "$env:USERPROFILE\.ssh\museum_world4you_rsa" -c aes256-ctr `
     -o MACs=hmac-sha2-256 meuse24@www48.world4you.com `
     "cd /home/.sites/128/site639/web/archiv && php82 api/bin/migrate-email-auth.php --apply=20260815_01_email_auth_expand"
   ```

5. Die Adresse des Bestandsbenutzers `admin` außerhalb des Repositories in einer geschützten Datei erfassen und per einmaligem CLI-Backfill importieren. Das Tool prüft, dass genau dieser Benutzer aktualisiert wird, liest die Adresse nicht aus dem Kommandoargument und setzt `email_verified_at = CURRENT_TIMESTAMP`. Das vorhandene Passwort bleibt unangetastet. Danach entfernt der Betreiber die Importdatei.
6. Prüflauf muss `missing_email = 0`, `duplicate_email = 0` und valide Formate melden.
7. Enforcement-Migration ausführen, anschließend das neue Paket samt `vendor/` deployen. `config/` wird wie bisher nicht überschrieben; `mail.remote.php` wird separat mit restriktiven Rechten angelegt.
8. Smoke-Test: Login des migrierten `admin`, SMTP-Testmail an dessen kontrollierte Adresse, Neuanlage eines Testbenutzers, Einladung erneut senden, Passwort über den Link setzen, Login damit, Reset-Mail auslösen, Reset einlösen, Ungültigkeit des verbrauchten Tokens, Abmeldung einer vor dem Reset geöffneten Sitzung, Prüfung der öffentlichen Routen ohne Anmeldung. Zusätzlich einmal der Rückfallweg: Einladungslink anzeigen, kopieren, in einem frischen Browserprofil einlösen. Der Testbenutzer wird danach gelöscht; die Prüfung schließt ein, dass seine Adresse anschließend wieder vergeben werden kann.
9. Logs auf Mailfehler, Rate-Limits und unerwartete Tokens prüfen, danach erneuten Snapshot anlegen.

Vor jeder schreibenden SSH-Aktion zeigt der Runner Zielhost, Datenbankname, Migration und geplante Änderungen mit `--status`/`--plan`. `--apply` ist explizit erforderlich. Ein Schema-Journal verhindert doppelte Anwendung.

`api/bin/create-admin.php` wird mitmigriert: Der `--sql`-Pfad (`create-admin.php:41-50`) erzeugt heute ein `INSERT` ohne `email` und schlägt nach der Enforce-Migration fehl. Er muss `email` und `email_verified_at` mit ausgeben und die Adresse über eine Umgebungsvariable entgegennehmen.

## 8. Rollback und Betrieb

- Bei Problemen wird zuerst die vorherige Anwendungsversion zurückdeployt. Die additive Expansion ist mit altem Code kompatibel; neue Spalten und Tabellen bleiben stehen. Einzige Einschränkung: alter Code legt Benutzer weiterhin mit Passwort an — das ist unter der Expansion-Migration gültig, weil `email` dort noch nullable ist.
- Spalten werden im normalen Rollback nicht gelöscht. Nur bei nachgewiesener Datenkorruption wird der unmittelbar vorher erzeugte Snapshot restauriert.
- Ein SMTP-Ausfall beeinträchtigt bestehende, bestätigte Konten nicht. Offene Einladungen bleiben sichtbar und können nach Wiederherstellung erneut versendet werden. Neue Benutzer kommen währenddessen über „Einladungslink anzeigen“ trotzdem ins System; für einen ausgesperrten Admin bleibt `api/bin/create-admin.php` über SSH. Ohne funktionierende Zustellung fehlt allerdings der Passwort-Reset für bestehende Konten — Mailversand bleibt also überwachungswürdig, auch wenn er nicht mehr alleiniger Zugangsweg ist.
- Monitoring: fehlgeschlagene Sendungen, offene und abgelaufene Tokens, ungewöhnlich viele Anforderungen. Niemals Adressen, Passwörter oder Roh-Tokens loggen.
- Für die Absenderdomain SPF, DKIM und DMARC im World4You-Kundenbereich prüfen, sonst landen genau die Mails im Spam, ohne die sich niemand mehr anmelden kann.

## 9. Umsetzung in Arbeitspaketen

1. DB-Migrationen unter `src/database/v2/migrations/`, Schema-Journal, Migrations- und Backfill-Runner; `01_ddl.sql` auf den Endzustand bringen.
2. Repository, `auth_version`, Login-Bedingungen und Soft-Delete-Anonymisierung; Integrationstests.
3. Token-Service mit drei Zwecken samt Tests.
4. Composer-Setup, PHPMailer, `Mailer`-Schnittstelle, Vorlagen, Fake-Mailer, `.gitignore`- und Build-Anpassung.
5. Admin-API ohne Passwortvergabe, neue Admin-Aktionen samt `deliver=link`, öffentliche Auth-Endpunkte, Rate-Limits und Cooldown.
6. `create-admin.php` an das neue Schema anpassen.
7. Admin-Frontend ohne Passwortfeld, öffentliche Seiten, Routing außerhalb von `RequireAuth`.
8. API- und UI-Tests, bestehende Regressionstests, `testumgebung.php` erweitern.
9. Dokumentation und Build-Pipeline aktualisieren.
10. Snapshot, SSH-Migration, Konfiguration, Deployment und Produktions-Smoke-Test.

## 10. Abnahmekriterien

- Kein aktiver Benutzer besitzt eine leere oder doppelte E-Mail-Adresse.
- Weder `POST /users` noch `PATCH /users/{id}` akzeptieren ein Passwort; die Benutzerverwaltung zeigt kein Passwortfeld mehr.
- Ein neu angelegter Benutzer erhält automatisch eine Einladung, hat bis zum Einlösen kein Passwort und kann sich nicht anmelden.
- Passwort setzen, Passwort vergessen und erneute Bestätigung sind ohne Anmeldung erreichbar und über die Login-Seite auffindbar.
- Die Benutzerverwaltung kann Einladung und Passwort-Reset für jedes Konto auslösen, auch für das eigene.
- Ein Einladungslink lässt sich zur persönlichen Übergabe anzeigen und kopieren; ein Reset-Link nicht.
- Alle Links sind zufällig, zweckgebunden, zeitlich begrenzt, einmalig und nur gehasht gespeichert.
- Die Anforderungs-Endpunkte verraten keine Konten und sind durch IP-Limit **und** kontobezogenen Cooldown begrenzt; `MUSEUM_RATE_LIMIT_PER_MINUTE` ist produktiv gesetzt.
- Passwort-Reset invalidiert vorhandene Sitzungen; eine Adressänderung durch den Admin tut das nicht.
- Ein gelöschtes Konto gibt seine Adresse wieder frei.
- SMTP läuft über World4You mit authentifiziertem STARTTLS; keine Zugangsdaten in Git oder Logs.
- Migration und Deployment sind über den bestehenden SSH-Zugang reproduzierbar, vorab gesichert und durch Smoke-Tests bestätigt.
- Alle neuen und bestehenden automatisierten Tests laufen erfolgreich.
