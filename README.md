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

**Kataloge.** Administratoren können über **+** direkt im Erfassungsformular
fehlende Werte anlegen, etwa eine Epoche, eine Inventarart oder einen Schätzer.
Der Eintrag wird sofort im Katalog gespeichert und ausgewählt. Bei Mehrfachauswahl
bleiben die bisherigen Werte markiert. Das Exponat oder die Bewertung wird
separat gespeichert. Für Zustand und Verfügbarkeit sowie zum Stilllegen,
Reaktivieren und Zusammenführen dient die Katalogverwaltung.
Die [Anleitung zur Katalogpflege](src/docs/features/kataloge.md) zeigt alle
19 Kataloge mit **+**, die Abhängigkeiten und die Vergabe stabiler Codes.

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

Backend (Integrationstests in einer eigenen Testdatenbank):

```bash
docker compose exec -T -u www-data -e MUSEUM_TEST_DB_ROOT_PASS="<Root-Passwort aus .env>" backend \
  php /var/www/html/src/api/tests/run.php
```

Der Runner baut bei jedem Lauf die Datenbank `museum_test` aus den
Schemadateien neu auf und leitet Uploads, Cache und Sicherungen der Tests in
eine eigene Ablage (`/tmp/museum-testlauf` im Backend-Container) um. Die
Entwicklungsdatenbank `museum_v2` sowie `uploads/` und `backups/` bleiben
unberührt. Demodaten oder eigene Erfassungen dort beeinflussen die Tests also
nicht mehr. Das Root-Passwort ist `MUSEUM_DB_ROOT_PASSWORD` aus `.env` und wird
nur für Aufbau und Rechtevergabe der Testdatenbank verwendet.

Jede Datei unter `src/api/tests/integration/` läuft in einem eigenen
PHP-Prozess. Der Runner bilanziert bestandene und fehlgeschlagene Tests und
endet bei einem Fehler mit Exit-Code 1. Mit `--filter=benutzer` lässt sich
eine Teilmenge ausführen, `--list` zeigt die erkannten Tests. Alle Tests
verweigern eine andere Datenbank als `museum_test`. Tests mit Prüf- und
Aufräumläufen starten zusätzlich nur mit der umgeleiteten Ablage.
Mailversendende Pfade nutzen `MUSEUM_MAIL_TRANSPORT=null` und verschicken
nichts.

`snapshot_restore.php` ist wegen seiner Laufzeit nicht im Standardlauf
enthalten und wird mit `--include-snapshot` zugeschaltet.

Browser-E2E-Suite für die kritischen Arbeitsabläufe:

```powershell
pwsh src/scripts/run-e2e.ps1
```

Die voneinander isolierten Szenarien prüfen Login und serverseitigen
Logout, Exponat-CRUD und Bearbeitung, Suche,
Beilagen-Upload und Duplikaterkennung, Bewertungen, Versicherungsreport,
öffentliche Besucherseite, hierarchische Katalogpflege samt Zusammenführung
und Druckblatt, gefilterte Druckliste und CSV-Download sowie
Benutzer-Einladung, Rollenrechte und Sitzungsentzug nach Deaktivierung.

Für die Dauer des Laufs startet der Runner das Backend über
`docker-compose.e2e.yml` mit einer eigenen Datenbank `museum_e2e` und einer
eigenen Ablage (`/tmp/museum-e2e` im Container). Beide werden zu Beginn aus den
Grunddaten frisch aufgebaut. `museum_v2`, `uploads/` und `backups/` bleiben
unberührt, die Ergebnisse hängen also nicht von Demodaten oder eigenen
Erfassungen ab. Der Runner liest dafür `MUSEUM_DB_ROOT_PASSWORD` aus `.env`.
Er legt ein kurzlebiges Admin-Testkonto an, startet Playwright mit Chromium in
einem eigenen Docker-Container und entfernt Konten, Exponate, hochgeladene
Dateien und E2E-Katalogwerte auch nach einem fehlgeschlagenen Test. Danach
läuft das Backend wieder mit der regulären Konfiguration: `museum_v2` und
60 Requests pro Minute. Während des Laufs ist die Entwicklungsumgebung im
Browser deshalb auf die E2E-Daten umgestellt. Berichte und Fehler-Traces
liegen anschließend unter `src/client/playwright-report/` beziehungsweise
`src/client/test-results/`.

Wer Node und den Playwright-Browser lokal installiert hat, kann alternativ in
`src/client/` direkt `npm run test:e2e` verwenden. Das Backend muss dafür
vorher mit der E2E-Konfiguration laufen, sonst verweigert die Fixture den
Start:
`docker compose -f docker-compose.yml -f docker-compose.e2e.yml up -d --force-recreate backend`.
Danach mit `docker compose up -d --force-recreate backend` zurückschalten. Mit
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
npm run test:pausengame:e2e             # Backend mit docker-compose.e2e.yml (siehe Browser-E2E-Suite)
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

### Systeminitialisierung in Entwicklung und Testbetrieb

> Eine einfache Schritt-für-Schritt-Anleitung für Initialisierung und
> Deployment steht in [`src/docs/development/initialisierung-und-deployment.md`](src/docs/development/initialisierung-und-deployment.md).

Unter **Administration → Wartung → Systeminitialisierung** stehen die aktive
Betriebsart, die Freigaben und gegebenenfalls der Sperrgrund. **Initialisierung
prüfen** lädt die Vorschau. Die Betriebsart wird pro Installation in
`config/system.profile.php` festgelegt und bleibt beim SSH-Deployment erhalten.
Ein Wechsel der Betriebsart oder der Freigaben macht die Vorschau ungültig.

| Funktion | Lokal | Live-Testbetrieb | Echtbetrieb |
|---|---|---|---|
| Leeres Archiv und Werkseinstellungen | Ja | Mit Reset-Freigabe | Gesperrt |
| Demo-Archiv und JSON-Import | Ja | Mit Reset- und Demo-Freigabe | Gesperrt |
| Datensicherung, Wartung und Migrationen | Ja | Ja | Ja |

Lokal greift `development` in Docker mit dem Datenbankhost `mariadb`.
Mit `MUSEUM_SYSTEMINIT=0` und neu erstelltem Backend-Container lassen sich
alle Varianten abschalten. Im Live-Testbetrieb (`staging`) müssen
`allow_system_reset` und `require_backup` aktiv sein, für Demo und JSON zusätzlich
`allow_demo_data`. Der `backup_root` muss beschreibbar sein und außerhalb des
Webroots liegen. Im Echtbetrieb (`production`) sind alle Reset-Varianten
unabhängig von Freigaben gesperrt. Ohne Profil gilt auf dem Server Echtbetrieb.

Vorher andere Archivfenster schließen und laufende Uploads sowie Wartungsjobs
beenden. Alle Varianten entfernen auch bereits gelöschte Exponate, zugehörige
Beilagen, Bewertungen und die Änderungshistorie. Die Objektnummern beginnen
wieder bei 1. Interne IDs werden nicht zurückgesetzt.

| Variante | Ergebnis |
|---|---|
| Leeres Archiv | Keine Exponate. Kataloge und Benutzer bleiben erhalten. |
| Demo-Archiv | Ersetzt Kataloge und Aktenplan durch die Grunddaten und legt 90 abgeschlossene Exponate, 10 Entwürfe, 140 Bewertungen, 100 Titelbilder und ein PDF an, jeweils mit Beschriftung, Urheber und Aufnahmedatum. Die Prüfliste bleibt für die abgeschlossenen Exponate leer. Benutzerkonten und Anmeldetoken bleiben erhalten. |
| Individuelle Initialisierung | Ersetzt die Sammlung durch 1 bis 500 Entwürfe aus einer JSON-Liste. |
| Werkseinstellungen | Leert die Sammlung, ersetzt Kataloge und Aktenplan durch die Grunddaten und entfernt alle anderen Konten sowie alle Benutzertoken. Das angemeldete Administratorkonto bleibt erhalten. |

Die Demo setzt die Kataloge bewusst zurück: Sie läuft nur lokal und im
Testbetrieb, wo es keine gepflegten Kataloge zu schützen gibt. So entsteht auf
jeder Installation derselbe Stand, auch wenn die Datenbank mit älteren
Grunddaten angelegt oder ein Katalogeintrag geändert, deaktiviert oder
zusammengeführt wurde. Leeres Archiv und JSON-Import lassen die Kataloge
unverändert.

Die JSON-Beispieldatei im Dialog enthält alle unterstützten Felder.
`bezeichnung` ist Pflicht, der Detailtyp ist standardmäßig `dt_sonstiges`.
Katalogangaben sind aktive Codes der jeweiligen Installation. `betrag_eur` und `bewertungsjahr` gehören
zusammen. Die Datei enthält ausschließlich Grunddaten und optional eine
Bewertung pro Objekt. Die Oberfläche akzeptiert bis zu 1 MB.

Erst die Eingabe von `RESET` und der Klick auf **Archiv neu initialisieren**
lösen die Änderung aus. Die Vorschau gilt fünf Minuten. Bei geändertem
Bestand muss sie erneuert werden. Eine geprüfte Vollsicherung wird vor der
Änderung unter `backups/systeminitialisierung/` außerhalb des Webverzeichnisses
angelegt. Im Testbetrieb liegt sie unter `<backup_root>/systeminitialisierung/`.
Bei einem Fehler vor dem Commit wird die Datenbanktransaktion
zurückgerollt. Eine JSON-Liste wird vor der Sicherung vollständig geprüft,
fehlerhafte Dateien erzeugen daher keine Sicherung. Scheitert ein Versuch erst
nach der Sicherung, bleibt die ZIP-Datei erhalten. Sie enthält Benutzer- und
Sammlungsdaten und ist geschützt aufzubewahren. ZIP-Dateien werden nie
automatisch gelöscht. Der Dialog zeigt Anzahl und Größe der vorhandenen
Sicherungen. Nicht mehr benötigte Dateien von Hand entfernen.
Zwischendateien (`*.zip.tmp`, `*.zip.media`) eines abgebrochenen Laufs werden
beim Laufzeitabbruch sofort, sonst beim nächsten Lauf nach einer Stunde
entfernt. Die Initialisierung hebt die PHP-Laufzeitgrenze wenn möglich auf und
verweigert den Start bei weniger als 20 Sekunden.

Nach erfolgreichem Commit werden gesicherte, unveränderte Beilagendateien
und ihre Cachekopien entfernt. Quarantäne, Betriebsprotokolle und vorhandene
Sicherungen bleiben erhalten. Restdateien lassen sich in der Wartung prüfen.

**Manuelle Wiederherstellung** erfolgt aus dem im Ergebnis genannten ZIP.
Dazu `database.sql` zuerst in eine leere, getrennte Datenbank importieren,
das zugehörige Verzeichnis `uploads/` aus demselben ZIP bereitstellen und
Bestand und Beilagen prüfen. Der Dump ersetzt bestehende Tabellen im Ziel.
Die Integrationstests mit `--include-snapshot` prüfen alle Varianten und den
ZIP-Import ausschließlich in einer temporären Kopie.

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

### World4You über SSH

Im Projektordner den passenden Befehl für das Ziel aus `.env.deployment` wählen.
Das [Deployment-Skript](src/scripts/deploy-world4you.ps1) baut das Paket automatisch.

| Aufgabe | PowerShell 7 |
|---|---|
| Erstinstallation lokal planen | `pwsh -File src/scripts/deploy-world4you.ps1 -InitialInstall -PlanOnly` |
| [Leeres Ziel einrichten](src/docs/development/initialisierung-und-deployment.md#einmalig-erste-installation) | `pwsh -File src/scripts/deploy-world4you.ps1 -InitialInstall` |
| Update auf dem Server prüfen | `pwsh -File src/scripts/deploy-world4you.ps1 -CheckOnly` |
| [Bestehende Installation aktualisieren](src/docs/development/initialisierung-und-deployment.md#jede-aktualisierung) | `pwsh -File src/scripts/deploy-world4you.ps1` |

Die [Kurz-Checkliste](src/docs/development/initialisierung-und-deployment.md#kurz-checkliste)
fasst die Vorbereitungen zusammen. Die [Live-Abnahme](src/docs/development/initialisierung-und-deployment.md#stand-der-live-abnahme)
dokumentiert die Tests auf World4You-Staging.

### Paket separat mit Docker bauen

```bash
docker compose run --rm frontend npm run build
```

Der Build räumt `dist/` auf, kompiliert das Frontend, kopiert die API,
ausgewählte Konfigurationsvorlagen und die `.htaccess` und setzt die Profildateien im Paket auf die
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

Die lokalen Zugangsdaten sind in `.gitignore` und `.dockerignore` ausgeschlossen.
Die PowerShell-Skripte lesen die gemeinsame Datei `.env.deployment` im Projektordner.
Vor dem ersten Einsatz die Vorlage `.env.deployment.example` kopieren und ausfüllen.
Die beiden Probeläufe bauen keine Verbindung auf. Den Server selbst prüft
`deploy-world4you.ps1 -CheckOnly`, ohne die laufende Anwendung zu verändern.

```powershell
pwsh -File src/scripts/deploy-world4you.ps1 -PlanOnly
pwsh -File src/scripts/run-world4you-maintenance.ps1 -PlanOnly
```

| Datei | Zweck |
|---|---|
| `.env` | Docker Compose und lokale Datenbank |
| `.env.deployment` | SSH-Ziel, Schlüsselpfad, Anwendungsverzeichnis, Backup-Pfad und optionale FTPS-Daten |
| `src/config/system.profile.php` | Lokaler Betriebsmodus und Freigaben für Initialisierung und Demo |
| `src/config/admin.remote.php` | Admin-Konto, das jede Erstinstallation auf dem Server anlegt (Klartextpasswort) |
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
| [`src/docs/development/initialisierung-und-deployment.md`](src/docs/development/initialisierung-und-deployment.md) | Einfache Anleitung: Systeminitialisierung und Deployment |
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
