# Checkliste: Umzug von lokal (XAMPP) auf Remote-Server

Diese Checkliste basiert auf `docs/api.md`, `docs/database.md` und `docs/improvements-implementation.md`.

## 1) Vorbereitung lokal

- [ ] Lokale DB aktuell: Schema in `db/schema.sql` passt zum Ist-Stand (MariaDB/MySQL).
- [ ] Lokalen DB-User fuer Export/Backup pruefen (Leserechte auf `museum`).
- [ ] Optional: Seed-Daten nur fuer Dev (`db/seed.sql`, `db/seed1.sql` usw.) nicht fuer Produktion.
- [ ] Admin-Login pruefen (Default-Admin vorhanden, falls noch nicht geaendert).
- [ ] **WICHTIG**: Sicherstellen, dass sensible Dateien NICHT committed wurden:
  - [ ] `config/db.local.php` nicht im Git
  - [ ] `config/db.remote.php` nicht im Git
  - [ ] `.gitignore` ist korrekt konfiguriert

## 2) Daten exportieren (DB + Medien)

- [ ] Entweder Vollbackup ueber Admin-UI: `GET /api/v1/admin/full-backup` (enth. SQL + `uploads/`).
- [ ] Oder DB-Export ueber Admin-UI: `GET /api/v1/admin/db-export` (nur SQL).
- [ ] Alternativ: `mysqldump` lokal (falls UI-Export nicht genutzt wird).
- [ ] Sicherstellen, dass die `uploads/` Struktur erhalten bleibt: `/uploads/exponate/{exponat_id}/`.
- [ ] Export-Datei lokal speichern und Dateigroesse pruefen (nicht korrupt).

## 3) Remote-Server vorbereiten

### 3.1) Server-Anforderungen

- [ ] **PHP-Version**: Mind. PHP 8.0 (empfohlen: 8.2+)
- [ ] **PHP-Extensions** pruefen:
  - [ ] `pdo_mysql` (fuer Datenbankverbindung)
  - [ ] `session` (fuer Login/Logout)
  - [ ] `json` (fuer API-Responses)
  - [ ] `zip` (optional, fuer Vollbackup-Download)
  - [ ] `mbstring` (empfohlen)
  - [ ] `fileinfo` (fuer MIME-Type-Erkennung bei Uploads)
- [ ] **Web-Server**: Apache (mit mod_rewrite) oder nginx

### 3.2) Verzeichnisse und Datenbank

- [ ] Webroot anlegen: Ordner `museum/` auf dem Webserver.
- [ ] DB anlegen (Name z. B. `museum` oder wie in Config).
- [ ] DB-User anlegen und Rechte setzen (mind. SELECT/INSERT/UPDATE/DELETE, CREATE/ALTER fuer Deploys).
- [ ] Logs-Ordner erstellen, falls Logging genutzt wird (z. B. `/var/www/museum/logs`).
- [ ] `uploads/` Ordner erstellen (falls noch nicht vorhanden).
- [ ] **Session-Verzeichnis** pruefen (PHP muss Sessions schreiben koennen).

### 3.3) Web-Server-Konfiguration

#### Apache (.htaccess bereits vorhanden)
- [ ] `mod_rewrite` aktiviert
- [ ] `.htaccess` Dateien werden beachtet (`AllowOverride All`)
- [ ] Evtl. Base-Path in `.htaccess` anpassen (wenn nicht in `/museum/`)

#### nginx (falls genutzt)
- [ ] Rewrite-Regeln fuer API-Routing konfigurieren
- [ ] PHP-FPM korrekt konfiguriert
- [ ] Beispiel-Config:
  ```nginx
  location /museum/api/ {
      try_files $uri $uri/ /museum/api/index.php?$args;
  }
  ```

## 4) Datenbank importieren (remote)

- [ ] SQL importieren (aus `db-export` oder `database.sql` aus dem Vollbackup).
- [ ] Optional: Seed-Daten nur bei Bedarf importieren.
- [ ] Schnellcheck:
  - [ ] `SHOW TABLES;` (sollte 12 Tabellen zeigen: user, exponat, kategorie, ...)
  - [ ] `SELECT COUNT(*) FROM exponat;`
  - [ ] `SELECT COUNT(*) FROM user;` (mind. 1 Admin-User)
- [ ] **Test-Login-Daten pruefen**: Passwort-Hash des Admin-Users stimmt

## 5) Code und Dateien deployen (FTP/SFTP/Git)

### 5.1) Projektordner hochladen

- [ ] Projektordner `museum/` auf dem Webserver anlegen.
- [ ] Folgende Verzeichnisse hochladen:
  - [ ] `api/` (alle PHP-Dateien)
  - [ ] `ui/` (HTML, CSS, JS)
  - [ ] `uploads/` (falls Medien vorhanden, inkl. Unterordner)
  - [ ] `db/` (optional, falls Schema/Seed mitgeliefert werden soll)
  - [ ] `docs/` (optional)
  - [ ] `config/` (nur `db.example.php` und `db.remote.example.php`, **KEINE** `db.local.php` oder `db.remote.php`)

### 5.2) Dateirechte setzen

- [ ] `uploads/` muss vom Webserver beschreibbar sein:
  ```bash
  chmod -R 775 uploads/
  chown -R www-data:www-data uploads/  # oder entsprechender User
  ```
- [ ] `logs/` muss vom Webserver beschreibbar sein (falls Logging aktiv):
  ```bash
  chmod -R 775 logs/
  chown -R www-data:www-data logs/
  ```
- [ ] Session-Verzeichnis pruefen (meist `/var/lib/php/sessions` oder `/tmp`)

## 6) Konfiguration (remote)

### 6.1) Methode A: config/db.local.php (Empfohlen fuer einfachen Setup)

- [ ] Datei `config/db.local.php` auf dem Server erstellen (basierend auf `db.example.php`)
- [ ] Remote-Zugangsdaten eintragen:
  ```php
  return [
      'host' => 'mysqlsvr75.world4you.com',  // Dein Remote-Host
      'port' => '3306',
      'name' => '4221986db7',                 // Deine Datenbank
      'user' => 'sql2245435',                 // Dein User
      'pass' => 's8@+*8@4',                   // Dein Passwort
  ];
  ```
- [ ] **WICHTIG**: Diese Datei NICHT ins Git committen!
- [ ] Dateirechte: `chmod 600 config/db.local.php` (nur Owner lesbar)

### 6.2) Methode B: ENV-Variablen (Alternative)

Alternativ oder zusätzlich ENV-Variablen setzen (siehe `docs/api.md`):

**Datenbank (Pflicht):**
- [ ] `MUSEUM_DB_HOST` (z.B. `mysqlsvr75.world4you.com`)
- [ ] `MUSEUM_DB_PORT` (z.B. `3306`)
- [ ] `MUSEUM_DB_NAME` (z.B. `4221986db7`)
- [ ] `MUSEUM_DB_USER` (z.B. `sql2245435`)
- [ ] `MUSEUM_DB_PASS` (Dein DB-Passwort)

**Sicherheit (Empfohlen fuer Produktion):**
- [ ] `MUSEUM_DEBUG=0` (oder nicht gesetzt, keine Debug-Infos in Fehlermeldungen)
- [ ] `MUSEUM_FORCE_SECURE_COOKIES=1` (bei HTTPS-Setup)
- [ ] `MUSEUM_SESSION_SAMESITE=Lax` (oder `Strict`)

**Logging (Optional):**
- [ ] `MUSEUM_LOG_FILE=/var/www/museum/logs/api.jsonl`
- [ ] `MUSEUM_LOG_MAX_SIZE_MB=10`
- [ ] `MUSEUM_LOG_MAX_AGE_DAYS=30`

**Upload & Rate-Limiting (Optional):**
- [ ] `MUSEUM_MAX_UPLOAD_BYTES=10485760` (10 MB)
- [ ] `MUSEUM_RATE_LIMIT_PER_MINUTE=120`
- [ ] `MUSEUM_RATE_LIMIT_UPLOAD_PER_MINUTE=30`

**CORS (Falls Frontend auf anderer Domain):**
- [ ] `MUSEUM_CORS_ORIGINS=https://ihre-domain.de` (oder `*` fuer alle)
- [ ] `MUSEUM_CORS_CREDENTIALS=1` (falls Cookies gesendet werden)

### 6.3) Session-Konfiguration prüfen

- [ ] Session-Cookie-Name: `museum_session` (automatisch gesetzt)
- [ ] Session-Cookie-Path stimmt mit Installation ueberein (automatisch: `/museum/`)
- [ ] Sessions funktionieren (Test: Login durchfuehren)

## 7) Smoke-Tests nach Deploy

### 7.1) Basis-Funktionen

- [ ] **UI aufrufen**: `https://ihre-domain.de/museum/ui/`
- [ ] **API-Health-Check**: Browser-Entwickler-Tools → Network pruefen
- [ ] **Login als Admin** funktioniert
  - [ ] Username/Passwort eingeben
  - [ ] Nach Login: Admin-Button im Menue sichtbar?
  - [ ] Session bleibt bestehen (kein 401-Fehler beim Reload)
- [ ] **CSRF-Token** wird geladen (Browser-Konsole: keine CSRF-Fehler)

### 7.2) Content-Tests

- [ ] **Liste laden** funktioniert (`Suche & Liste`)
- [ ] **Details oeffnen** (Exponat anklicken)
- [ ] **Neues Exponat erstellen** (falls erlaubt)
- [ ] **Medien-Upload pruefen** (falls erlaubt)
  - [ ] Datei hochladen
  - [ ] Datei wird in `uploads/exponate/{id}/` gespeichert
  - [ ] Vorschau wird angezeigt

### 7.3) Admin-Funktionen

- [ ] **Admin-Bereich aufrufen** (Admin-Button)
- [ ] **Benutzerverwaltung**: Liste laden, Benutzer bearbeiten
- [ ] **DB-Export testen**: `GET /api/v1/admin/db-export`
- [ ] **Vollbackup testen** (optional): `GET /api/v1/admin/full-backup`

### 7.4) Sicherheit

- [ ] **Admin-Passwort ändern** (Default-Passwort nicht in Produktion nutzen!)
- [ ] **Logout funktioniert** (Session wird beendet)
- [ ] **HTTPS aktiv** (SSL-Zertifikat gueltig)
- [ ] **Secure-Cookies** gesetzt (bei HTTPS: Cookie-Flag `Secure` pruefen)

### 7.5) Browser-Cache

- [ ] **Browser-Cache leeren** nach Deploy (beim ersten Zugriff)
- [ ] Benutzer darauf hinweisen: `Ctrl + F5` (Hard-Refresh)

## 8) Betrieb/Monitoring (optional)

### 8.1) Logging & Monitoring

- [ ] **Log-Rotation** pruefen (falls `MUSEUM_LOG_FILE` gesetzt ist)
- [ ] **Fehler-Logs** pruefen (`logs/api.jsonl` oder PHP-Error-Log)
- [ ] **Disk-Space** fuer `uploads/` und `logs/` monitoren

### 8.2) Sicherheit & Performance

- [ ] **HTTPS erzwingen** (Provider-Settings + `MUSEUM_FORCE_SECURE_COOKIES=1`)
- [ ] **CORS korrekt setzen** (falls externe Clients zugreifen: `MUSEUM_CORS_ORIGINS`)
- [ ] **Rate-Limiting aktiv** (falls gewuenscht: `MUSEUM_RATE_LIMIT_PER_MINUTE`)
- [ ] **Backups einrichten** (automatische DB-Backups, z.B. täglich)
- [ ] **PHP-Version-Updates** im Auge behalten

### 8.3) Performance

- [ ] **PHP-Opcode-Cache** aktiv (OPcache empfohlen)
- [ ] **Gzip-Kompression** fuer statische Assets (CSS, JS)
- [ ] **Browser-Caching** fuer statische Assets konfigurieren

## 9) Troubleshooting

### Problem: "Cannot connect to database"
- [ ] `config/db.local.php` Zugangsdaten pruefen
- [ ] ENV-Variablen pruefen (falls genutzt)
- [ ] DB-Server erreichbar? (Firewall, IP-Whitelist)
- [ ] DB-User hat Rechte auf Datenbank

### Problem: "401 Unauthorized" nach Login
- [ ] Session-Verzeichnis beschreibbar?
- [ ] Session-Cookie-Path stimmt?
- [ ] Browser-Cookies aktiviert?
- [ ] Cookie-Domain/Path-Konfiguration pruefen

### Problem: "CSRF token missing/invalid"
- [ ] Sessions funktionieren? (siehe oben)
- [ ] CSRF-Token-Endpoint erreichbar: `/api/v1/auth/csrf-token`
- [ ] Browser-Cache leeren

### Problem: Admin-Button nicht sichtbar
- [ ] Login mit Admin-User? (Rolle: `admin`)
- [ ] Browser-Cache leeren (`Ctrl + F5`)
- [ ] JavaScript-Fehler in Browser-Konsole?

### Problem: Upload fehlschlägt
- [ ] `uploads/` Verzeichnis beschreibbar?
- [ ] `MUSEUM_MAX_UPLOAD_BYTES` nicht zu klein?
- [ ] PHP `upload_max_filesize` und `post_max_size` hoch genug?

## 10) Rollback-Plan

Falls etwas schief geht:

- [ ] **Backup vorhanden**: DB-Dump + `uploads/` Ordner
- [ ] **Alte Version** bereithalten (vorherigen Git-Commit)
- [ ] **Notfall-Admin-Zugang** (direkter DB-Zugriff, falls Login nicht funktioniert)

---

## Zusammenfassung der wichtigsten Schritte

1. ✅ Daten exportieren (DB + Uploads)
2. ✅ Server vorbereiten (PHP, Extensions, Verzeichnisse)
3. ✅ Code hochladen (ohne sensible Config-Dateien)
4. ✅ DB importieren
5. ✅ `config/db.local.php` auf Server erstellen
6. ✅ Dateirechte setzen (`uploads/`, `logs/`)
7. ✅ Login testen
8. ✅ Admin-Passwort ändern
9. ✅ HTTPS & Secure-Cookies aktivieren
10. ✅ Monitoring einrichten

**Viel Erfolg beim Deployment! 🚀**
