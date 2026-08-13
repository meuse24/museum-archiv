# Docker-Entwicklungsumgebung

Stand: 12. August 2026

## Zielbild

Die lokale Anwendung laeuft ausschliesslich in drei Linux-Containern unter Docker Desktop:

| Dienst | Image/Laufzeit | Aufgabe | Host-Port |
| --- | --- | --- | --- |
| `frontend` | Node 24 Alpine | React/Vite mit HMR | `5175` |
| `backend` | PHP 8.2 + Apache | REST-API und lokale Medien | `8000` |
| `mariadb` | MariaDB 12.1 | Datenbank | `3307` |

Intern verbindet sich PHP mit `mariadb:3306`. Das Frontend leitet `/api`, `/archiv/api` und `/uploads` an `http://backend` weiter. Der lokale Stack setzt immer `MUSEUM_DB_PROFILE=local` und kontaktiert weder World4You noch Remote-WebDAV.

Compose reicht `MUSEUM_DB_NAME` zusätzlich als `VITE_DATA_MODEL` an das Frontend weiter. Bei `museum_v2` öffnet `/exponate/neu` den dreistufigen v2-Wizard; bei `museum` bleibt die bisherige Erfassungsmaske aktiv. Für gezielte Migrationstests ist der Wizard unabhängig davon unter `/exponate/neu-v2` erreichbar.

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

Noch offen:

- MariaDB 12.1.2 in einer als Administrator gestarteten PowerShell deinstallieren; der Befehl steht unter [Native Bereinigung](#native-bereinigung).
- Alle frueher eingecheckten World4You-Zugangsdaten beim Provider rotieren und danach WebDAV/Deployment produktiv abnehmen.

Diese offenen Punkte verhindern den lokalen Docker-Betrieb nicht. Die native MariaDB ist inaktiv und Port 3306 bleibt frei.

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
docker compose exec frontend npm test
docker compose exec frontend npm run build
docker compose exec backend sh -lc 'find /var/www/html/src -name "*.php" -print0 | xargs -0 -n1 php -l'
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/database.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/detailtypen.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/nummernkreis.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/benutzer.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/kataloge.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/katalogverwaltung.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/katalog_zusammenfuehren.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/exponat_service.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/exponat_http.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/abschlussvalidator.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/serienerfassung.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/beilagen.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/exponat_liste.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/exponat_suche.php
docker compose exec backend php -m
```

Vor C-Tests auf einer bereits bestehenden v2-Datenbank einmalig die idempotente Migration anwenden:

```powershell
Get-Content -Raw src/database/v2/04_beilagen.sql | docker compose exec -T mariadb sh -lc 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" museum_v2'
```

Der Reparaturjob läuft standardmäßig als Dry-run. Erst `--apply` führt die protokollierten Reparatur- und Aufräumoperationen aus:

```powershell
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/bin/beilagen-pruefen.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/bin/beilagen-pruefen.php --apply
```

Reparaturjob und Integrationstests laufen im Container üblicherweise als CLI-Benutzer, Apache verarbeitet Uploads dagegen als `www-data`. Die Storage-Schicht hält deshalb neu angelegte Beilagenverzeichnisse und `uploads/.beilagen-operations.jsonl` für beide Kontexte schreibbar. Der Beilagen-Integrationstest prüft diese Rechte; bei einem vor dieser Korrektur angelegten lokalen Verzeichnis kann einmalig `docker compose exec -T backend chmod -R a+rwX /var/www/html/uploads` erforderlich sein.

Stand nach D2: 17 Frontend-Testdateien mit 71 Tests, 14 v2-Integrationstests sowie der erweiterte echte HTTP-Test und der PHP-Syntaxcheck sind grün. Der D1-Test prüft die EXPLAIN-Pläne aller Filtergruppen und weist für jede beteiligte Tabelle einen Indexzugriff ohne `type=ALL` nach. Der D2-Test belegt den FULLTEXT-Zugriffsplan und den escaped `LIKE`-Fallback für Komposita; die Oberfläche behandelt auch die leere Ergebnisseite als abgeschlossene Pagination. Der Produktionsbuild ist erfolgreich. Der repo-weite ESLint-Lauf meldet weiterhin ausschließlich den bereits bestehenden Befund `react-hooks/set-state-in-effect` in `UploadMediaDialog.tsx`.

Erstes Admin-Konto in `museum_v2` anlegen oder ein gesperrtes Admin-Konto reaktivieren, ohne das Passwort in Dateien oder Argumenten abzulegen:

```powershell
$securePassword = Read-Host 'Neues Admin-Passwort' -AsSecureString
$credential = [PSCredential]::new('admin', $securePassword)
$env:MUSEUM_ADMIN_PASSWORD = $credential.GetNetworkCredential().Password
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 -e MUSEUM_ADMIN_PASSWORD backend `
  php /var/www/html/src/api/bin/create-admin.php
Remove-Item Env:MUSEUM_ADMIN_PASSWORD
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

Danach werden `src/database/v2/01_ddl.sql`, `02_seed.sql`, `03_verify.sql` und die idempotente Ergänzung `04_beilagen.sql` erneut ausgeführt. Auf dem Migrationsbranch muss `.env` dabei `MUSEUM_DB_NAME=museum_v2` enthalten; andernfalls zeigt das Backend nach dem Reset absichtlich noch auf das nicht neu aufgebaute Prototyp-Schema.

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
- 22 Frontendtests in 10 Testdateien, TypeScript/Vite-Build und PHP-Syntaxpruefung erfolgreich.
- Login, Session-Lesen, CSRF und Logout ueber den Vite-Proxy erfolgreich.
- Rueckgerollter DB-Schreibtest erfolgreich; migrierte Tabellenzahlen unveraendert.
- Bild-Upload, GD-Verarbeitung, Abruf und Loeschung ueber die echte API erfolgreich; Medienbestand danach wieder `0`.
- ZIP-Vollbackup ueber die API erfolgreich und extern auf gueltige ZIP-Signatur geprueft.
- Datenbankvolume und Upload-Bind-Mount ueberleben `docker compose down` und Neustart.

## World4You bleibt getrennt

Der lokale Stack ist keine Deployment-Umgebung. `npm run build` erzeugt weiterhin das ignorierte Paket in `dist/`. Reale `db.remote.php`- und `webdav.remote.php`-Dateien sind lokal/ignoriert; nur `*.example.php` wird versioniert. Alle frueher eingecheckten FTP-, DB- und WebDAV-Zugangsdaten gelten als kompromittiert und muessen bei World4You rotiert werden. Die Git-Historie wird bewusst nicht umgeschrieben.
