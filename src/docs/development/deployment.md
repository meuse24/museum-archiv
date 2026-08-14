# Deployment auf World4You

Stand: 13. August 2026 · Datenmodell v2

Die lokale Docker-Umgebung ist **keine** Deployment-Umgebung. Für den Provider
entsteht mit `npm run build` ein eigenständiges Paket in `dist/`, das per FTP
hochgeladen wird. Diese Anleitung beschreibt den vollständigen Weg
einschließlich Datenbank und erstem Admin-Konto.

---

## Voraussetzungen beim Provider

| Punkt | Anforderung |
|---|---|
| PHP | mindestens 8.1, empfohlen und getestet **8.2**. Im Kundenpanel einstellen. |
| PHP-Erweiterungen | `pdo_mysql`, `fileinfo`, `zip` (für das Vollbackup), `curl` |
| Apache | `mod_rewrite` aktiv (für die SPA-Weiterleitung in `.htaccess`) |
| Datenbank | MariaDB/MySQL mit **utf8mb4** und Collation `utf8mb4_unicode_ci` |
| Zugriff | FTP sowie phpMyAdmin (oder ein anderer SQL-Zugang) |

Der Datenbankname wird vom Provider vorgegeben (etwa `sql123456`). Das ist kein
Problem: Die SQL-Skripte legen keinen Namen mehr fest, sondern nehmen den beim
Aufruf gewählten.

---

## 1 · Zugangsdaten hinterlegen (einmalig, lokal)

`src/config/db.remote.php` mit den Werten aus der Providerverwaltung anlegen.
Vorlage ist `db.remote.example.php`:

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

Diese Datei ist von Git ausgeschlossen und gehört ausschließlich auf den
eigenen Rechner und den Webspace. Ebenso `src/config/webdav.remote.php`, falls
die Medienablage über WebDAV laufen soll. Die Auswahl erfolgt getrennt über
`src/config/storage.profile.php`; Vorlage ist
`storage.profile.example.php`. Der Build erzeugt diese Datei zunächst bewusst
mit `local`.

`src/config/debug.php` für den Produktivbetrieb auf `false` setzen — sonst
liefern Fehlermeldungen interne Details nach außen.

---

## 2 · Datenbank einrichten (einmalig)

In phpMyAdmin die Zieldatenbank auswählen und **in dieser Reihenfolge**
importieren:

1. `src/database/v2/01_ddl.sql` — 50 Tabellen und 4 Views (58 KB)
2. `src/database/v2/02_seed.sql` — alle Auswahllisten aus dem Excel-Sheet (20 KB)
3. `src/database/v2/03_verify.sql` — optional, prüft das Ergebnis (4 KB)

Das Verifikationsskript gibt eine Zeile mit `status = OK` aus und bricht
andernfalls mit einer Fehlermeldung ab. Erwartet werden 50 Tabellen, 4 Views,
180 Katalogwerte und 16 Dienstgrad-Zuordnungen.

> **Achtung bei einer Wiederholung.** `01_ddl.sql` beginnt mit `DROP TABLE`.
> Enthält die Datenbank bereits Exponate, gibt das Skript deren Anzahl als
> Warnung aus und löscht sie anschließend trotzdem. Ab dem ersten echten
> Datensatz gilt Data_Migration.md, Kap. 16.5: nur noch Vorwärtsmigrationen.

`04_beilagen.sql` wird nicht gebraucht — es rüstet eine Spalte nach, die im
DDL bereits enthalten ist.

---

## 3 · Paket bauen (lokal)

```powershell
docker compose exec -T frontend npm run build
```

Ohne Docker: `cd src/client && npm run build`.

Das Ergebnis liegt in `dist/`:

```
dist/
├── index.html          Anwendung
├── assets/             JavaScript und CSS
├── api/                REST-API (PHP)
├── config/             Zugangsdaten und Profil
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

**Der Basispfad ist fest auf `/archiv/` eingestellt.** Soll die Anwendung in
einem anders benannten Verzeichnis liegen, vor dem Build `VITE_BASE` setzen:

```powershell
$env:VITE_BASE = '/museum/'; docker compose exec -T frontend npm run build
```

---

## 4 · Hochladen (FTP)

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

Das Bootstrap-Skript verlangt eine Kommandozeile. Hat das Paket beim Provider
keinen SSH-Zugang, erzeugt man die Anweisung lokal und fügt sie in phpMyAdmin
ein — das Passwort verlässt dabei nie den eigenen Rechner, übertragen wird nur
der Hash.

```powershell
$env:MUSEUM_ADMIN_PASSWORD = '<gewaehltes Passwort>'
docker compose exec -T -e MUSEUM_ADMIN_PASSWORD backend `
  php /var/www/html/src/api/bin/create-admin.php --sql
$env:MUSEUM_ADMIN_PASSWORD = ''
```

Ausgegeben wird ein `INSERT INTO benutzer …`, das in phpMyAdmin gegen die
Zieldatenbank ausgeführt wird. Passwortregeln: mindestens 8 Zeichen mit
Buchstaben und Ziffern. Optional lassen sich `MUSEUM_ADMIN_USERNAME` und
`MUSEUM_ADMIN_DISPLAY_NAME` setzen.

Mit SSH-Zugang geht es direkt:

```bash
MUSEUM_ADMIN_PASSWORD='…' php api/bin/create-admin.php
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
| Menü → Kataloge | 24 pflegbare Listen |
| Ein Exponat anlegen | erhält `EXP-JJJJ-0001` |
| Eine Beilage hochladen | erscheint und lässt sich herunterladen |
| Beilagen-URL direkt aufrufen | **403 Forbidden** — die Sperre greift |
| Druckblatt und CSV-Export | öffnen sich |

Schlägt der Katalogaufruf fehl, liegt es fast immer an einem der drei Punkte:
`config/db.remote.php` unvollständig, `config/db.profile.php` nicht auf
`remote`, oder die Datenbank ist leer.

---

## 7 · Laufender Betrieb

**Sicherung.** Ohne SSH über die Anwendung: Menü → Admin → SQL-Export
beziehungsweise Vollbackup. Mit SSH lässt sich der Nachtlauf einrichten, der
Konsistenzreport, geprüften Dump und Aufräumjob in einem Durchgang erledigt:

```bash
php api/bin/nachtlauf.php --ziel=/pfad/ausserhalb/des/webverzeichnisses --apply
```

Das Zielverzeichnis sollte **nicht** im Webverzeichnis liegen — ein Dump
enthält alle Daten im Klartext.

Im WebDAV-Betrieb reicht das Vollbackup aus der Oberfläche nicht: Es enthält
dann absichtlich nur die Datenbank. Der vollständige Dateistand wird deshalb
vom Arbeitsplatz aus als unabhängiger Snapshot gesichert. Der genaue Docker-
Aufruf, die 90-Tage-Aufbewahrung und der Restore-Test mit leerer MariaDB, PNG
und PDF stehen in `docker.md`. Ein Snapshot gilt nur dann als erfolgreich,
wenn `manifest.json` vorhanden ist und der Lauf mit `status: ok` endet. Das
Backupziel muss außerhalb des Webservers liegen und selbst gesichert werden.
Jeder gestartete Versuch hinterlässt zusätzlich ein atomar aktualisiertes
`snapshot-lauf-*.json`, auch bei einem Fehler. Das Ausbleiben eines geplanten
Laufs muss weiterhin organisatorisch oder extern überwacht werden.

**Aktualisierung.** Neues Paket bauen, dann `index.html`, `assets/` und `api/`
hochladen. `config/` und `uploads/` bleiben unberührt. Ändert sich das
Datenbankschema, gehört ab dem ersten echten Datensatz eine Vorwärtsmigration
dazu — kein erneuter Lauf von `01_ddl.sql`.

**Zugangsdaten.** Alle früher einmal eingecheckten FTP-, Datenbank- und
WebDAV-Zugangsdaten gelten als kompromittiert und müssen beim Provider
gewechselt werden.
