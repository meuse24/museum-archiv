# Docker-Entwicklungsumgebung

Stand: 12. August 2026

## Zielbild

Die lokale Anwendung laeuft ausschliesslich in drei Linux-Containern unter Docker Desktop:

| Dienst | Image/Laufzeit | Aufgabe | Host-Port |
| --- | --- | --- | --- |
| `frontend` | Node 24 Alpine | React/Vite mit HMR | `5175` |
| `backend` | PHP 8.2 + Apache | REST-API und lokale Medien | `8000` |
| `mariadb` | MariaDB 12.1 | Datenbank | `3307` |

Intern verbindet sich PHP mit `mariadb:3306`. Das Frontend leitet `/api`, `/archiv/api` und `/uploads` an `http://backend` weiter. Der lokale Stack setzt `MUSEUM_DB_PROFILE=local` und davon getrennt `MUSEUM_STORAGE_PROFILE=local`; er kontaktiert weder World4You noch Remote-WebDAV.

Anwendung und API sprechen ausschliesslich das Datenmodell v2; die frühere Weiche `VITE_DATA_MODEL` und alle v1-Pfade sind mit Arbeitspaket D7 entfallen. `/exponate/neu` öffnet den dreistufigen Wizard, `/exponate/{id}/bearbeiten` dieselbe Maske für einen bestehenden Datensatz.

Lokale URLs:

- Anwendung: `http://localhost:5175/archiv/`
- Backend/API: `http://localhost:8000/api/v1/`
- Datenbank vom Windows-Host: `localhost:3307`

## Aktueller Betriebsstatus

Die Docker-Umgebung wurde am 12. August 2026 erfolgreich gebaut, migriert und abgenommen. Alle drei Container laufen gemeinsam; MariaDB erreicht den Status `healthy`. Der migrierte Datenbestand und lokale Uploads ueberleben `docker compose down` und Neustart.

Abgeschlossen:

- externer nativer SQL-Dump, SHA-256-Manifest und Tabellenzaehlungen
- Import des vollstaendigen Bestands in das persistente Docker-Volume
- Frontend-, PHP-, Auth/CSRF-, Medien-, Backup- und Persistenztests
- Entfernung von nativem PHP 8.2.30 samt verwaistem PATH-Eintrag
- Bereinigung der aktuellen Git-Dateien von bekannten Provider-Zugangsdaten
- Rotation der Provider-Passwoerter und exakter Git-History-Abgleich der
  aktuellen Datenbank-, FTP-, WebDAV- und SMTP-Passwoerter ohne Treffer

Noch offen:

- MariaDB 12.1.2 in einer als Administrator gestarteten PowerShell deinstallieren; der Befehl steht unter [Native Bereinigung](#native-bereinigung).

Dieser offene Punkt verhindert den lokalen Docker-Betrieb nicht. Die native MariaDB ist inaktiv und Port 3306 bleibt frei.

Die WebDAV-Produktivumschaltung selbst ist seit 15.08.2026 abgeschlossen —
siehe [`webdav.md`](webdav.md). Der oben genannte Stand vom 12. August
beschreibt ausschließlich den lokalen Docker-Aufbau.

## Gepruefter Windows-Ist-Zustand vor der Migration

Am 12. August 2026 waren die Ports `80`, `443`, `3306`, `3307`, `5173`, `5175`, `8000` und `8080` frei. Kein MariaDB-, MySQL-, Apache-, Nginx-, IIS- oder PHP-Dienst war aktiv. Docker Desktop 4.70.0 war installiert, `com.docker.service` aber gestoppt. MariaDB 12.1.2 und PHP 8.2.30 waren nativ installiert, jedoch nicht aktiv; IIS Express blieb unangetastet. Node.js bleibt installiert, weil Codex davon abhaengt.

Der native Datenbestand `museum` wurde vor jeder Aenderung extern nach `%USERPROFILE%\Documents\MuseumArchivBackups\` exportiert. Der gepruefte Bestand enthielt `user=1`, `exponat=200`, `exponat_media=0`, `kategorie=7` und `aktenplan=9`. Dump, SHA-256-Manifest und Zaehlprotokoll bleiben als Rueckfallkopie erhalten.

## Voraussetzungen

Docker Desktop muss mit WSL2-Backend und Linux-Containern laufen. Nach dem Start pruefen:

```powershell
docker version
docker info --format '{{.OSType}}'
docker compose version
```

`docker info` muss `linux` liefern. Reale lokale Passwoerter stehen nur in der ignorierten `.env`:

```powershell
Copy-Item .env.example .env
notepad .env
```

Alle `change-me`-Werte muessen vor dem ersten Start ersetzt werden. Keine `.env`-Werte in Dokumentation, Tickets oder PowerShell-Befehle kopieren.

## Build und Betrieb

```powershell
docker compose config
docker compose build
docker compose up -d
docker compose ps
```

Status und Logs:

```powershell
docker compose ps
docker compose logs --tail 100 frontend
docker compose logs --tail 100 backend
docker compose logs --tail 100 mariadb
```

Stop ohne Datenverlust und anschliessender Neustart:

```powershell
docker compose down
docker compose up -d
```

Images aktualisieren:

```powershell
docker compose pull
docker compose build --pull
docker compose up -d
```

## Persistenz und Dateisystem

`mariadb_data` ist ein Docker-Volume und enthaelt die Datenbank. `frontend_node_modules` haelt Linux-Abhaengigkeiten von Windows-`node_modules` getrennt. `src/`, `dist/` und `uploads/` sind Bind-Mounts: Quellcode- und PHP-Aenderungen sind sofort sichtbar, Uploads bleiben im vorhandenen Windows-Ordner erhalten.

Vite verwendet Polling, weil Windows-Bind-Mounts Dateisystemereignisse nicht immer verlaesslich an Linux weiterreichen. Das braucht etwas mehr CPU, ermoeglicht aber HMR ohne Image-Neubau. Nach Aenderungen an `package-lock.json`, Dockerfiles oder PHP-Erweiterungen ist ein Rebuild erforderlich.

## Einmalige Migration der nativen MariaDB

Die native Instanz darf nur bei freiem Port 3306 und mit `--bind-address=127.0.0.1` gestartet werden. Der bereits erstellte externe Dump enthaelt Schema, Daten, Trigger, Routinen und Events. Die folgenden Schritte importieren ihn in ein frisches Docker-Volume und ersetzen den automatisch angelegten Seed:

```powershell
docker compose up -d mariadb
docker compose ps mariadb

$backupDir = Join-Path ([Environment]::GetFolderPath('MyDocuments')) 'MuseumArchivBackups'
$dump = Get-ChildItem "$backupDir\museum-native-*.sql" |
  Sort-Object LastWriteTime -Descending |
  Select-Object -First 1
$container = docker compose ps -q mariadb
docker cp $dump.FullName "${container}:/tmp/museum-native.sql"
docker compose exec mariadb sh -lc 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -e "DROP DATABASE IF EXISTS museum" && mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" < /tmp/museum-native.sql'
docker compose exec mariadb rm -f /tmp/museum-native.sql
```

Zaehlungen ohne Offenlegung eines Passworts:

```powershell
$composeEnv = @{}
Get-Content .env | ForEach-Object {
  if ($_ -match '^([^#=]+)=(.*)$') { $composeEnv[$matches[1]] = $matches[2] }
}
$rootPassword = $composeEnv['MUSEUM_DB_ROOT_PASSWORD']
foreach ($table in 'user','exponat','exponat_media','kategorie','aktenplan') {
  $count = docker compose exec -T -e "MYSQL_PWD=$rootPassword" mariadb `
    mariadb --user=root --batch --skip-column-names `
    -e "SELECT COUNT(1) FROM museum.$table"
  "$table`t$count"
}
Remove-Variable rootPassword
```

Am 12. August 2026 wurde der externe Dump erfolgreich importiert. Die Docker-Werte `user=1`, `exponat=200`, `exponat_media=0`, `kategorie=7` und `aktenplan=9` stimmen exakt mit dem nativen Protokoll ueberein. Der Anwendungsbenutzer kann den Bestand lesen und schreiben. Der SQL-Dump wurde nicht geloescht.

## Tests

```powershell
$rootLine = Get-Content .env | Where-Object { $_ -match '^MUSEUM_DB_ROOT_PASSWORD=' } | Select-Object -First 1
$rootPass = ($rootLine -split '=', 2)[1]

docker compose exec frontend npm test
docker compose exec frontend npm run build
docker compose exec backend sh -lc 'find /var/www/html/src -name "*.php" -print0 | xargs -0 -n1 php -l'
docker compose exec -T -u www-data -e MUSEUM_TEST_DB_ROOT_PASS=$rootPass backend php /var/www/html/src/api/tests/run.php
docker compose exec backend php -m
```

Die Integrationstests laufen **nie gegen die Entwicklungsdatenbank**. Der
Runner baut bei jedem Lauf die Datenbank `museum_test` aus `01_ddl.sql` bis
`04_beilagen.sql` neu auf und lenkt über `MUSEUM_PROJECT_ROOT` Uploads, Cache,
Wartungscursor und Sicherungen nach `/tmp/museum-testlauf` im Backend-Container.
`museum_v2`, `uploads/` und `backups/` bleiben dadurch unberührt, auch wenn dort
Demodaten oder eigene Erfassungen liegen. Für Aufbau und Rechtevergabe braucht
der Runner `MUSEUM_TEST_DB_ROOT_PASS`. Testdatenbank und Testablage bleiben nach
dem Lauf zur Fehlersuche stehen und werden beim nächsten Lauf ersetzt.
Einzige Ausnahme ist `apache_uploads.php`: Er prüft den echten Apache und legt
dafür kurz eine Probedatei in `uploads/` an, die er sofort wieder entfernt.

Der PHP-Runner erkennt die Testdateien automatisch und fuehrt jede in einem
eigenen Prozess aus. So beeinflussen globale Hilfsfunktionen, temporaere
HTTP-Server und geaenderte Umgebungsvariablen keinen Folgetest. `-u www-data`
verhindert, dass Tests mit Medienzugriff root-eigene Verzeichnisse unter
`uploads/` hinterlassen. Der Runner gibt je Test `PASS` oder `FAIL`, die
Laufzeit und am Ende eine Bilanz aus; sobald ein Test fehlschlaegt, endet er
mit Exit-Code 1.

Nuetzliche Teilaufrufe:

```powershell
# Erkannte Standardtests anzeigen
docker compose exec -T backend php /var/www/html/src/api/tests/run.php --list

# Nur Tests mit "benutzer" im Dateinamen ausfuehren
docker compose exec -T -u www-data -e MUSEUM_TEST_DB_ROOT_PASS=$rootPass backend php /var/www/html/src/api/tests/run.php --filter=benutzer
```

### Deployment-Gesamttest

```powershell
pwsh -File src/scripts/test-deployment.ps1
```

Das Skript startet einen Wegwerf-Container mit SSH und HTTPS und spielt
`deploy-world4you.ps1` dagegen durch: Erstinstallation, Aktualisierung,
parallele Aufrufe, Rollback, Sperre und fehlerhafte Pakete, unter Windows
abwechselnd mit PowerShell 5.1 und 7. Der echte Server und `.env.deployment`
bleiben unberührt. Es baut `museum_test` neu auf und darf deshalb nicht
gleichzeitig mit den Integrationstests laufen.

### Hinweise zu den Integrationstests

`testumgebung.php` ist eine Hilfsdatei und wird nie als Test gestartet.
`snapshot_restore.php` bleibt im Standardlauf ebenfalls ausgenommen, weil er
zusätzlich eine leere temporaere Datenbank erstellt und deutlich länger läuft.
Der vollstaendige Lauf inklusive Restore-Test lautet:

```powershell
docker compose exec -T -u www-data -e MUSEUM_TEST_DB_ROOT_PASS=$rootPass backend php /var/www/html/src/api/tests/run.php --include-snapshot
```

Einzelne Testdateien direkt zu starten ist nur nach einem Runner-Lauf möglich,
mit `-e MUSEUM_DB_NAME=museum_test -e MUSEUM_PROJECT_ROOT=/tmp/museum-testlauf`.
Tests mit Prüf- und Aufräumläufen verweigern sonst den Start. Einfacher ist
`--filter` mit dem Dateinamen.

### Playwright-E2E-Tests

Die Browser-Suite deckt folgende unabhaengige Szenarien ab:

1. Login und Logout pruefen, einschliesslich der danach serverseitig mit 401
   abgewiesenen Sitzung;
2. vollstaendiges Exponat anlegen, anzeigen und ueber den
   Bestaetigungsdialog loeschen;
3. bestehendes Exponat laden, bearbeiten, erneut abschliessen und die
   geaenderten internen wie oeffentlichen Angaben kontrollieren;
4. Standort, Raum und Ablage hierarchisch anlegen sowie einen referenzierten
   Zustand bearbeiten, stilllegen, reaktivieren und zusammenfuehren;
5. Exponat ueber die Volltextsuche finden, Bildbeilage hochladen, Metadaten und
   Titelbild speichern, Duplikat abweisen, Bewertung erfassen, Besucherseite
   ohne interne Anmerkung pruefen und Wert im Versicherungsreport finden;
6. Einzel-Druckblatt, gefilterte Druckliste und heruntergeladene CSV-Datei auf
   die erwarteten Exponatdaten pruefen;
7. Erfasser-Konto anlegen, Einladungslink einloesen, Passwort selbst setzen,
   anmelden, fehlende Adminrechte pruefen, Konto deaktivieren, die dadurch
   ungueltige Sitzung mit 401 nachweisen und das Konto wieder loeschen.

Die Szenarien laufen absichtlich mit einem Worker. Sie veraendern gemeinsame
Kataloge und pruefen damit auch deren sofortige Aktualisierung in anderen
Masken; parallele Ausfuehrung wuerde diese fachliche Abhaengigkeit verdecken.
Das regulaere lokale Backend verwendet wie der Code-Default 60 allgemeine
Requests pro Minute. Der Runner erstellt dasselbe Backend fuer die Dauer der
Browser-Suite mit `docker-compose.e2e.yml` und einem Limit von 600 neu, weil
alle Browser-Requests ueber dieselbe Frontend-Proxy-IP eintreffen. Im
`finally`-Block stellt er die regulaere Konfiguration auch nach Fehlern wieder
her. Die festen, deutlich niedrigeren Grenzen fuer Login, Token und Mail werden
vom Override nicht veraendert. Das allgemeine Limit selbst wird separat durch
den PHP-Integrationstest `rate_limit.php` geprueft.

Der Docker-Runner benötigt keine lokale Node- oder Browserinstallation:

```powershell
pwsh src/scripts/run-e2e.ps1
```

`run-e2e.ps1` erzeugt über das CLI-only-Fixture
`src/api/tests/e2e/fixture.php` ein zufälliges Passwort für das reservierte
Konto `playwright_e2e`, reicht es nur als Prozessumgebung an den einmaligen
Playwright-Container weiter und raeumt in `finally` alle E2E-Konten, Exponate,
Beilagendateien und Katalogwerte hart auf. E2E-Daten tragen reservierte
Praefixe (`playwright_e2e`, `[PLAYWRIGHT-E2E]`, `e2e_`).

Die Suite läuft nie gegen die Entwicklungsdatenbank. `docker-compose.e2e.yml`
setzt für das Backend `MUSEUM_DB_NAME=museum_e2e` und
`MUSEUM_PROJECT_ROOT=/tmp/museum-e2e`. `fixture.php prepare` baut diese
Datenbank aus `01_ddl.sql` bis `04_beilagen.sql` und die Ablage bei jedem Lauf
frisch auf. Dafür reicht der Runner `MUSEUM_DB_ROOT_PASSWORD` aus `.env` als
`MUSEUM_TEST_DB_ROOT_PASS` nur über die Prozessumgebung weiter und entfernt den
Wert direkt nach dem Aufbau. Das Fixture verweigert jede andere Datenbank als
`museum_e2e`. `museum_v2`, `uploads/` und `backups/` bleiben unberührt, auch der
gemeinsame Pausengame-Highscore. Die Integrationstests nutzen getrennt davon
`museum_test`. Echter Mailversand gehört nicht zum Testumfang.

Fehler-Screenshots und Traces landen in `src/client/test-results/`, der
HTML-Bericht in `src/client/playwright-report/`; beide Verzeichnisse sind von
Git ausgeschlossen. Für lokale Fehlersuche mit installiertem Node und
Playwright-Browser stehen außerdem zur Verfügung:

```powershell
# Backend auf die E2E-Datenbank umschalten (sonst verweigert die Fixture)
docker compose -f docker-compose.yml -f docker-compose.e2e.yml up -d --force-recreate backend

Set-Location src/client
npx playwright install chromium  # einmalig
npm run test:e2e
npm run test:e2e -- --headed      # Browserablauf sichtbar beobachten
npm run test:e2e:ui

# Danach zurück auf museum_v2
Set-Location ../..
docker compose up -d --force-recreate backend
```

Das öffentliche Dino-Pausengame besitzt zusätzlich eine datenbankfreie
Standalone-Suite und eine gezielte Museum-Integration. Für die Desktop-,
Touch- und Mobile-Matrix werden lokal Chromium und WebKit benötigt:

```powershell
Set-Location src/client
npx playwright install chromium webkit  # einmalig
npm run verify:dino
npm run test:pausengame:e2e              # Backend mit docker-compose.e2e.yml, siehe oben
```

`test:pausengame:e2e` verwendet dieselbe Playwright-Konfiguration und damit die
E2E-Fixture. Das Backend muss dafür wie oben auf `museum_e2e` umgeschaltet sein.

Die öffentliche Museum-Route lautet `/archiv/pausengame`. Das identische
Standalone-Spiel ist in Entwicklung, Preview und Deployment direkt unter
`/archiv/dino/` sowie `/archiv/dino/index.html` erreichbar und benötigt weder
Login noch Datenbank-Fixture. Dino-Ergebnisse werden getrennt unter
`test-results/dino/` und `playwright-report/dino/` abgelegt.

Der Docker-Lauf ist immer headless. `--headed` und der UI-Modus sind fuer den
lokalen Lauf gedacht, weil das Browserfenster des Linux-Testcontainers nicht
auf den Windows-Desktop durchgereicht wird.

Vor C-Tests auf einer bereits bestehenden v2-Datenbank einmalig die idempotente Migration anwenden:

```powershell
Get-Content -Raw src/database/v2/04_beilagen.sql | docker compose exec -T mariadb sh -lc 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" museum_v2'
```

Der Reparaturjob läuft standardmäßig als Dry-run. Erst `--apply` führt die protokollierten Reparatur- und Aufräumoperationen aus. `-u www-data` sorgt dafür, dass wiederhergestellte Beilagenverzeichnisse dem Webbenutzer gehören und spätere Uploads nicht aussperren:

```powershell
docker compose exec -T -u www-data -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/bin/beilagen-pruefen.php
docker compose exec -T -u www-data -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/bin/beilagen-pruefen.php --apply
docker compose exec -T -u www-data -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/bin/beilagen-pruefen.php --vollpruefung
```

Der Nachtlauf fasst Konsistenzreport, Backup-Dump und Aufräumjob zusammen. Das Ziel muss auf einen gemounteten Pfad zeigen, sonst verschwindet der Dump mit dem Container:

```powershell
docker compose exec -T -u www-data -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/bin/nachtlauf.php --ziel=/var/www/html/uploads/.nachtlauf
docker compose exec -T -u www-data -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/bin/nachtlauf.php --ziel=/var/www/html/uploads/.nachtlauf --apply
```

Ein unabhaengiger, versionierter Snapshot aus Datenbank und Beilagen wird auf
dem Arbeitsplatz unter `backups/` erzeugt. Für die Produktivsysteme werden
beide Profile nur für diesen einmaligen Containerlauf auf `remote` gesetzt:

```bash
docker compose run --rm -T -e MUSEUM_DB_PROFILE=remote -e MUSEUM_DB_HOST= -e MUSEUM_DB_PORT= -e MUSEUM_DB_NAME= -e MUSEUM_DB_USER= -e MUSEUM_DB_PASS= -e MUSEUM_STORAGE_PROFILE=remote backend php api/bin/speicher-snapshot.php --ziel=/var/www/html/backups --aufbewahrung=90
```

Die leeren `MUSEUM_DB_*`-Argumente sind erforderlich: Der lokale
Compose-Dienst setzt diese Werte fuer MariaDB, und Umgebungsvariablen haben in
`pdo.php` Vorrang vor `config/db.remote.php`. Ohne die explizite Leerung
wuerde ein vermeintlicher Remote-Lauf unbemerkt die lokale Datenbank sichern.

Jeder Ordner `museum-snapshot-JJJJMMTT-HHMMSS` ist ein vollständiger,
eigenständiger Stand. `manifest.json` enthält SHA-256 und Größe von
`database.sql` sowie jeder Beilage. Erst nach vollständiger Prüfung wird der
Ordner atomar sichtbar; fehlende oder veränderte Dateien verwerfen den Lauf.
Die Rotation entfernt ausschließlich entsprechend benannte Snapshots mit
gültigem Manifest. Das Ziel muss auf einem gesicherten Datenträger außerhalb
des Webservers liegen.

Jeder gestartete Versuch schreibt daneben sofort ein
`snapshot-lauf-<zeitstempel>-<id>.json` und aktualisiert es atomar auf `ok`
oder `error`. Damit bleiben auch abgebrochene Läufe sichtbar. Ein gar nicht
gestarteter Wochenlauf kann naturgemäß kein eigenes Protokoll schreiben; das
muss der betriebliche Kalender beziehungsweise eine externe Erinnerung
erkennen.

Der betriebliche Runner fasst diese Kommandos mit einem auswertbaren Exit-Code
und einem eigenen atomaren Laufprotokoll unter `backups/betrieb/` zusammen.
`weekly` erstellt den vollständig geprüften Snapshot; `monthly` führt danach
zusätzlich die explizite Vollprüfung aller aktiven Beilagen aus. Der Planmodus
kontaktiert weder Datenbank noch WebDAV:

```powershell
pwsh -File src/scripts/run-storage-maintenance.ps1 -Mode weekly -PlanOnly
pwsh -File src/scripts/run-storage-maintenance.ps1 -Mode auto
pwsh -File src/scripts/run-storage-maintenance.ps1 -Mode monthly
```

World4You blockiert den direkten externen MySQL-Zugriff standardmäßig. Der
Docker-Runner kann den produktiven Snapshot deshalb nicht vom Arbeitsplatz
aus erzeugen. Nach Freischaltung des SSH-Public-Keys verwendet die
Produktionsumgebung stattdessen den providerseitigen Runner: PHP läuft auf dem
Webserver und erreicht dort die Datenbank, anschließend werden Snapshot und
Laufprotokoll per SCP nach `backups/world4you/` geladen. Der Download wird
vollständig gegen Größe und SHA-256 aus `manifest.json` geprüft.

```powershell
pwsh -File src/scripts/run-world4you-maintenance.ps1 -Mode weekly -PlanOnly
pwsh -File src/scripts/run-world4you-maintenance.ps1 -Mode monthly
```

Die für diese Installation geprüften Vorgaben (Host, Benutzer, Port,
Anwendungs- und Sicherungspfad sowie `php83`) sind sichere Standardparameter
des Skripts. Der private Schlüssel bleibt ausschließlich unter
`%USERPROFILE%\.ssh\museum_world4you_rsa`; er wird weder hochgeladen noch
versioniert. Abweichende Werte lassen sich als Parameter übergeben. Für die
Windows-Aufgabenplanung ist `run-world4you-maintenance.ps1 -Mode auto` zu
verwenden. Der Docker-Runner bleibt für lokale und für Providerumgebungen mit
extern erreichbarer Datenbank erhalten.

Exit-Code 0 bedeutet einen fehlerfreien Lauf ohne Befund. Exit-Code 1 steht
für einen fehlgeschlagenen Snapshot oder Prüfschritt; Exit-Code 2 bedeutet,
dass die Vollprüfung korrekt beendet wurde, aber mindestens einen Befund
enthält. Das Laufprotokoll trägt dann `status: warning` und nennt die Anzahl.
Das Skript verlangt über `#requires` ausdrücklich PowerShell 7 oder neuer;
`powershell.exe` 5.1 bricht dadurch sofort mit einer verständlichen
Versionsmeldung ab. Verwenden Sie `pwsh.exe`.

Eine exklusive Sperre auf `backups/betrieb/.speicherbetrieb.lock` verhindert,
dass Aufgabenplanung und manueller Start gleichzeitig dieselben Remote-Daten
übertragen. Der zweite Aufruf beendet sich mit Exit-Code 1 und
`storage_maintenance_already_running`. Die kleine Lockdatei bleibt absichtlich
liegen; entscheidend ist die nur während des Laufs gehaltene Dateisperre, die
nach einem Prozessabsturz automatisch frei wird.

Festgelegter Zeitplan für die Windows-Aufgabenplanung: jeden Samstag um 20:00
Uhr `-Mode auto`. Der Runner wählt am ersten Samstag eines Monats `monthly`,
sonst `weekly`; dadurch laufen nicht versehentlich beide Varianten. Der Rechner
muss laufen und Docker Desktop muss bereit sein. Ein Exit-Code ungleich null
oder ein fehlendes neues `speicherbetrieb-*.json` wird am folgenden Arbeitstag
geprüft. Exit-Code 2 ist dabei kein technischer Abbruch, verlangt aber eine
fachliche Sichtung. Der erste echte Lauf fand am 15.08.2026 statt und endete
mit `status: ok`; der reguläre wöchentliche Termin läuft seither nach Plan.

In der Aufgabenplanung genügt eine wöchentlich samstags gestartete Aktion:
Programm `pwsh.exe`, Argumente
`-NoProfile -File D:\projects\archiv\src\scripts\run-storage-maintenance.ps1 -Mode auto`.
Nach einem Umzug des Repositories muss nur dieser absolute Pfad angepasst
werden; der Runner bestimmt Arbeits- und Backupverzeichnis selbst.

Vor einer Wiederherstellung wird ein Snapshot in ein neues, leeres Ziel
bereitgestellt und dabei erneut vollständig geprüft:

```bash
docker compose run --rm -T backend php api/bin/snapshot-bereitstellen.php --quelle=/var/www/html/backups/museum-snapshot-JJJJMMTT-HHMMSS --ziel=/var/www/html/backups/restore-test
```

Danach `restore-test/database.sql` in eine **leere** Datenbank importieren und
`restore-test/beilagen/` in den konfigurierten Speicher zurückspielen. Niemals
in eine laufende Installation hineinmischen. Der Integrationstest dafür legt
ein PNG und ein PDF samt Datenbankzeilen an, importiert den Dump in eine leere
MariaDB und vergleicht anschließend Datenbank- und Dateiprüfsummen:

```powershell
$rootLine = Get-Content .env | Where-Object { $_ -match '^MUSEUM_DB_ROOT_PASSWORD=' } | Select-Object -First 1
$rootPass = ($rootLine -split '=', 2)[1]
docker compose exec -T -u www-data -e MUSEUM_TEST_DB_ROOT_PASS=$rootPass backend php /var/www/html/src/api/tests/run.php --include-snapshot --filter=snapshot_restore
```

Der Lauf schreibt `nachtlauf-<Zeitstempel>.json`, den Dump und dessen SHA-256-Datei. Die Rotation (`--aufbewahrung`) fasst ausschliesslich diese drei eigenen Namensmuster an; fremde Dateien im Zielverzeichnis bleiben erhalten. Er bricht mit Exit-Code 1 ab, wenn der Dump nicht jede Tabelle **und** jede View enthält. Stichprobe der Wiederherstellung in eine Wegwerf-Datenbank:

```powershell
$dump = '/var/www/html/uploads/.nachtlauf/museum_v2-<Zeitstempel>.sql'
docker compose exec -T backend sh -lc "cat $dump" | docker compose exec -T -e "MYSQL_PWD=$rootPassword" mariadb sh -lc 'mariadb --user=root -e "DROP DATABASE IF EXISTS museum_v2_probe; CREATE DATABASE museum_v2_probe" && mariadb --user=root museum_v2_probe'
```

Erwartet werden danach 52 Tabellen und 4 Views; `museum_v2_probe` anschliessend wieder loeschen.

Reparaturjob und Integrationstests laufen im Container als `root`, Apache verarbeitet Uploads dagegen als `www-data`. Die Storage-Schicht hält neu angelegte Beilagenverzeichnisse, `uploads/.beilagen-operations.jsonl` und neue Cacheverzeichnisse gruppenschreibbar - beim Provider genügt das, weil FTP- und PHP-Benutzer dieselbe Gruppe teilen. Im Container tun sie das nicht: Ein Verzeichnis aus einem root-Lauf gehört `root:root`, und der nächste Upload scheitert mit `local_storage_permissions_failed` an einem 500er. Ist nur `uploads/.cache/` betroffen, fällt die Bildauslieferung sicher auf eine Tempdatei zurück; der Cache darf den Kernpfad nicht blockieren.

Dagegen wirken zwei Dinge. Erstens zieht der Backend-Entrypoint (`docker/backend/entrypoint.sh`) `uploads/` bei jedem Containerstart wieder auf `www-data`. Zweitens laufen alle Kommandos, die selbst in `uploads/` schreiben - der Beilagen-Integrationstest, `beilagen-pruefen.php` und `nachtlauf.php` - mit `-u www-data`, damit das Problem gar nicht erst entsteht. Wurde das doch einmal vergessen, genügt:

```powershell
docker compose exec -T backend sh -lc 'chown -R www-data:www-data /var/www/html/uploads && find /var/www/html/uploads -exec chmod g+w {} +'
```

`uploads/` ist im Docker-VHost vollständig per `Require all denied` gesperrt.
Die Anwendung liefert Beilagen ausschließlich über die authentifizierte API
aus; Journal, Cache und insbesondere Klartext-Dumps unter `.nachtlauf/` dürfen
niemals direkt per URL erreichbar sein. `apache_uploads.php` legt eine geheime
Probe ab und verlangt für den echten Apache-Abruf HTTP 403.

Frontend-, PHP-Integrations- und Playwright-Tests sind gruen. Ebenso erfolgreich
sind der PHP-Syntaxcheck des E2E-Fixtures, der ESLint-Lauf fuer die
Playwright-Dateien sowie der TypeScript-/Vite-Produktionsbuild. Die
Integrationstests decken unter anderem Abfrageplaene, Volltextsuche,
Versicherungsreport, Druck und CSV, Konsistenzpruefungen, Sicherungen und das
verlustfreie Schreiben gelesener Formulare ab.

Erstes Admin-Konto in `museum_v2` anlegen oder ein gesperrtes Admin-Konto reaktivieren, ohne das Passwort in Dateien oder Argumenten abzulegen:

```powershell
$securePassword = Read-Host 'Neues Admin-Passwort' -AsSecureString
$credential = [PSCredential]::new('admin', $securePassword)
$env:MUSEUM_ADMIN_PASSWORD = $credential.GetNetworkCredential().Password
$env:MUSEUM_ADMIN_EMAIL = 'admin@example.invalid'
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 -e MUSEUM_ADMIN_PASSWORD -e MUSEUM_ADMIN_EMAIL backend `
  php /var/www/html/src/api/bin/create-admin.php
Remove-Item Env:MUSEUM_ADMIN_PASSWORD
Remove-Item Env:MUSEUM_ADMIN_EMAIL
```

Optional können `MUSEUM_ADMIN_USERNAME` und `MUSEUM_ADMIN_DISPLAY_NAME` gesetzt werden. Der Befehl verweigert andere Datenbanken als `museum_v2` und gibt das Passwort nie aus.

Manuell pruefen: Anwendung und Login/Logout, CSRF-geschuetztes Schreiben, CRUD, Medien-Upload und -Abruf sowie den ZIP-Vollbackup. Anschliessend `docker compose down`, erneut starten und sicherstellen, dass Daten und Uploads noch vorhanden sind.

## Datenbank-Backup und Wiederherstellung

Backup zuerst im Container erstellen und dann nach Windows kopieren:

```powershell
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$backupDir = Join-Path ([Environment]::GetFolderPath('MyDocuments')) 'MuseumArchivBackups'
New-Item -ItemType Directory -Force $backupDir | Out-Null
docker compose exec mariadb sh -lc 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --databases museum --routines --events --triggers --single-transaction --hex-blob > /tmp/museum-docker.sql'
$container = docker compose ps -q mariadb
docker cp "${container}:/tmp/museum-docker.sql" "$backupDir\museum-docker-$stamp.sql"
docker compose exec mariadb rm -f /tmp/museum-docker.sql
```

Zur Wiederherstellung eine gepruefte Datei wie im Migrationsabschnitt nach `/tmp/restore.sql` kopieren, die Zieldatenbank loeschen und die Datei als Root importieren. Vorher immer einen aktuellen Dump erstellen.

## Vollstaendiger Datenbank-Reset

> **Datenverlust:** Der folgende Befehl loescht das gesamte Docker-Datenbankvolume unwiderruflich. Nur nach ausdruecklicher Bestaetigung verwenden. `uploads/` wird nicht geloescht.

```powershell
docker compose down -v
docker compose up -d
```

Danach werden `src/database/v2/01_ddl.sql`, `02_seed.sql`, `03_verify.sql` und die idempotente Ergänzung `04_beilagen.sql` erneut ausgeführt. Das aktuelle DDL enthält die E-Mail-Authentifizierung vollständig und trägt die beiden bereits integrierten Migrationen in `schema_migration` ein. `03_verify.sql` prüft zusätzlich E-Mail-Spalten, Nullbarkeit, eindeutigen E-Mail-Index und Migrationsjournal.

Die Skripte legen die Zieldatenbank **nicht** selbst fest — sie kommt vom Aufruf. Unter Docker übernimmt das der MariaDB-Entrypoint über `MARIADB_DATABASE`. Von Hand oder beim Provider:

```powershell
mariadb -u<user> -p --database=<zieldatenbank> < src/database/v2/01_ddl.sql
```

Die Zieldatenbank muss vorher existieren und `utf8mb4 / utf8mb4_unicode_ci` verwenden. Enthält sie bereits Exponate, gibt `01_ddl.sql` eine Warnung mit deren Anzahl aus und läuft weiter — es bricht **nicht** ab. Ab dem ersten echten Datensatz gilt Data_Migration.md, Kap. 16.5: nur noch Vorwärtsmigrationen.

`04_beilagen.sql` ist für frische Datenbanken ein Leerlauf; die Spalte `datei_fehlt` steht seit C1 im DDL. Gebraucht wird es nur für v2-Bestände von davor. Auf dem Migrationsbranch muss `.env` dabei `MUSEUM_DB_NAME=museum_v2` enthalten; andernfalls zeigt das Backend nach dem Reset absichtlich noch auf das nicht neu aufgebaute Prototyp-Schema.

## Fehlerdiagnose

- Docker-Dienst: Docker Desktop starten; danach `Get-Service com.docker.service`, `docker version` und `wsl --status` pruefen.
- Portkonflikte: `Get-NetTCPConnection -State Listen | Where-Object LocalPort -in 3307,5175,8000` und den zugehoerigen Prozess ermitteln.
- DB nicht healthy: `docker compose ps mariadb`, `docker compose logs mariadb` und vollstaendige `.env`-Belegung pruefen. Bei einem bestehenden Volume greifen geaenderte Initialpasswoerter nicht rueckwirkend.
- Dateirechte: `docker compose exec backend id`, `docker compose exec backend ls -ld /var/www/html/uploads` und Windows-Schreibrechte des Ordners `uploads/` pruefen.
- HMR: `docker compose logs frontend`; bei Abhaengigkeitsproblemen `docker compose build --no-cache frontend` und nur das `frontend_node_modules`-Volume gezielt neu erstellen.

## Native Bereinigung

Abschlussstand vom 12. August 2026:

- PHP 8.2.30 (`PHP.PHP.8.2`) wurde erfolgreich mit WinGet deinstalliert. `Get-Command php` findet keine native Installation mehr. Die einzige verbliebene Datei `php.ini` wurde recoverbar in den per `GetFolderPath('MyDocuments')` ermittelten Ordner `MuseumArchivBackups\PHP-8.2.30-uninstall-remainder-*` verschoben; der tote Benutzer-PATH-Eintrag wurde entfernt.
- Das rohe MariaDB-Datenverzeichnis wurde zusaetzlich vollstaendig unter `MuseumArchivBackups\MariaDB-12.1.2-native-data-copy-*` gesichert (150.735.382 Bytes).
- MariaDB 12.1.2 ist noch registriert. Der stille MSI-Uninstall wurde mit Fehler 1730/Exit 1603 abgewiesen, weil die Codex-Sitzung nicht als Administrator laeuft. Daten, Binaries und Registrierung wurden dadurch nicht veraendert. Das MSI-Log liegt im externen Backup-Verzeichnis.
- IIS Express, Node.js/Codex und Docker Desktop wurden nicht veraendert.

Einmalig in einer **als Administrator gestarteten PowerShell** ausfuehren:

```powershell
$productCode = '{BA0C1296-950D-4856-B795-65EBCCCBF2D2}'
$process = Start-Process msiexec.exe -ArgumentList '/x', $productCode, '/qn', '/norestart' -Wait -PassThru
if ($process.ExitCode -notin 0, 3010) { throw "MariaDB-Uninstall fehlgeschlagen: $($process.ExitCode)" }
```

Falls `C:\Program Files\MariaDB 12.1` danach noch existiert, den Ordner nicht loeschen, sondern unter einem neuen Namen nach `MuseumArchivBackups` verschieben. Danach muessen `Get-Command mariadbd,mariadb -ErrorAction SilentlyContinue`, die Dienstsuche und Port 3306 erneut geprueft werden.

## Durchgefuehrte Abnahme

- `docker compose config`, Image-Build und Drei-Container-Start erfolgreich; MariaDB ist `healthy`.
- Anwendung, Vite-Client und Docker-Diagnose antworten mit HTTP 200.
- Frontend-, PHP-Integrations- und Playwright-E2E-Tests erfolgreich;
  TypeScript/Vite-Build ebenfalls gruen.
- Login, Session-Lesen, CSRF und Logout ueber den Vite-Proxy erfolgreich.
- Rueckgerollter DB-Schreibtest erfolgreich; migrierte Tabellenzahlen unveraendert.
- Bild-Upload, GD-Verarbeitung, Abruf und Loeschung ueber die echte API erfolgreich; Medienbestand danach wieder `0`.
- ZIP-Vollbackup ueber die API erfolgreich und extern auf gueltige ZIP-Signatur geprueft.
- Datenbankvolume und Upload-Bind-Mount ueberleben `docker compose down` und Neustart.

## World4You bleibt getrennt

Der lokale Stack ist keine Deployment-Umgebung. `npm run build` erzeugt weiterhin das ignorierte Paket in `dist/`. Es enthält neben Anwendung und API nun auch `database/v2/` mit DDL, Seed, Verifikation und Vorwärtsmigrationen. Reale `db.remote.php`, `webdav.remote.php` und `storage.profile.php` sind lokal/ignoriert; nur `*.example.php` wird versioniert. Das Deployment-Paket startet mit Remote-Datenbank, aber lokalem Dateispeicher. Für World4You ist `src/scripts/deploy-world4you.ps1` der bevorzugte Weg: Das Skript führt vor und nach dem Upload den read-only Schema-Preflight aus und lässt `config/` sowie `uploads/` unangetastet. Alle frueher eingecheckten FTP-, DB- und WebDAV-Zugangsdaten gelten als kompromittiert und muessen beim Provider gewechselt werden. Die Git-Historie wird bewusst nicht umgeschrieben.
