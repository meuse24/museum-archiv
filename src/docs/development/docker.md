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

Noch offen:

- MariaDB 12.1.2 in einer als Administrator gestarteten PowerShell deinstallieren; der Befehl steht unter [Native Bereinigung](#native-bereinigung).

Diese offenen Punkte verhindern den lokalen Docker-Betrieb nicht. Die native MariaDB ist inaktiv und Port 3306 bleibt frei.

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
docker compose exec frontend npm test
docker compose exec frontend npm run build
docker compose exec backend sh -lc 'find /var/www/html/src -name "*.php" -print0 | xargs -0 -n1 php -l'
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/database.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/detailtypen.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/nummernkreis.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/benutzer.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/email_auth_http.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/kataloge.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/katalogverwaltung.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/katalog_zusammenfuehren.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/katalog_frische.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/exponat_service.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/exponat_http.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/besucherzugriff.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/abschlussvalidator.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/serienerfassung.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/sicherung.php
docker compose exec -T backend php /var/www/html/src/api/tests/integration/keine_festen_dbnamen.php
docker compose exec -T -u www-data -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/beilagen.php
docker compose exec -T backend php /var/www/html/src/api/tests/integration/bildkompression.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/wartung_cursor.php
docker compose exec -T backend php /var/www/html/src/api/tests/integration/storage_profile.php
docker compose exec -T backend php /var/www/html/src/api/tests/integration/php_limits.php
docker compose exec -T backend php /var/www/html/src/api/tests/integration/mediencache.php
docker compose exec -T backend php /var/www/html/src/api/tests/integration/webdav_download.php
docker compose exec -T backend php /var/www/html/src/api/tests/integration/speicherstatus.php
docker compose exec -T backend php /var/www/html/src/api/tests/integration/apache_uploads.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/exponat_liste.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/exponat_suche.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/wert_bericht.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/pruefliste.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/bericht_http.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/druck_export.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/ansicht_formular.php
docker compose exec -T -e MUSEUM_DB_NAME=museum_v2 backend php /var/www/html/src/api/tests/integration/nachtlauf.php
docker compose exec backend php -m
```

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
docker compose exec -T -u www-data -e MUSEUM_DB_NAME=museum_v2 -e MUSEUM_TEST_DB_ROOT_PASS=$rootPass backend php /var/www/html/src/api/tests/integration/snapshot_restore.php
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

Stand nach D7 und Review: Die lokale `.env` steht auf `museum_v2`, der regulaere Stack antwortet ohne Override. 18 Frontend-Testdateien mit 74 Tests und 20 v2-Integrationstests sind grün, ebenso der PHP-Syntaxcheck über alle Dateien und der Produktionsbuild. Der D1-Test prüft die EXPLAIN-Pläne aller Filtergruppen und weist für jede beteiligte Tabelle einen Indexzugriff ohne `type=ALL` nach. Der D2-Test belegt den FULLTEXT-Zugriffsplan und den escaped `LIKE`-Fallback für Komposita. Der D3-Test rechnet den Versicherungsreport gegen eine von Hand gebildete Kontrollsumme, der D4-Test prüft Einzelblatt, gefilterte Liste und CSV, der D5-Test erzeugt einen Konsistenzbefund und lässt ihn wieder verschwinden, der D6-Test verifiziert Report und Dump einschließlich aller 50 Tabellen und 4 Views, und der D7-Test schreibt ein gelesenes Formular verlustfrei zurück. Der repo-weite ESLint-Lauf ist ohne Befund; die frühere Meldung `react-hooks/set-state-in-effect` ist mit `UploadMediaDialog.tsx` entfallen.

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
- 140 Frontendtests in 26 Testdateien, TypeScript/Vite-Build und die vollständige PHP-Integrationssuite erfolgreich.
- Login, Session-Lesen, CSRF und Logout ueber den Vite-Proxy erfolgreich.
- Rueckgerollter DB-Schreibtest erfolgreich; migrierte Tabellenzahlen unveraendert.
- Bild-Upload, GD-Verarbeitung, Abruf und Loeschung ueber die echte API erfolgreich; Medienbestand danach wieder `0`.
- ZIP-Vollbackup ueber die API erfolgreich und extern auf gueltige ZIP-Signatur geprueft.
- Datenbankvolume und Upload-Bind-Mount ueberleben `docker compose down` und Neustart.

## World4You bleibt getrennt

Der lokale Stack ist keine Deployment-Umgebung. `npm run build` erzeugt weiterhin das ignorierte Paket in `dist/`. Es enthält neben Anwendung und API nun auch `database/v2/` mit DDL, Seed, Verifikation und Vorwärtsmigrationen. Reale `db.remote.php`, `webdav.remote.php` und `storage.profile.php` sind lokal/ignoriert; nur `*.example.php` wird versioniert. Das Deployment-Paket startet mit Remote-Datenbank, aber lokalem Dateispeicher. Für World4You ist `src/scripts/deploy-world4you.ps1` der bevorzugte Weg: Das Skript führt vor und nach dem Upload den read-only Schema-Preflight aus und lässt `config/` sowie `uploads/` unangetastet. Alle frueher eingecheckten FTP-, DB- und WebDAV-Zugangsdaten gelten als kompromittiert und muessen beim Provider gewechselt werden. Die Git-Historie wird bewusst nicht umgeschrieben.
