# Deployment auf World4You

Stand: 21. Dezember 2026 · Datenmodell v2 einschließlich E-Mail-Authentifizierung

Die lokale Docker-Umgebung ist **keine** Deployment-Umgebung. Für den Provider
entsteht mit `npm run build` ein eigenständiges Paket in `dist/`, das per SSH/SCP
oder manuell per FTP hochgeladen wird. Diese Anleitung beschreibt den vollständigen Weg
einschließlich Datenbank und erstem Admin-Konto.
Zur [Schritt-für-Schritt-Anleitung](initialisierung-und-deployment.md#teil-2--deployment-auf-world4you)
und zur [Live-Abnahme auf Staging](initialisierung-und-deployment.md#stand-der-live-abnahme).

---

## Voraussetzungen beim Provider

| Punkt | Anforderung |
|---|---|
| PHP | mindestens **8.2**; Produktion läuft mit PHP 8.3. Im Kundenpanel einstellen. |
| PHP-Erweiterungen | `pdo_mysql`, `mbstring`, `gd` und `exif` (Bild-Uploads, Demo-Archiv), `fileinfo`, `zip` (für das Vollbackup), `curl`, `openssl` (SMTP/STARTTLS) |
| Apache | `mod_rewrite` aktiv (für die SPA-Weiterleitung in `.htaccess`) |
| Datenbank | MariaDB/MySQL mit **utf8mb4** und Collation `utf8mb4_unicode_ci` |
| Zugriff | SSH mit SCP für das Skript oder FTP und phpMyAdmin für die manuelle Installation |

Der Datenbankname wird vom Provider vorgegeben (etwa `sql123456`). Das ist kein
Problem: Die SQL-Skripte legen keinen Namen mehr fest, sondern nehmen den beim
Aufruf gewählten.

---

## 1 · Zugangsdaten hinterlegen (einmalig, lokal)

### Deployment und Fernwartung

Die Datei `.env` im Projektstamm bleibt für Docker Compose reserviert.
Für beide World4You-Skripte eine eigene `.env.deployment` anhand von
`.env.deployment.example` anlegen. Vorhandene Zugangsdaten nicht überschreiben.
UTF-8 verwenden. Pro Zeile steht ein Schlüssel mit Gleichheitszeichen, der
Rest der Zeile ist der unveränderte Wert. Keine Shell-Ausdrücke verwenden.

- `DEPLOY_HOST`, `DEPLOY_PORT`, `DEPLOY_USER` und `DEPLOY_SSH_KEY` bestimmen den
  SSH-Zugang. Der private Schlüssel verbleibt außerhalb des Projektordners.
- `DEPLOY_REMOTE_ROOT`, `DEPLOY_BACKUP_ROOT` und `DEPLOY_PHP` bestimmen die
  absoluten Serverpfade und den PHP-Befehl. Explizite Skriptparameter haben Vorrang.
- `DEPLOY_URL` und `DEPLOY_ENVIRONMENT` beschreiben das erwartete Ziel.
  Das Deployment vergleicht `DEPLOY_ENVIRONMENT` mit `config/system.profile.php`
  auf dem Server und bricht bei einer Abweichung vor dem Umschalten ab. Ohne
  Serverprofil gilt `production`. Umgestellt wird der Server dadurch nicht.
- Die optionalen `FTPS_*`-Felder sind für einen separaten Dateizugang reserviert.
  Der automatisierte Transfer läuft weiterhin über SSH und SCP.

Beide Skripte mit `-PlanOnly` aufrufen, um die Einstellungen ohne Upload oder
Serververbindung zu prüfen. Das Deployment prüft dabei lokal den Schlüsselpfad.

### Betriebsmodus pro Installation

Die Vorlage `system.profile.example.php` auf dem Server bei Bedarf als
`config/system.profile.php` hinterlegen. Ohne Profil gilt außerhalb der lokalen
Docker-Entwicklung der geschützte Echtbetrieb. In `production` bleibt ein Reset
auch mit aktivierten Freigaben gesperrt.

Im Testbetrieb `environment` auf `staging` setzen. Für eine ausdrückliche
Reset-Freigabe müssen `allow_system_reset` und `require_backup` beide `true` sein.
Als `backup_root` ein vorhandenes, für PHP beschreibbares Verzeichnis außerhalb
des Webroots angeben. Darunter wird `systeminitialisierung/` angelegt. World4You
erlaubt Web-PHP per `open_basedir` nur `web/` und `tmp/`, der Ordner muss dort
also unter `/home/.sites/<…>/tmp/` liegen. Ob World4You `tmp/` automatisch
bereinigt, ist nicht geklärt. Die Sicherungen dort deshalb nach jeder
Initialisierung an einen dauerhaften Ort kopieren.
`allow_demo_data` schaltet zusätzlich Demo und JSON-Import frei.
Bei WebDAV kopiert die Initialisierung die zugehörigen Beilagen vor dem Reset
temporär in den geschützten Sicherungsordner. Zusätzlich zum ZIP wird dafür
freier Speicher in Größe der Beilagen benötigt. Dateien werden vor dem
Datenbank-Commit im ZIP geprüft. Erst danach werden gesicherte und unveränderte
Originale aus WebDAV entfernt. Beim manuellen Restore die gesicherten Dateien
unter `uploads/beilagen/` auch in den konfigurierten WebDAV-Bestand zurückspielen.
Für Tests eine eigene Datenbank und eine getrennte Medienablage verwenden.
Die normale Datensicherung und die Wartung bleiben in allen Betriebsarten
verfügbar. Datenbankmigrationen erfolgen weiterhin separat über die Kommandozeile.
Die Konfiguration wird beim SSH-Deployment nicht überschrieben.

### Anwendungskonfiguration

Auf dem Server unter `DEPLOY_REMOTE_ROOT/config/db.remote.php` die Werte aus
der Providerverwaltung eintragen. Als Vorlage dient lokal
`src/config/db.remote.example.php`.

```php
<?php
declare(strict_types=1);

return [
    'host' => 'sql.world4you.com',
    'port' => '3306',
    'name' => 'sql123456',
    'user' => 'sql123456',
    'pass' => '…',
];
```

Das Skript überträgt keine lokalen Datenbank-, Mail- oder WebDAV-Zugangsdaten.
Für WebDAV zusätzlich auf dem Server `config/webdav.remote.php` anlegen und
in `config/storage.profile.php` den Wert `'remote'` zurückgeben. Fehlt das
Speicherprofil bei der Erstinstallation, setzt das Skript `'local'`.
Eine vorhandene `config/debug.php` muss `false` zurückgeben.

Für den E-Mail-Versand außerdem `src/config/mail.remote.php` aus
`mail.remote.example.php` erstellen:

```php
<?php
declare(strict_types=1);

return [
    'host' => 'smtp.world4you.com',
    'port' => 587,
    'encryption' => 'starttls',
    'username' => 'vollstaendige-adresse@eigene-domain.at',
    'password' => '…',
    'from_email' => 'vollstaendige-adresse@eigene-domain.at',
    'from_name' => 'Museum-Archiv',
    'app_url' => 'https://eigene-domain.at/archiv',
];
```

Die Datei separat in `/archiv/config/mail.remote.php` übertragen, nie in ein
Release-Archiv oder Git aufnehmen und auf dem Server mit Rechten `600`
schützen. `app_url` muss auf den öffentlich erreichbaren Basispfad zeigen,
sonst führen Einladungs- und Reset-Links an die falsche Stelle.

---

## 2 · Datenbank einrichten (einmalig)

Bei der [Erstinstallation per SSH](initialisierung-und-deployment.md#einmalig-erste-installation)
genügt eine leere Datenbank mit den Rechten zum Anlegen von Tabellen, Views
und gespeicherten Prozeduren sowie zum Ausführen und Löschen der Prüfprozeduren.
`-InitialInstall` übernimmt den Import einschließlich Abschlussprüfung.

### Vorwärtsmigration E-Mail-Authentifizierung

Auf bestehenden Installationen niemals `01_ddl.sql` erneut importieren. Nach
einem verifizierten Snapshot werden über SSH nacheinander ausgeführt:

```bash
php83 api/bin/migrate-email-auth.php --plan
php83 api/bin/migrate-email-auth.php --apply=20260815_01_email_auth_expand
php83 api/bin/migrate-email-auth.php --backfill=/geschuetzter/pfad/admin-email.json
php83 api/bin/migrate-email-auth.php --apply=20260815_02_email_auth_enforce
php83 api/bin/migrate-email-auth.php --status
```

Die Backfill-Datei enthält ausschließlich
`{"username":"admin","email":"..."}`, wird nicht im Webverzeichnis abgelegt
und nach erfolgreicher Migration entfernt.

### Manuelle Erstinstallation ohne Deployment-Skript

In phpMyAdmin die leere Zieldatenbank auswählen und **in dieser Reihenfolge**
importieren:

1. `src/database/v2/01_ddl.sql` — 52 Tabellen und 4 Views
2. `src/database/v2/02_seed.sql` — alle Auswahllisten aus dem Excel-Sheet (20 KB)
3. `src/database/v2/03_verify.sql` — verpflichtende Abschlussprüfung

Das Verifikationsskript gibt eine Zeile mit `status = OK` aus und bricht
andernfalls mit einer Fehlermeldung ab. Erwartet werden 52 Tabellen, 4 Views,
181 Katalogwerte und 16 Dienstgrad-Zuordnungen. Zusätzlich prüft es die
E-Mail-Spalten der Benutzertabelle, den eindeutigen E-Mail-Index und die beiden
Einträge im Migrationsjournal. Ein Neuaufbau trägt die bereits im DDL
enthaltenen E-Mail-Migrationen automatisch in dieses Journal ein.

> **Achtung bei einer Wiederholung.** `01_ddl.sql` beginnt mit `DROP TABLE`.
> Enthält die Datenbank bereits Exponate, gibt das Skript deren Anzahl als
> Warnung aus und löscht sie anschließend trotzdem. Ab dem ersten echten
> Datensatz gilt Data_Migration.md, Kap. 16.5: nur noch Vorwärtsmigrationen.

`04_beilagen.sql` wird nicht gebraucht — es rüstet eine Spalte nach, die im
DDL bereits enthalten ist.

---

### Grenzen des automatischen Neuaufbaus

Das Deployment verwendet `api/bin/neuaufbau.php` beim Erstaufbau ohne Reset.
Der gemeinsame SQL-Parser in `api/src/sqlskript.php` verarbeitet auch die
wechselnden Trennzeichen der Prüfroutinen. Bei einem Fehler im Schemaaufbau
die bereits angelegten Objekte prüfen. DDL kann teilweise wirksam bleiben.

Die separaten CLI-Optionen `--vorschau` und `--sicherung` gehören zu einem
experimentellen Reset für Staging. Das PowerShell-Skript verwendet sie nicht.
Beide setzen `allow_system_reset` und `require_backup` voraus. Die Vorschau
listet den Umfang auf. **Der Sicherungsmodus ersetzt nach der Sicherung den
Datenbankbestand und löscht die erfassten WebDAV-Dateien.** Lokale Uploads
bleiben unberührt. Dieser Reset wurde beim Provider nicht erprobt.

## 3 · Paket bauen (lokal)

Auf einem frischen Rechner die Abhängigkeiten aus den beiden Lockdateien
installieren. In PowerShell im Projektordner beginnen.

```powershell
cd src/api
composer install --no-dev --optimize-autoloader
cd ../client
npm ci
cd ../..
```

Der Build bricht ab, wenn `src/api/vendor/autoload.php` fehlt; `vendor/` wird in
das Deployment-Paket kopiert. `config/mail.remote.php` wird separat auf dem
Server angelegt und bei späteren Uploads ebenso wie die übrige `config/`
ausgelassen. Zusätzlich verweigert die Build-Pipeline reale Dateien mit den
Endungen `.local.php` und `.remote.php`; im Paket liegen ausschließlich
bereinigte `*.example.php`-Vorlagen und die generierten Profil-/Debugdateien.

Das Deployment startet `npm run build` im Ordner `src/client` automatisch.
Wer das Paket separat bauen möchte, verwendet im Projektordner
`npm --prefix src/client run build` oder bei laufendem Docker-Frontend
`docker compose exec -T frontend npm run build`. Anschließend lässt sich
das geprüfte Paket mit `-SkipBuild` verwenden. Dafür wird lokal Node.js benötigt.

Das Ergebnis liegt in `dist/`:

```
dist/
├── index.html          Anwendung
├── assets/             JavaScript und CSS
├── api/                REST-API (PHP)
├── database/v2/        DDL, Seed, Verifikation und Vorwärtsmigrationen
├── config/             bereinigte Vorlagen und generierte Profile, keine Zugangsdaten
├── uploads/            Beilagen, mit Zugriffssperre
├── dino/ favicon.png logo.png
└── .htaccess           SPA-Weiterleitung
```

Der Build setzt zwei Dinge automatisch, die früher von Hand nötig waren:

- `config/db.profile.php` enthält im Paket **immer** `'remote'`. Die
  Entwicklungsfassung unter `src/config/` bleibt auf `'local'`.
- `config/storage.profile.php` enthält im Paket **immer** `'local'`. Erst nach
  Sicherung und WebDAV-Durchstich wird diese Datei bewusst auf `'remote'`
  gestellt; die Produktivdatenbank kann vorher bereits unabhängig laufen.
- `uploads/.htaccess` sperrt den direkten Zugriff auf die Dateien. Ausgeliefert
  werden Beilagen ausschließlich über die API, die Rechte prüft und den
  Downloadnamen aus der Objektnummer bildet.
- Das vollständige Datenbankpaket wird nach `dist/database/v2/` kopiert. Der
  Build bricht ab, wenn DDL, Verifikation oder eine E-Mail-Migration fehlt oder
  das DDL die verbindlichen E-Mail-Spalten und Indizes nicht enthält.

**Der Basispfad ist fest auf `/archiv/` eingestellt.** Soll die Anwendung in
einem anders benannten Verzeichnis liegen, vor dem Build `VITE_BASE` setzen:

```powershell
$env:VITE_BASE = '/museum/'; docker compose exec -T frontend npm run build
```

---

## 4 · Deployment über SSH oder FTP

### Empfohlen: geprüftes SSH-Deployment

Für die **Erstinstallation** auf vorbereitetem Webspace mit leerer Datenbank
zuerst das Ziel kontrollieren und dann die Installation ausführen.

```powershell
pwsh -File src/scripts/deploy-world4you.ps1 -InitialInstall -PlanOnly
pwsh -File src/scripts/deploy-world4you.ps1 -InitialInstall
```

Für **Updates** zuerst sichern, das Release prüfen und bei erfolgreicher
Prüfung dasselbe Paket aktivieren.

```powershell
pwsh -File src/scripts/deploy-world4you.ps1 -CheckOnly
pwsh -File src/scripts/deploy-world4you.ps1 -SkipBuild
```

| Schalter | Wirkung |
|---|---|
| `-PlanOnly` | zeigt nur lokale Einstellungen, keine Verbindung |
| `-CheckOnly` | prüft ein Update auf dem Server und verwirft den Upload wieder. Erfordert eine bestehende Installation und schließt `-InitialInstall` aus |
| `-InitialInstall` | Legt fehlende Profile und `uploads/.htaccess` an, richtet die leere Datenbank ein und erstellt das Admin-Konto |
| `-SkipBuild` | verwendet das vorhandene `dist/`, sofern Prüfsummen und Quellstand stimmen |
| `-SkipHttpCheck` | lässt die HTTPS-Prüfung aus, solange die Adresse noch nicht erreichbar ist |
| `-Rollback <Release-ID>` | prüft die Vorversion des letzten Deployments und stellt sie wieder her |
| `-Unlock <Release-ID>` | hebt die Sperre eines abgebrochenen Deployments auf |

Ablauf:

1. Der Build schreibt `dist/release.sha256` und `dist/quellstand.txt`. Fehlende,
   veränderte oder zusätzliche Dateien brechen vor der ersten Verbindung ab, bei
   `-SkipBuild` auch Quelländerungen seit dem Build, ob committet oder nicht.
   Der eingebaute Anwendungspfad (`VITE_BASE`) muss zu `DEPLOY_URL` passen.
   Aus `dist/uploads/` ist nur die `.htaccess` erlaubt.
2. Das Release landet unter `.deploy/<Release-ID>/neu/`. Der Ordner ist per
   `.htaccess` gesperrt, die laufende Anwendung bleibt unberührt.
   `.deploy/sperre` verhindert, dass zwei Deployments gleichzeitig laufen. Das
   gilt auch für `-CheckOnly` und `-Rollback`. Die Sperre gehört dem einzelnen
   Aufruf, auch zwei Rollbacks desselben Releases schließen sich aus.
3. Nur bei `-InitialInstall` prüft das Skript die Admin-Angaben und startet
   `api/bin/neuaufbau.php`. Nach Prüfung von Paket, PHP, Betriebsart, Konfiguration
   und leerer Medienablage entscheidet `SHOW TABLES` über den nächsten Schritt.
   - Leeres Ergebnis: Schema ohne `DROP TABLE` und `DROP VIEW` aufbauen,
     Grundkataloge importieren und `03_verify.sql` ausführen.
   - Tabellen oder Views vorhanden: Schema, leere Benutzer-, Exponat- und
     Beilagentabellen sowie den Grundbestand mit `03_verify.sql` prüfen.
     So kann die Installation nach einem abgeschlossenen Import fortgesetzt werden.
4. `api/bin/deployment-check.php` prüft im neuen Release Prüfsummen, PHP,
   Betriebsart, Konfiguration, Beilagensperre sowie alle Tabellen, Spalten,
   Views, Primärschlüssel, eindeutigen Indizes und Fremdschlüssel samt Löschregel aus
   `01_ddl.sql`. Abweichende Spaltentypen erscheinen nur unter `hinweise`, damit
   ein erweitertes Feld keinen Rollback verhindert. Nur die Erstinstallation
   prüft die Anzahl der Katalogwerte mit `03_verify.sql`. `gd` und `exif` sind
   Pflicht, solange die Bildkompression aktiv ist (Vorgabe). Mit
   `MUSEUM_IMAGE_COMPRESSION=0` verlangt nur der Testbetrieb noch `gd`. Geprüft
   wird das PHP der Kommandozeile.
   Liegen die Beilagen auf WebDAV, muss das Verzeichnis mit den hinterlegten
   Zugangsdaten erreichbar sein. Mit `-InitialInstall` darf es keine Dateien
   enthalten, vorhandene Ordner stören nicht. Auch `uploads/beilagen/` und die
   Tabellen für Exponate, Beilagen und Benutzer müssen dann leer sein. Schreibrechte zeigt erst die Abnahme.
   `migrate-email-auth.php --status` prüft zusätzlich die Details der
   E-Mail-Authentifizierung.
5. Umgeschaltet wird durch Umbenennen, `index.html` zuletzt. Das dauert
   Sekundenbruchteile, ist aber keine einzelne atomare Operation. Entfernte
   Dateien früherer Releases verschwinden dabei. Nur Assets der letzten sieben
   Tage bleiben für offene Browserfenster erhalten.
6. Konfiguration und Schema werden erneut geprüft, danach Startseite,
   Einstiegsskript und Katalog-API über HTTPS. Die Katalog-API muss vollständig
   gültiges JSON liefern, `.deploy/`, `config/`, `database/` und `uploads/`
   müssen mit 403 antworten. Bei einem Fehler stellt das Skript eine vorhandene
   Vorversion wieder her. Bei `-Rollback` ist eine fehlende Sperre nur eine Warnung, weil
   ältere Releases sie noch nicht mitbringen.
7. Nur bei der Erstinstallation legt `create-admin.php --nur-neu` das
   [Admin-Konto](#5--erstes-admin-konto-anlegen) an. Die temporäre Datei mit
   dem Passwort wird anschließend entfernt. Bei einem Abbruch bleiben
   Datenbank und Serverkonfiguration erhalten.

Anmeldung und Beilagen-Upload prüft das Skript nicht, weil es dafür Zugangsdaten
bräuchte und Testdaten im Archiv anlegen würde. Das bleibt Teil der
[Abnahme](#6--abnahme). Der Rollback betrifft nur Programmdateien, keine
Datenbankmigrationen. `config/` und `uploads/` werden nie überschrieben.

`-Rollback` gilt nur für das zuletzt aktivierte Release und nur, wenn es eine
Vorversion gibt, also nicht direkt nach der Erstinstallation. Die Vorversion wird
vor dem Umschalten gegen Konfiguration und Datenbank geprüft, danach über HTTPS.
Fällt sie durch, bleibt das bisherige Release aktiv oder wird wieder aktiviert.
Hat eine ältere Vorversion kein eigenes Prüfskript, prüft das aktive Release ihr
DDL gegen die Datenbank. Fehlt auch das DDL, wird der Rollback abgelehnt.

Reißt die Verbindung beim Umschalten ab und scheitert auch der automatische
Rollback, liegt die Vorversion unter `.deploy/<Release-ID>/alt/`. Die Meldung
nennt den passenden Aufruf. Bleibt nach einem Abbruch die Sperre stehen, nennt
das nächste Deployment ihre Release-ID. `-Unlock` führt ein halbes Umschalten
immer zur Vorversion, auch einen unterbrochenen Rollback. Ein vollständig
aktiviertes Release bleibt aktiv. Nur verwenden, wenn sicher kein Deployment mehr
läuft.

Wie eine Testinstallation für eine frische Erstinstallation geleert wird, steht in
[`initialisierung-und-deployment.md`](initialisierung-und-deployment.md#testinstallation-auf-null-zurücksetzen).

Den gesamten Ablauf prüft `pwsh -File src/scripts/test-deployment.ps1` gegen einen
nachgebauten Webspace, siehe [`docker.md`](docker.md#tests).

### Manueller Upload

Vor und nach einem manuellen Upload ist derselbe verpflichtende Preflight
auszuführen:

```bash
cd /home/.sites/128/site639/web/archiv
php83 api/bin/migrate-email-auth.php --status
php83 api/bin/deployment-check.php --umgebung=production
```

Nur zweimal `status: ok` erlaubt die Fortsetzung. Beide Skripte gehören zum
installierten Stand. Vor dem ersten Upload gibt es sie auf dem Server noch nicht.

Den **Inhalt** von `dist/` nach `/archiv/` auf dem Webspace übertragen.

- Übertragungsmodus **binär** (FileZilla: Übertragung → Übertragungstyp → Binär).
  Im ASCII-Modus werden Bilder und PDF beschädigt.
- Versteckte Dateien einblenden, sonst fehlen `.htaccess` und
  `uploads/.htaccess` (FileZilla: Server → Erzwinge Anzeigen versteckter Dateien).
- `uploads/` muss für den Webserver **schreibbar** sein: Rechte `755`,
  bei manchen Paketen `775`.

> **Bei jedem späteren Upload `config/` auslassen.** Dort liegen die
> Zugangsdaten und das Profil. Ein versehentliches Überschreiben mit einer
> unausgefüllten Fassung legt die Anwendung still. Ebenso `uploads/` nicht
> überschreiben — dort liegen die hochgeladenen Beilagen.

> **Einmalige Ausnahme für Installationen von vor dem getrennten
> Speicherprofil:** Fehlt auf dem Webspace noch `config/storage.profile.php`,
> würde die Ablage aus Kompatibilitätsgründen dem Remote-Datenbankprofil folgen.
> Deshalb genau einmal nur `dist/config/storage.profile.php` gezielt nach
> `/archiv/config/storage.profile.php` übertragen. Die Datei muss bis zur
> bewussten WebDAV-Umschaltung `return 'local';` enthalten. Danach gilt wieder
> uneingeschränkt: `config/` bei Aktualisierungen auslassen.

---

## 5 · Erstes Admin-Konto anlegen

Bei einer Erstinstallation mit `deploy-world4you.ps1 -InitialInstall` entsteht
das Konto automatisch. Die Angaben stehen in `src/config/admin.remote.php`,
Vorlage ist `admin.remote.example.php`. So beginnt jede Erstinstallation mit
demselben Konto. Die Datei enthält das Passwort im Klartext, bleibt deshalb auf
dem eigenen Rechner und ist von Git und Paket ausgeschlossen. Auf dem Server
liegt sie nur während der Installation in einem gesperrten Ordner. Eine spätere
Passwortänderung in der Anwendung wirkt nicht auf die Datei zurück.

Die folgenden Wege gelten ohne das Deployment-Skript oder für ein vergessenes
Passwort.

Das Bootstrap-Skript verlangt eine Kommandozeile. Hat das Paket beim Provider
keinen SSH-Zugang, erzeugt man die Anweisung lokal und fügt sie in phpMyAdmin
ein — das Passwort verlässt dabei nie den eigenen Rechner, übertragen wird nur
der Hash.

```powershell
$env:MUSEUM_ADMIN_PASSWORD = '<gewaehltes Passwort>'
$env:MUSEUM_ADMIN_EMAIL = '<persoenliche E-Mail-Adresse>'
docker compose exec -T -e MUSEUM_ADMIN_PASSWORD -e MUSEUM_ADMIN_EMAIL backend `
  php /var/www/html/src/api/bin/create-admin.php --sql
$env:MUSEUM_ADMIN_PASSWORD = ''
$env:MUSEUM_ADMIN_EMAIL = ''
```

Ausgegeben wird ein `INSERT INTO benutzer …`, das in phpMyAdmin gegen die
Zieldatenbank ausgeführt wird. Passwortregeln: mindestens 8 Zeichen mit
Buchstaben und Ziffern. Optional lassen sich `MUSEUM_ADMIN_USERNAME` und
`MUSEUM_ADMIN_DISPLAY_NAME` setzen.

Mit SSH-Zugang geht es direkt:

```bash
MUSEUM_ADMIN_PASSWORD='…' MUSEUM_ADMIN_EMAIL='…' php83 api/bin/create-admin.php
```

Das Skript prüft, ob die Datenbank das v2-Schema trägt, und verweigert sonst
den Dienst.

---

## 6 · Abnahme

| Prüfung | Erwartung |
|---|---|
| `https://<domain>/archiv/` | Anmeldemaske erscheint |
| Anmeldung mit dem Admin-Konto | gelingt |
| `https://<domain>/archiv/api/v1/kataloge/index.php?_path=zuordnungen` | JSON mit 8 Gruppen |
| Menü → Kataloge | 24 pflegbare Listen. Beim Anlegen erzeugt der Server den Code automatisch |
| Als Admin unter Grunddaten mit **+** einen Raum und eine Ablage anlegen | Übergeordneter Eintrag ist vorgewählt, neuer Wert wird übernommen. Katalogeinträge werden sofort gespeichert |
| In Staging eine zweite Epoche über **+** ergänzen und denselben Namen erneut eingeben | Erste Auswahl bleibt erhalten, **Vorhandenen übernehmen** wird angeboten |
| Als Admin eine Art in den Detaildaten und einen Schätzer bei Bewertungen ergänzen | Die Einträge sind ausgewählt und nach dem Speichern beim erneuten Öffnen vorhanden |
| Dieselben Formulare ohne Adminrechte öffnen | Bestehende Werte sind auswählbar, das **+** zur Katalogpflege fehlt |
| Ein Exponat anlegen | erhält `EXP-JJJJ-0001` |
| Eine Beilage hochladen | erscheint und lässt sich herunterladen |
| Beilagen-URL, `config/db.profile.php`, `database/v2/01_ddl.sql` direkt aufrufen | **403 Forbidden** — die Sperre greift |
| Angemeldet als Admin `api/v1/admin/index.php?_path=systemprofil` aufrufen | reines JSON mit der erwarteten `umgebung`, keine PHP-Warnung davor |
| Angemeldet als Admin `api/v1/admin/index.php?_path=webdav-health` aufrufen | `image_processing.ready` ist `true` |
| Druckblatt und CSV-Export | öffnen sich |

Schlägt der Katalogaufruf fehl, liegt es fast immer an einem der drei Punkte:
`config/db.remote.php` unvollständig, `config/db.profile.php` nicht auf
`remote`, oder die Datenbank ist leer.

---

## 7 · Laufender Betrieb

**Betriebsprotokoll.** Der Code wird zunaechst ohne aktive Logdatei
ausgerollt. Anschliessend `config/log.remote.example.php` als nicht deployte
`config/log.php` anlegen und den Pfad an das Hosting anpassen. Bei World4You
muss er wegen `open_basedir` unter `/home/.sites/128/site639/tmp/` liegen, aber
weiterhin ausserhalb des Webverzeichnisses. Empfohlen sind `0750` fuer das
Verzeichnis und `0640` fuer Log- und Lockdatei. Alternativ hat die
Laufzeitvariable `MUSEUM_LOG_FILE` Vorrang. Auf der eigenständigen Adminseite
„Betriebsprotokoll“ Schreibbarkeit und einen erwarteten `auth_login`-Eintrag
pruefen. Das eigene JSONL-Log rotiert taeglich beziehungsweise ab 10 MiB und
entfernt nur passende Archive nach 30 Tagen. Tiefe Diagnose bleibt SSH
vorbehalten. Zum Abschalten `config/log.php` entfernen; die Anwendung laeuft
ohne Dateilog weiter.

**Sicherung.** Ohne SSH über die Anwendung: Menü → Administration →
Datensicherung → Datenbanksicherung beziehungsweise Vollsicherung. Mit SSH lässt sich der Nachtlauf einrichten, der
Konsistenzreport, geprüften Dump und Aufräumjob in einem Durchgang erledigt:

```bash
php83 api/bin/nachtlauf.php --ziel=/pfad/ausserhalb/des/webverzeichnisses --apply
```

Das Zielverzeichnis sollte **nicht** im Webverzeichnis liegen — ein Dump
enthält alle Daten im Klartext.

Im WebDAV-Betrieb reicht das Vollbackup aus der Oberfläche nicht: Es enthält
dann absichtlich nur die Datenbank. Der vollständige Dateistand wird deshalb
vom Arbeitsplatz aus als unabhängiger Snapshot gesichert. Der genaue Docker-
Aufruf, die 90-Tage-Aufbewahrung und der Restore-Test mit leerer MariaDB, PNG
und PDF stehen in [`docker.md`](docker.md). Ein Snapshot gilt nur dann als erfolgreich,
wenn `manifest.json` vorhanden ist und der Lauf mit `status: ok` endet. Das
Backupziel muss außerhalb des Webservers liegen und selbst gesichert werden.
Jeder gestartete Versuch hinterlässt zusätzlich ein atomar aktualisiertes
`snapshot-lauf-*.json`, auch bei einem Fehler. Das Ausbleiben eines geplanten
Laufs muss weiterhin organisatorisch oder extern überwacht werden.

**Aktualisierung.** Bevorzugt `src/scripts/deploy-world4you.ps1` verwenden.
Beim manuellen Weg vor und nach dem Upload den Schema-Status prüfen, dann
`index.html`, `assets/`, `api/` und `database/` hochladen. `config/` und
`uploads/` bleiben unberührt. Ändert sich das Datenbankschema, gehört ab dem
ersten echten Datensatz eine Vorwärtsmigration dazu — kein erneuter Lauf von
`01_ddl.sql`.

**Zugangsdaten.** Alle frueher einmal eingecheckten FTP-, Datenbank-, WebDAV-
und SMTP-Zugangsdaten wurden beim Provider gewechselt. Am 20.08.2026 wurden
die vier aktuellen Passwoerter einzeln gegen alle lokal erreichbaren
Git-Objekte geprueft. Der Vergleich suchte jeweils nach Klartext,
URL-kodierter und Base64-kodierter Darstellung; fuer keines der aktuellen
Passwoerter wurde ein Treffer gefunden. Die Werte selbst wurden weder
protokolliert noch als Kommandozeilenargument uebergeben. Historische,
inzwischen ungueltige Zugangsdaten bleiben in alten Commits sichtbar und
gelten weiterhin als kompromittiert.
