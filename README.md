# Museum-Archiv

Exponatverwaltung für das Polizeimuseum Vorarlberg. Die Anwendung erfasst
Sammlungsobjekte samt Beilagen, Bewertungen und Standorten, erzeugt
Versicherungs- und Prüfberichte und stellt eine öffentliche Ansicht für
Besucher bereit.

Produktivbetrieb läuft bei World4You, die Entwicklung vollständig in Docker.

---

## Inhalt

- [Funktionsumfang](#funktionsumfang)
- [Architektur](#architektur)
- [Verzeichnisstruktur](#verzeichnisstruktur)
- [Schnellstart](#schnellstart)
- [Erste Anmeldung](#erste-anmeldung)
- [Entwicklung](#entwicklung)
- [Tests](#tests)
- [Datenbank](#datenbank)
- [Benutzer und Authentifizierung](#benutzer-und-authentifizierung)
- [Medienablage und Wartung](#medienablage-und-wartung)
- [Build und Deployment](#build-und-deployment)
- [Konfiguration und Geheimnisse](#konfiguration-und-geheimnisse)
- [Dokumentation](#dokumentation)
- [Konventionen](#konventionen)

---

## Funktionsumfang

**Erfassung.** Ein mehrstufiger Assistent führt durch die Neuanlage eines
Exponats. Die Fachdaten hängen voneinander ab — Zuordnung bestimmt die
verfügbaren Detailtypen, Standort bestimmt Raum und Ablage. Objektnummern
vergibt ein Nummernkreis je Jahr, race-frei über `SELECT ... FOR UPDATE` in
derselben Transaktion wie der Einfügevorgang.

**Beilagen.** Bilder und Dokumente je Exponat, mit serverseitiger
Bildkompression, Medien-Cache und einem Quarantäne-Verfahren für verwaiste
Dateien.

**Bewertungen und Berichte.** Wertermittlungen mit Historie, daraus der
Versicherungsreport. Prüflisten dokumentieren wiederkehrende Kontrollen.
Druckansichten und Export stehen für einzelne Objekte und Listen bereit.

**Kataloge.** Sämtliche Auswahllisten pflegt das Museum selbst. Es gibt
bewusst kein Freitextventil und kein „Sonstiges": fehlt ein Wert, wird er in
der Katalogverwaltung angelegt. Werte lassen sich stilllegen und
zusammenführen, wobei bestehende Referenzen transaktional umgehängt werden.

**Besucheransicht.** Über einen Exponat-Code erreichbare öffentliche Seite
ohne Anmeldung, gedacht für QR-Codes an der Vitrine.

**Administration.** Ein kompakter Menüeintrag führt zu einer eigenen
Übersichtsseite mit vier getrennten Aufgabenseiten: Benutzerverwaltung,
Datensicherung, Wartung und datenschutzbereinigtes Betriebsprotokoll. Kataloge
und Referenzdaten bleiben davon getrennte fachliche Verwaltungsbereiche.

---

## Architektur

| Schicht | Technik |
|---|---|
| Frontend | React 19, TypeScript, Vite, Material-UI 7, TanStack Query, React Hook Form, Zod |
| Backend | PHP 8.2, kein Framework, REST unter `/api/v1/*` |
| Datenbank | MariaDB 12.1, InnoDB, `utf8mb4_unicode_ci` |
| Sitzung | PHP-Server-Session mit HttpOnly-Cookie, CSRF-Token je Session |
| Medien | Lokales Dateisystem oder WebDAV, per Profil umschaltbar |
| Lokale Umgebung | Docker Compose mit drei Containern |

Bewusste Entscheidungen: Das Backend kommt ohne Framework aus, weil das
Deployment-Ziel ein einfacher Webspace ist. Es gibt genau ein
Deployment-Artefakt, den Ordner `dist/`, der per FTP oder SSH übertragbar
bleibt. Composer wird ausschließlich lokal ausgeführt; auf dem Webspace läuft
kein Paketmanager.

---

## Verzeichnisstruktur

```
src/
  api/          PHP-Backend
    bin/        Wartungs- und Migrationsskripte (nur CLI)
    src/        Repositories, Services, Infrastruktur
    tests/      Integrationstests gegen eine echte Datenbank
    v1/         REST-Endpunkte
  client/       React-Frontend (Vite)
  config/       Konfiguration; reale Provider-Dateien bleiben lokal
  database/v2/  Schema, Seed, Verifikation, Vorwärtsmigrationen
  docs/         Fachliche und technische Dokumentation
  scripts/      Build-, Wartungs- und Deployment-Skripte
dist/           Deployment-Paket, wird gebaut und nicht versioniert
uploads/        Lokale Medienablage der Entwicklungsumgebung
backups/        Lokale Sicherungen und Snapshots
```

---

## Schnellstart

Voraussetzung ist Docker Desktop. Native PHP-, MariaDB- oder Node-Installationen
werden nicht benötigt.

```bash
cp .env.example .env      # Passwörter ersetzen
docker compose up -d
docker compose ps
```

Danach erreichbar:

- Frontend: <http://localhost:5175/archiv/>
- Backend: <http://localhost:8000/api/v1/>
- MariaDB vom Host: `localhost:3307`, zwischen Containern `mariadb:3306`

Schema und Grunddaten einspielen:

```bash
docker compose exec -T mariadb sh -lc 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" --database=museum_v2' < src/database/v2/01_ddl.sql
docker compose exec -T mariadb sh -lc 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" --database=museum_v2' < src/database/v2/02_seed.sql
docker compose exec -T mariadb sh -lc 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" --database=museum_v2' < src/database/v2/03_verify.sql
```

`01_ddl.sql` beginnt mit `DROP TABLE` und vernichtet vorhandene Erfassungsdaten.
Gegen eine Datenbank mit echten Beständen wird es niemals ausgeführt — dort
gelten ausschließlich Vorwärtsmigrationen.

Die vollständige Betriebsanleitung inklusive Datenmigration, Logs und
Fehlerdiagnose steht in [`src/docs/development/docker.md`](src/docs/development/docker.md).

---

## Erste Anmeldung

Das erste Konto entsteht über die Kommandozeile, weil zu diesem Zeitpunkt weder
ein Benutzer noch zwingend ein Mailversand existiert:

```bash
docker compose exec \
  -e MUSEUM_ADMIN_USERNAME=admin \
  -e MUSEUM_ADMIN_EMAIL=admin@example.org \
  -e MUSEUM_ADMIN_PASSWORD='EinPasswort9' \
  backend php /var/www/html/src/api/bin/create-admin.php
```

Das Skript verweigert den Dienst außerhalb der CLI. Mit `--sql` gibt es
stattdessen nur die Anweisung aus, ohne Datenbankverbindung — für Webspaces
ohne SSH-Zugang. Übertragen wird dabei ausschließlich der Passwort-Hash.

Alle weiteren Konten legt ein Admin in der Oberfläche an; Passwörter werden
dort nicht mehr vergeben (siehe unten).

---

## Entwicklung

Frontend im Container:

```bash
docker compose exec frontend npm run dev     # läuft bereits über compose
docker compose exec frontend npm run lint
docker compose exec frontend npm run build   # baut zusätzlich dist/
```

Backend-Syntaxprüfung:

```bash
docker compose exec backend sh -lc 'find /var/www/html/src -name "*.php" -print0 | xargs -0 -n1 php -l'
```

PHP-Abhängigkeiten (nur bei Änderung an `composer.json`):

```bash
docker compose exec backend sh -lc 'cd /var/www/html/src/api && composer install --no-dev --optimize-autoloader'
```

`vendor/` gehört nicht ins Repository, aber ins Deployment-Paket. Der Build
bricht ab, wenn `src/api/vendor/autoload.php` fehlt.

---

## Tests

Frontend (Vitest, React Testing Library):

```bash
docker compose exec frontend npm test
```

Backend (Integrationstests gegen die echte Datenbank `museum_v2`):

```bash
docker compose exec -T -u www-data -e MUSEUM_DB_NAME=museum_v2 backend \
  php /var/www/html/src/api/tests/run.php
```

Der Runner startet jede Datei unter `src/api/tests/integration/` in einem
eigenen PHP-Prozess, bilanziert bestandene und fehlgeschlagene Tests und endet
bei einem Fehler mit Exit-Code 1. Mit `--filter=benutzer` lässt sich eine
Teilmenge ausführen, `--list` zeigt die erkannten Tests. Die Suite verweigert
die Ausführung, wenn `MUSEUM_DB_NAME` nicht ausdrücklich `museum_v2` ist, und
die Tests räumen ihre Daten per Transaktion oder `finally` wieder auf.
Mailversendende Pfade nutzen `MUSEUM_MAIL_TRANSPORT=null` und verschicken
nichts.

`snapshot_restore.php` ist wegen seiner erweiterten Datenbankrechte nicht im
Standardlauf enthalten. Er wird mit `--include-snapshot` zugeschaltet und
benötigt zusätzlich `MUSEUM_TEST_DB_ROOT_PASS`.

Browser-E2E-Suite für die kritischen Arbeitsabläufe:

```powershell
pwsh src/scripts/run-e2e.ps1
```

Die voneinander isolierten Szenarien prüfen Login und serverseitigen
Logout, Exponat-CRUD und Bearbeitung, Suche,
Beilagen-Upload und Duplikaterkennung, Bewertungen, Versicherungsreport,
öffentliche Besucherseite, hierarchische Katalogpflege samt Zusammenführung
und Druckblatt, gefilterte Druckliste und CSV-Download sowie
Benutzer-Einladung, Rollenrechte und Sitzungsentzug nach Deaktivierung. Der Runner erstellt ausschließlich
in `museum_v2` ein kurzlebiges Admin-Testkonto, startet Playwright mit Chromium
in einem eigenen Docker-Container und entfernt Konten, Exponate, hochgeladene
Dateien und E2E-Katalogwerte auch nach einem fehlgeschlagenen Test. Berichte
und Fehler-Traces liegen anschließend unter
`src/client/playwright-report/` beziehungsweise `src/client/test-results/`.
Das allgemeine Request-Limit wird nur fuer diesen Lauf ueber
`docker-compose.e2e.yml` angehoben; der Runner stellt danach die regulaere
Backend-Konfiguration mit 60 Requests pro Minute wieder her.
Wer Node und den Playwright-Browser lokal installiert hat, kann alternativ in
`src/client/` direkt `npm run test:e2e` verwenden. Mit
`npm run test:e2e -- --headed` lässt sich der gesteuerte Browser beobachten;
`npm run test:e2e:ui` öffnet zusätzlich Playwrights interaktive Testoberfläche.

### Dino-Pausengame

Das Dino-Pausengame ist bewusst öffentlich erreichbar: eingebettet unter
`/archiv/pausengame` und als eigenständige Seite unter `/archiv/dino/` oder
`/archiv/dino/index.html`. Es verwendet keine Museums- oder Benutzerdaten.
Stummschaltung, Tempoeinstellung und der persönliche Highscore bleiben im
lokalen Browser; zusätzlich führt der Server unter
`/archiv/api/v1/pausengame/index.php` einen gemeinsamen Bestwert dieser
Installation. Er liegt in `uploads/.pausengame-highscore.json`, wird vom
Deployment nicht angefasst und enthält nur eine Zahl mit Zeitstempel.
Angezeigt wird der höhere der beiden Werte, unter dem Spiel benannt und datiert
als „Rekord aller Spieler: 46 (22.08.2026)"; „Highscore löschen" betrifft nur
den eigenen. Wer den gemeinsamen Rekord zurücksetzen will, löscht die Datei auf
dem Server. Entwurf und Begründungen stehen in `highscore.md`.

Für Entwicklung und Prüfung im Verzeichnis `src/client/`:

```powershell
npx playwright install chromium webkit  # einmalig für die Pflichtbrowser
npm run verify:dino                     # Lint, JSDoc-Typecheck, Unit- und Standalone-E2E
npm run test:pausengame:e2e             # Integration im laufenden Compose-Stack
```

Vite stellt die Direkt-URL auch lokal bereit, beispielsweise als
`http://127.0.0.1:5180/archiv/dino/`. Architektur, Steuerung, Persistenz und
Chromium-Lizenzherkunft sind in `src/client/dino/README.md` dokumentiert.

---

## Datenbank

Das Schema liegt in `src/database/v2/`:

- `01_ddl.sql` — vollständiges Schema, beginnt mit `DROP TABLE`
- `02_seed.sql` — Kataloggrunddaten
- `03_verify.sql` — prüft Tabellen-, View- und Katalogzahlen und bricht bei
  Abweichung ab
- `04_beilagen.sql` — Beilagenstruktur
- `migrations/` — nummerierte Vorwärtsmigrationen

Ab dem ersten echten Datensatz gilt: nur noch Vorwärtsmigrationen, kein
Neuaufbau. Angewendete Migrationen führt die Tabelle `schema_migration`. Der
Runner `src/api/bin/migrate-email-auth.php` zeigt mit `--status` den Zustand
und verlangt für Änderungen ein ausdrückliches `--apply=<migration>`.

Grundregel des Schemas: keine Freitextventile. Ein `NULL`-Fremdschlüssel
bedeutet ausschließlich „noch nicht erfasst". Details und Migrationsverfahren
stehen in [`src/docs/database/Data_Migration.md`](src/docs/database/Data_Migration.md).

---

## Benutzer und Authentifizierung

Angemeldet wird mit Benutzername und Passwort gegen eine Server-Session.
Mutationen verlangen zusätzlich ein CSRF-Token aus derselben Session.

**Passwörter vergibt ausschließlich der Empfänger selbst.** Ein Admin legt ein
Konto mit E-Mail-Adresse an; die Anwendung verschickt daraufhin eine Einladung.
Erst über den Link darin setzt der Benutzer sein Passwort, womit zugleich seine
Adresse als bestätigt gilt. Ein Konto ohne Passwort oder ohne bestätigte Adresse
kann sich nicht anmelden.

Drei Token-Arten, strikt getrennt und nur als SHA-256-Hash gespeichert:

| Zweck | Wirkung | Gültigkeit |
|---|---|---|
| `initial_password` | setzt Passwort und bestätigt Adresse | 7 Tage |
| `email_verification` | bestätigt nur die Adresse | 24 Stunden |
| `password_reset` | setzt nur das Passwort | 30 Minuten |

Weitere Eigenschaften:

- Tokens reisen im URL-Fragment und erreichen damit weder Apache noch dessen
  Zugriffslogs. Die Seite entfernt sie sofort aus der sichtbaren URL.
- Anforderungen antworten immer gleich, unabhängig davon, ob ein Konto
  existiert. Zusätzlich greifen ein IP-Limit und ein zehnminütiger Cooldown je
  Konto und Zweck.
- Ein Passwortwechsel erhöht `auth_version` und macht alte Sitzungen ungültig.
- Für die persönliche Übergabe kann ein Admin den Einladungslink anzeigen und
  kopieren, statt ihn zu mailen. Für Passwort-Resets bestehender Konten gibt es
  diesen Weg bewusst nicht.
- Beim Löschen wird die Adresse anonymisiert, damit sie für ein neues Konto
  wieder frei ist.

Voraussetzung des Verfahrens: Jeder Benutzer hat eine persönliche
E-Mail-Adresse. Sammelpostfächer sind ausgeschlossen.

Rollen sind `erfasser` und `admin`. Konzept und Rollout stehen in
[`src/docs/features/email.md`](src/docs/features/email.md), die Endpunkte in
[`src/docs/api/api.md`](src/docs/api/api.md).

---

## Medienablage und Wartung

Die Ablage ist umschaltbar: lokales Dateisystem in der Entwicklung, WebDAV beim
Provider. Ausgewählt wird sie über `src/config/storage.profile.php`
beziehungsweise `MUSEUM_STORAGE_PROFILE`, unabhängig vom Datenbankprofil.

Wartungsskripte unter `src/api/bin/` laufen ausschließlich über die
Kommandozeile und antworten im Webkontext mit 404:

- `nachtlauf.php` — Sicherung und wiederkehrende Aufgaben
- `beilagen-pruefen.php` — verwaiste Dateien finden, mit `--apply` entfernen
- `speicher-snapshot.php`, `snapshot-bereitstellen.php` — versionierte Snapshots
- `migrate-email-auth.php` — Schemamigration mit Journal

Für den Provider automatisieren `src/scripts/run-world4you-maintenance.ps1` und
`run-storage-maintenance.ps1` diese Läufe über SSH. Einzelheiten zur
WebDAV-Umstellung stehen in [`src/docs/development/webdav.md`](src/docs/development/webdav.md).

Das technische JSONL-Log ist standardmäßig deaktiviert. Produktiv wird es über
`config/log.php` oder `MUSEUM_LOG_FILE` auf einen Pfad außerhalb des
Webverzeichnisses gelegt. Es enthält keine IP-Adressen oder Querystrings,
rotiert täglich beziehungsweise ab 10 MiB und bewahrt passende Archive 30 Tage
auf. Admins sehen Status und höchstens 100 bereinigte Ereignisse; Stacktraces
bleiben ausschließlich per SSH zugänglich. Details stehen in
[`src/docs/features/logging.md`](src/docs/features/logging.md).

---

## Build und Deployment

```bash
docker compose run --rm frontend npm run build
```

Der Build räumt `dist/` auf, kompiliert das Frontend, kopiert `src/api`,
`src/config` und die `.htaccess` und setzt die Profildateien im Paket auf die
Remote-Konfiguration. Das Ergebnis ist eigenständig und per FTP oder SSH
übertragbar.

Vor dem Übertragen zu prüfen:

- `dist/api/vendor/autoload.php` ist vorhanden
- `dist/config/` enthält keine echten Zugangsdaten in `*.example.php`
- ausstehende Datenbankmigrationen sind eingeplant

Auf dem Server wird `config/` nicht überschrieben; die realen Konfigurationen
liegen dort mit Rechten `600`. Der vollständige Ablauf inklusive Snapshot,
Migration und Smoke-Test steht in
[`src/docs/development/deployment.md`](src/docs/development/deployment.md).

---

## Konfiguration und Geheimnisse

Im Repository liegen ausschließlich `*.example.php`-Vorlagen mit Platzhaltern.
Die realen Dateien bleiben lokal und sind in `.gitignore` eingetragen:

| Datei | Zweck |
|---|---|
| `src/config/db.remote.php` | Datenbank beim Provider |
| `src/config/webdav.remote.php` | WebDAV-Zugang |
| `src/config/mail.remote.php` | SMTP über World4You |
| `src/config/storage.profile.php` | gewählte Medienablage |
| `src/config/log.php` | externe JSONL-Logdatei; optional, produktiv nicht deployt |

Wichtige Umgebungsvariablen:

| Variable | Bedeutung |
|---|---|
| `MUSEUM_DB_NAME`, `MUSEUM_DB_USER`, `MUSEUM_DB_PASSWORD` | Datenbankzugang |
| `MUSEUM_DEBUG` | ausführliche Fehlerdetails in API-Antworten |
| `MUSEUM_RATE_LIMIT_PER_MINUTE` | IP-Limit je Endpunktgruppe; Standardwert 60, nur im E2E-Override 600 |
| `MUSEUM_APP_URL` | Basis der Links in E-Mails |
| `MUSEUM_MAIL_TRANSPORT=null` | unterdrückt jeden Versand, für Tests |
| `MUSEUM_STORAGE_PROFILE` | wählt die Medienablage |
| `MUSEUM_LOG_FILE` | Pfad zur JSONL-Logdatei außerhalb des Webverzeichnisses |

Zugangsdaten gehören weder in die Dokumentation noch in Commits, Logs,
Kommandozeilen oder API-Antworten. Die vollständige Variablenliste steht in
[`src/docs/api/api.md`](src/docs/api/api.md).

---

## Dokumentation

| Dokument | Inhalt |
|---|---|
| [`src/docs/ROADMAP.md`](src/docs/ROADMAP.md) | Stand und geplante Arbeiten |
| [`src/docs/development/docker.md`](src/docs/development/docker.md) | lokale Umgebung, Start, Migration, Diagnose |
| [`src/docs/features/email.md`](src/docs/features/email.md) | E-Mail-Authentifizierung, Konzept und Rollout |
| [`src/docs/features/logging.md`](src/docs/features/logging.md) | Produktivlogging, Datenschutz, Betrieb und Diagnose |
| [`src/docs/development/webdav.md`](src/docs/development/webdav.md) | WebDAV-Ablage beim Provider |
| [`src/docs/api/api.md`](src/docs/api/api.md) | Endpunktreferenz, Antwortformate, Fehlercodes, Konfiguration |
| [`src/docs/api/csrf-protection.md`](src/docs/api/csrf-protection.md) | CSRF-Verfahren |
| [`src/docs/database/Data_Migration.md`](src/docs/database/Data_Migration.md) | Schema, Migration, Datenherkunft |
| [`src/docs/development/deployment.md`](src/docs/development/deployment.md) | Deployment zu World4You |
| [`src/docs/architecture/`](src/docs/architecture/) | Entscheidungen zu Caching und UI-Bibliothek |
| [`src/docs/features/`](src/docs/features/) | Fachliche Beschreibung Exponat und Exponat-Code |
| [`src/docs/archive/lastenheft.md`](src/docs/archive/lastenheft.md) | Anforderungsgeschichte vor dem Datenmodell v2, archiviert |

---

## Konventionen

**Sprache.** Code, Bezeichner und Kommentare sind deutsch, soweit sie die
Fachlichkeit betreffen — `BenutzerRepository`, `exponat`, `katalog_standort`.
Kommentare erklären, warum etwas so ist, nicht was die nächste Zeile tut.

**Branches.** `main` ist der Default und der Stand, der deployt wird.
Arbeitsstände laufen über Themenbranches und werden nach Abschluss
zurückgeführt.

**Commits.** Präfix nach Art der Änderung (`feat:`, `fix:`, `docs:`), gefolgt
von einer knappen englischen Betreffzeile. Der Rumpf begründet auf Deutsch,
warum die Änderung nötig war.

**Sicherheit.** Wartungsskripte sind CLI-only. Passwörter werden ausschließlich
gehasht gespeichert, Tokens nur als Hash. Vor schreibenden Eingriffen auf
Produktion wird ein verifizierter Snapshot erstellt.
