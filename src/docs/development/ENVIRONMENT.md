# Entwicklungsumgebung und Bereitstellung

Dieses Dokument beschreibt die lokale Entwicklungsumgebung, die Verzeichnisstruktur sowie den Build- und Veroeffentlichungsprozess. Es enthaelt auch die aktuellen Provider/FTP/DB-Details.

Stand: 2026-01-21

---

## 1) Umgebung (lokal)

**Plattform**
- Windows 10/11 (native, kein WSL)
- Projektpfad: `C:\projects\archiv`

**Frontend (Vite Dev Server)**
- Vite 7.3.1 mit React 19
- Dev Server: http://localhost:5175/archiv/
- Hot Module Replacement aktiv
- Proxy zu Backend: localhost:8000
- Starten: `cd src/client && npm run dev`

**Backend (PHP API)**
- PHP 8.2.30 Built-in Server
- Port: localhost:8000
- API-Endpunkte: `/api/v1/*`
- Starten: `cd src && php -S localhost:8000`
- DB-Profil: `local` (siehe `src/config/db.profile.php`)
- Medien-Speicher: `local` => `uploads/`

**Debug-Modus:**
- Standard: `config/debug.php` (true/false)
- Optional: Umgebungsvariable `MUSEUM_DEBUG` ueberschreibt die Datei

**Datenbank (lokal)**
- MariaDB 12.1.2 (Windows Service)
- Host: `localhost`
- Port: `3306`
- DB-Name: `museum`
- User: `root`
- Passwort: `b19evk`
- Service starten: `sc start MariaDB`
- Default Test-User: `admin / admin`

**Entwicklungstools**
- Node.js + npm (Frontend)
- PHP 8.2+ (Backend)
- MariaDB 12.1+ (Datenbank)
- Git
- Browser: Chrome/Edge/Firefox

---

## 2) Verzeichnisstruktur (wichtigste Ordner)

```
C:\projects\archiv
  /src              Entwicklung (versioniert)
    /client         React-Frontend (Quellcode)
    /api            PHP-API (REST)
    /lib            Shared PHP-Libs
    /config         DB-Configs (local/remote)
    /database       Schema & Seed
    /docs           Projektdokumentation
    /scripts        Build/Setup Scripts
  /dist             Build-Output + Deployment-Paket
  /uploads          Medien-Dateien (lokal)
```

**Hinweis:** Der Ordner `/dist` enthaelt das komplette Upload-Paket fuer den Webspace (Frontend + API + Lib + Config + Uploads).

---

## 3) DB-Profil (local/remote umschalten)

Die API liest das DB-Profil aus:
- `config/db.profile.php` **oder**
- Umgebungsvariable `MUSEUM_DB_PROFILE`

Zulaessige Werte: `local` oder `remote`.

**Medien-Speicher (abhaengig vom DB-Profil):**
- `local`: Medien in `uploads/`
- `remote`: Medien via WebDAV (API-Proxy fuer Downloads)

**Umschalten (manuell):**
Bearbeite `src/config/db.profile.php` und aendere den Return-Wert:
- `return 'local';` fuer lokale MariaDB
- `return 'remote';` fuer Provider-DB

**Konfig-Dateien:**
- `config/db.local.php` (lokal)
- `config/db.remote.php` (provider)
- `config/webdav.remote.php` (WebDAV fuer remote)
- `config/debug.php` (globales Debug-Flag; `true` fuer Details in API-Errors)

**Wichtig fuer den Upload:**
- `db.remote.php` wird nach `/dist/config/` mitkopiert.
- `db.local.php` wird **nicht** mitkopiert (Sicherheitsgruende).
- `webdav.remote.php` wird nach `/dist/config/` mitkopiert.
- `debug.php` wird nach `/dist/config/` mitkopiert (sollte auf `false` stehen).

---

## 4) Lokale Entwicklung starten

**Alle Services starten:**

1. **MariaDB Service** (falls nicht automatisch gestartet):
   ```bash
   sc start MariaDB
   ```

2. **PHP API Server** (in Terminal 1):
   ```bash
   cd src
   php -S localhost:8000
   ```

3. **Vite Dev Server** (in Terminal 2):
   ```bash
   cd src/client
   npm run dev
   ```

4. **Browser öffnen:**
   - URL: http://localhost:5175/archiv/
   - Login: `admin / admin`

---

## 5) Build-Prozess (Frontend)

**Befehl:**
```bash
cd src/client
npm run build
```

**Ergebnis:**
- Vite schreibt den Build nach `C:\projects\archiv\dist`
- `postbuild` (via `src/scripts/build.mjs`) synchronisiert zusaetzlich:
  - `src/api/`
  - `src/lib/`
  - `src/config/` (ohne `db.local.php`, inkl. `webdav.remote.php`)
  - `uploads/`
  - `.htaccess` fuer SPA-Routing

---

## 6) Veroeffentlichung (Upload-Paket)

Der Ordner `dist` ist das vollstaendige Paket fuer den Webspace.

Enthaelt:
- `index.html`, `assets/` (Frontend)
- `api/`, `lib/` (Backend)
- `config/` (inkl. `db.remote.php`, `webdav.remote.php`)
- `uploads/` (local-only Nutzung)
- `.htaccess`

Nicht enthalten:
- Legacy-UI (bewusst entfernt)
- `db.local.php` (Sicherheit)

---

## 7) Betrieb/Provider-Notizen

Folgende Punkte sollten bei Aenderungen am Provider aktualisiert werden:
- Webroot-Pfad beim Provider
- PHP-Version beim Provider
- SSL/HTTPS-Setup beim Provider
- WebDAV-URL + Credentials (falls geaendert)
- Backup-Strategie: DB-only + manuelles Cloud-Backup der Medien

---

## 8) FTP (Provider)

FTP:
- Server: ftp48.world4you.com
- Username: meuse24
- Passwort: b19evk123

**Zielverzeichnis (FTP):**
- `/archiv/`

**Aufruf (URL):**
- `https://meuse24.info/archiv`

**Ablauf beim Aufruf:**
1. `https://meuse24.info/archiv` liefert `index.html` aus dem Verzeichnis `/archiv/`.
2. Die React-App startet und laedt ggf. weitere Dateien.
3. Nicht angemeldet → Weiterleitung auf den Login.
4. Angemeldt → Start auf der Exponate-Seite.

---

## 9) Datenbank (Provider)

**Hinweis:** Die MariaDB ist nur vom Webspace aus erreichbar, nicht von extern.

Zugangsdaten:
```
host: mysqlsvr75.world4you.com
port: 3306
name: 4221986db7
user: sql2245435
pass: s8@+*8@4
```
