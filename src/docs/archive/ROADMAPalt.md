# Projekt-Roadmap - Museumsarchiv

Diese Roadmap beschreibt den aktuellen Stand, die naechsten Umsetzungsschritte sowie bewusst verschobene Themen.
Sie dient als Orientierung fuer Entwickler *und* als Kontextquelle fuer CLI-Tools (z. B. Codex).

---

## 1. Aktueller Stand (Checkpoint)

### Entwicklungsumgebung
- **Windows (native)** – WSL wurde abgelöst
- **Apache 2.4.58** als Webserver
- **PHP 8.2** (nativ, ohne XAMPP)
- **MariaDB** mit lokal konfiguriertem Anwendungsbenutzer; Zugangsdaten werden nicht versioniert
- Virtual Host: `http://museum-archiv.local`
- DocumentRoot: `/var/www/museum-archiv`

### Datenbank
- MariaDB-Schema (`db/schema.sql`) implementiert und aktiv in Nutzung
- Seed-Daten vorhanden (`db/seed.sql`): Kategorien + Aktenplan
- Medien liegen im Dateisystem unter `uploads/exponate/{exponat_id}/`, Metadaten in `exponat_media`
- Titelbild-Regel: max. 1 Titelbild pro Exponat wird per UNIQUE Key erzwungen (`uq_media_titelbild`); Migration liegt unter `db/migrations/`

### API
- REST-API in Plain PHP umgesetzt (`api/`)
- Versionierung: `/api/v1/...` ist verfügbar (Wrapper), `/api/...` weiterhin kompatibel
- Deprecation-Hinweise für `/api/...` sind optional per ENV aktivierbar (Header `Deprecation`/`Sunset`/`Link`)
- Exponate (vollstaendiger CRUD):
  - `GET /api/exponate` (Liste mit Filter, Suche, Pagination)
  - `GET /api/exponate/{id}` (Einzelobjekt)
  - `POST /api/exponate` (Anlegen inkl. Validierung, Transaktion, 1:1-Detailtabellen)
  - `PUT/PATCH /api/exponate/{id}` (Aktualisieren, Objektart-Wechsel)
  - `DELETE /api/exponate/{id}` (Loeschen inkl. Medien-Cleanup)
- Medien (vollstaendiger CRUD):
  - `GET /api/exponate/{id}/media` (Liste)
  - `POST /api/exponate/{id}/media` (Upload inkl. Bildverarbeitung, Titelbild-Logik)
  - `DELETE /api/exponate/{id}/media/{media_id}` (Loeschen DB + Datei)
- Kategorien:
  - `GET /api/kategorien` (Liste)
  - `GET /api/kategorien/{id}` (Einzelobjekt)
  - `POST /api/kategorien` (Anlegen)
- Aktenplan:
  - `GET /api/aktenplan` (Liste)
  - `GET /api/aktenplan/{aktenzahl}` (Einzelobjekt)
  - `POST /api/aktenplan` (Anlegen)
- Filter: objekt_typ, kategorie_id, aktenzahl, epoche, zustand, q (Textsuche)
- Pagination: limit, offset
- Performance: Collection-GET laedt Detailtabellen per Bulk-Queries (statt 7 LEFT JOINs)
- Security/Robustheit (optional per ENV):
  - CORS (inkl. `OPTIONS`/Preflight)
  - Request-Size-Limits (JSON + Upload)
  - Rate Limiting (per IP, file-based) + Cleanup alter Temp-Files
  - Request-ID + Basis-Security-Header (inkl. CSP fuer JSON-Responses)
  - JSONL Logging fuer Mutations/Errors

### Frontend
- Web-UI (`ui/index.html`) vollstaendig implementiert
- Features: Filter, Suche, Liste, Detail, Upload, Loeschen
- Responsives Design (Dark Theme)
- Medien-Links funktionieren auch bei Installation in Unterordnern (z. B. `/museum/`)
- XSS-Haertung: Rendering ohne `innerHTML` fuer DB-Inhalte (DOM APIs)

### Code-Organisation
- Hilfsfunktionen extrahiert (`api/src/pdo.php`, `api/src/http.php`)
- Exponat-Logik modularisiert (`api/exponate/lib.php`)
- Logging Helfer (`api/src/log.php`)

### Dokumentation
- Datenmodell beschrieben in `docs/database.md`
- API-Doku/ENV in `docs/api.md`
- Architektur-/Designentscheidungen festgehalten in `DECISIONS.md`

---

## 2. Naechste Schritte (empfohlene Reihenfolge)

### Schritt 1 - Update-Endpunkte fuer Exponate (erledigt)
- `PUT`/`PATCH /api/exponate/{id}`
  - Stammdaten + Detailtabellen aktualisieren
  - Objektart-Wechsel (falls erlaubt) definieren und sauber migrieren (alte Detailzeile loeschen/ersetzen)
  - Transaktionen verwenden

### Schritt 2 - Delete-Endpunkte (erledigt)
- `DELETE /api/exponate/{id}` (inkl. Aufraeumen von Medien im Dateisystem)
- `DELETE /api/exponate/{id}/media/{media_id}` (DB + Datei)

### Schritt 3 - Referenzdaten-Endpunkte (erledigt)
- Kategorien: `GET /api/kategorien`, optional `POST /api/kategorien`
- Aktenplan: `GET /api/aktenplan`, optional `POST /api/aktenplan`

### Schritt 4 - Listen verbessern (erledigt)
- Pagination (limit/offset oder cursor)
- Filter (objekt_typ, kategorie_id, epoche, zustand)
- Suche (titel, inventarnummer)

### Schritt 5 - Frontend (minimal) (erledigt)
- Einfache HTML/JS-Oberflaeche fuer Liste/Detail/Upload

### Schritt 6 - Bugfix: Medienpfade in Unterordnern (erledigt)
- Wenn das Projekt nicht im Webroot liegt (z. B. `http://localhost/museum/`), muessen Medien-URLs relativ zum Projekt gebaut werden (nicht zu `/`).
- API: Location-Header/Pfade sind ebenfalls dynamisch (kein hardcodiertes `/museum/` mehr).

### Schritt 7 - UI-Modernisierung: Menue + Formulare (erledigt)
Ziel: Eine uebersichtliche, deutsche, responsive und leicht bedienbare Oberflaeche mit linkem Seitenmenue fuer Suche/Liste, Exponat-CRUD und Fotos/Dateien.

**Status:** erledigt (2025-12-20)

Plan (Best Practices):
- Layout/Navigation:
  - Linkes Seitenmenue (mobil: einklappbar), klarer Fokus auf 3 Bereiche: `Suche & Liste`, `Exponat`, `Fotos & Dateien`.
  - Einheitliche Aktionen (Neu, Speichern, Loeschen) mit bestaetigenden Dialogen fuer destruktive Aktionen.
- Suche & Liste:
  - Filter (q, objekt_typ, kategorie_id, aktenzahl, epoche, zustand) + Pagination (limit/offset).
  - Saubere Lade-/Fehler-States, Tastaturbedienung, gute Lesbarkeit auf Mobilgeraeten.
- Exponat-CRUD (ohne JSON-Pflicht):
  - Alle Felder der Tabelle `exponat` als passende Eingabefelder (Text, Zahl, Dropdown, Textarea).
  - Objektart-abhaengige Detailbereiche (1:1-Tabellen) als dynamische Formularsektionen.
  - Objekt-Typ-Wechsel nur nach Bestaetigung (Hinweis: Detaildaten werden ersetzt/entfernt).
  - Optionaler "Debug/Raw JSON" Bereich (read-only) fuer Support/Fehlersuche.
  - Client-seitige Validierung (Pflichtfelder, Jahreszahlen, Integer-Wert) + serverseitige Fehler sauber anzeigen.
- Fotos & Dateien:
  - Upload (Titel/Beschreibung/Sortierung/Titelbild), Liste, Oeffnen, Loeschen.
  - Deutliche UI-Hinweise, wenn kein Exponat ausgewaehlt ist.
- Sicherheit & Qualitaet:
  - Kein `innerHTML` fuer DB-Inhalte (XSS-Praevention), DOM-APIs/`textContent`.
  - Barrierearme Labels/Focus, konsistente deutsche Texte.
  - Nutzung von `/api/v1/...` in der UI.

### Schritt 8 - UI-Feinschliff (erledigt)
Ziel: Bessere UX im Alltag (weniger Fehler, schnelleres Arbeiten) durch klare Validierung, Feedback und kleine Details.

**Status:** erledigt (2025-12-20)

Plan:
- Formular-UX:
  - Feldnahe Fehlermeldungen (nicht nur Toast), Pflichtfelder deutlich markieren.
  - Bessere Eingabe-Constraints: Jahresfelder `YYYY`, Wert als Integer, sinnvolle Min/Max-Werte.
  - Dirty-State Warnung beim Verlassen/Navigation (ungespeicherte Aenderungen).
- Speichern/Fehler:
  - API-Validierungsfehler (`validation_error`) auf konkrete Felder mappen und hervorheben.
  - Ladezustand/Disable waehrend Requests (Doppelklick-Schutz).
- Medien:
  - Besseres Feedback bei Upload (Progress/Status), klare Fehlermeldungen.
- Bedienbarkeit:
  - Tastaturfokus/Tab-Reihenfolge pruefen, mobile Abstaende/Buttons optimieren.

### Schritt 9 - UI-Feinschliff: Restarbeiten (geplant)
Ziel: Letzte UX-Details abschliessen, die im Alltag helfen, aber nicht zwingend MVP-blockierend sind.

**Status:** erledigt (2025-12-20)

Plan:
- Medien:
  - Echter Upload-Progress (Progressbar/Prozent) statt nur Status-Text.
- Bedienbarkeit:
  - Fokus/Tab-Reihenfolge in allen Views einmal praktisch durchtesten und kleine Anpassungen vornehmen.
- Mobile: Tap-Targets/Abstaende bei Navigation und Aktionen optimieren.

---

### Schritt 10 - Authentifizierung/Autorisierung (erledigt)
Ziel: Einfache Benutzerverwaltung mit Rollen `user` und `admin` (nur Admin darf Benutzer anlegen).

**Status:** erledigt (2025-12-20)

Plan:
- Auth-Mechanik: Server-Session (Session-Cookie) mit Login/Logout-Endpunkten.
- Benutzerverwaltung:
  - Tabelle `user` mit `username`, `password_hash`, `role`, `created_at`, `updated_at`.
  - Default-Admin anlegen (Seed): `admin` / `admin`.
  - Admin-UI: Benutzerliste, Rollenwechsel, Passwort neu setzen, Loeschen.
- API-Schutz:
  - Alle Mutationsrouten authentifizieren (mind. `POST/PUT/PATCH/DELETE`).
  - Admin-Guard fuer `GET/POST/PATCH/DELETE /api/v1/users`.
- Doku:
  - `docs/database.md` und `docs/api.md` aktualisieren.
- Druckansichten:
  - Exponat-Einzeldruck (HTML).
  - Druckliste fuer Suchergebnisse (HTML, kompakt).
- Hilfe:
  - Hilfe-Seite `help.html` und Menue-Link/Button.

---

## 3. Bewusst nicht jetzt

- Rollen- und Rechtesystem
- Frameworks (Laravel, Symfony, etc.)
- CI/CD oder Deployment-Automatisierung
- Groessere Performance-Optimierungen (Caching, Suche, Indizes) erst bei Bedarf

---

## 4. Arbeitsprinzipien

- Kleine, nachvollziehbare Schritte
- Schema-Aenderungen nur mit gleichzeitiger Doku-Anpassung
- Verstaendlichkeit vor Perfektion

---

## 5. Projektstatus

**Phase:** Kern-Entwicklung abgeschlossen (MVP fertig)

Alle geplanten Features der initialen Roadmap sind implementiert:
- Vollstaendiger CRUD fuer Exponate inkl. Detail-Tabellen
- Medien-Upload mit Bildverarbeitung (Resize, EXIF-Rotation, Qualitaetsoptimierung)
- Referenzdaten-Verwaltung (Kategorien, Aktenplan)
- Filter, Suche, Pagination
- Funktionales Web-Frontend (Vanilla JS, responsives Design)

**Einsatzbereitschaft:**
- Lokale Entwicklung/Testing: voll einsatzbereit
- Internes Netzwerk (LAN): einsatzbereit
- Produktiv-Internet: benoetigt noch Authentifizierung + HTTPS

**Naechste moegliche Erweiterungen** (optional, nicht geplant):
- Produktiv-Deployment (Server-Setup, HTTPS, Backup-Strategie)
- Authentifizierung/Autorisierung (Benutzer, Rollen, Sessions)
- UPDATE/DELETE fuer Kategorien/Aktenplan (falls dynamische Verwaltung gewuenscht)
- Erweiterte Suche (Volltext-Index, Fuzzy-Matching)
- Export-Funktionen (CSV, PDF-Berichte)
- API-Dokumentation (OpenAPI/Swagger) + Postman Collection
- Performance-Tuning (Caching, DB-Index-Optimierung)
- Rate-Limit & Logging: Proxy-Header/Reverse-Proxy Support (z. B. `X-Forwarded-For`/`X-Real-IP`) und/oder zentrale Speicherung (Redis) falls spaeter noetig

---

## 6. Wiederaufnahme nach einer Pause

1. Projektordner oeffnen
2. Kontext pruefen:
   - `AGENTS.md`
   - `docs/database.md`
   - `ROADMAP.md`
   - `DECISIONS.md`
3. Offenen Schritt in Abschnitt 2 umsetzen

---

**Stand der Roadmap:** aktualisiert (2025-12-20)
