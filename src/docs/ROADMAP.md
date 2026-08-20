# Museum-Archiv - Roadmap

**Stand:** 2026-08-21
**Status:** Produktivbetrieb bei World4You; lokale Entwicklung vollständig über Docker Desktop

---

## Aktueller Stand

### ✅ Abgeschlossen (2024-2026)

**Frontend-Modernisierung:**
- Legacy Vanilla-JS UI vollständig durch React 19 + TypeScript ersetzt
- Alle Features migriert (Auth, CRUD, Medien, Druckansichten, Admin-Tools, Besucherseite)
- Material-UI als UI-Framework
- TanStack Query für State Management
- React Hook Form für komplexe Formulare
- **Seit 25.12.2025 produktiv**

**Architektur:**
- Stabile PHP 8.x API (Plain PHP, kein Framework)
- MariaDB/MySQL Datenbank
- RESTful API unter `/api/v1/*`
- Monorepo-Struktur mit `src/` (Entwicklung) und `dist/` (Deployment)
- Lokaler Drei-Container-Stack mit Node 24, PHP 8.2/Apache und MariaDB 12.1
- Persistente Docker-Datenbank und lokale Uploads als Windows-Bind-Mount
- Getrenntes, weiterhin FTP-faehiges World4You-Build-Paket in `dist/`

**Docker-Migration (2026-08-12):**
- Nativen Datenbestand extern gesichert und vollstaendig in Docker importiert
- Tabellenzahlen verifiziert: `user=1`, `exponat=200`, `exponat_media=0`, `kategorie=7`, `aktenplan=9`
- Frontendtests, TypeScript/Vite-Build, PHP-Lint, Auth/CSRF, Medien und Backup erfolgreich geprueft
- Native PHP-Installation entfernt; Docker-Stack benoetigt kein natives PHP oder MariaDB
- Vollstaendige Betriebsanleitung: [`docker.md`](src/docs/development/docker.md)

**E-Mail-Authentifizierung (2026-08-15):**
- Jeder Benutzer hat eine eindeutige, verifizierte E-Mail-Adresse
- Passwoerter vergibt ausschliesslich der Empfaenger ueber einen Einmal-Link; die Passwortvergabe durch Admins ist entfallen
- Einladung, Adressbestaetigung und Passwort-Reset als getrennte Token-Zwecke, nur gehasht gespeichert
- Sitzungsversion `auth_version` macht Sitzungen nach jedem Passwortwechsel ungueltig
- Versand ueber World4You-SMTP mit PHPMailer; erstes Composer-Setup des Projekts
- **Seit 15.08.2026 produktiv**, Rollout ueber zweistufige Vorwaertsmigration mit Snapshot

---

## Aktuelle Prioritaeten (August 2026)

### 0. Docker-Entwicklungsumgebung und Datenmigration (ABGESCHLOSSEN)

**Ziel:** Reproduzierbare lokale Entwicklung ohne native PHP-/MariaDB-Abhaengigkeit

**Aufgaben:**
- [x] React/Vite mit Windows-tauglichem HMR im Node-Container
- [x] PHP 8.2/Apache mit allen benoetigten Erweiterungen und Quellcode-Bind-Mount
- [x] MariaDB 12.1 mit Healthcheck, Anwendungsbenutzer und persistentem Volume
- [x] Native Datenbank extern sichern, importieren und Tabellenzahlen vergleichen
- [x] Login, CSRF, Medienverarbeitung, ZIP-Backup und Persistenz testen
- [x] Native PHP-Installation 8.2.30 entfernen und PATH bereinigen
- [x] Provider-Konfigurationen aus Git-Verfolgung nehmen und Vorlagen anlegen
- [ ] MariaDB 12.1.2 einmalig in einer administrativen PowerShell deinstallieren
- [x] Frueher eingecheckte World4You-Zugangsdaten beim Provider rotieren und
  aktuelle Passwoerter gegen die lokal erreichbare Git-Historie pruefen

**Status:** Technische Umsetzung und Abnahme abgeschlossen. Offen bleibt nur
die Deinstallation der inaktiven nativen MariaDB; sie benoetigt
Windows-Administratorrechte. Details stehen in [`docker.md`](src/docs/development/docker.md).

### 1. Projekt-Reorganisation (ABGESCHLOSSEN)

**Ziel:** Legacy komplett entfernen, Struktur vereinfachen

**Aufgaben:**
- [x] DECISIONS.md aktualisieren (Legacy-Bezüge entfernen)
- [x] Verzeichnisstruktur umorganisieren:
  ```
  /src/client/     (ehem. client-new/)
  /src/api/        (ehem. api/)
  /src/lib/        (ehem. lib/)
  /src/config/     (ehem. config/)
  /dist/           (ehem. archiv/ - FTP-ready)
  ```
- [x] Legacy-UI (`ui-legacy/`) löschen
- [x] Build-Scripts optimieren
- [x] Dokumentation konsolidieren

**Zeitrahmen:** Abgeschlossen (2025-12-26)

---

### 2. WebDAV Medien-Storage (Remote) (ABGESCHLOSSEN, PRODUKTIV)

**Ziel:** Medien in Remote via WebDAV speichern, lokal bleibt `uploads/`. Zugriff in der App ueber API-Proxy.

**Aufgaben:**
- [x] Storage-Abstraktion (`local`/`webdav`) und lokale Provider-Konfiguration
- [x] Upload-Flow: EXIF-Korrektur -> Resize -> Tempfile -> Storage PUT; max. 2400 px und weiches 800-KiB-Ziel
- [x] Ressourcenpruefung vor GD-Decode, Pixelobergrenze, Alpha-Erhalt und WebP-Unterstuetzung
- [x] API-Proxy fuer Mediendateien und `media_url` in Responses
- [x] WebDAV-Delete und DB-only-Backup fuer Remote-Betrieb
- [x] Frontend/Print bevorzugt `media_url`
- [x] Dokumentation fuer API, Umgebung und Deployment aktualisiert
- [x] Reale Provider-Dateien ignoriert; bereinigte `*.example.php`-Vorlagen versioniert
- [x] Provider-Zugangsdaten rotiert, `cloud.txt` vom Webspace entfernt
- [x] WebDAV-Healthcheck und Medienfluss am Produktivsystem abgenommen

**Status:** Am 15.08.2026 auf `remote` umgeschaltet und produktiv abgenommen: Durchstich mit echtem Exponat (`EXP-2026-0003`), erster erfolgreicher wöchentlicher Sicherungslauf über den Windows-Scheduler, `config/storage.profile.php` am Server auf `'remote'` verifiziert. Details und Abnahmekriterien in [`webdav.md`](src/docs/development/webdav.md).

---

### 3. E-Mail-Authentifizierung (ABGESCHLOSSEN, RESTPUNKTE OFFEN)

**Ziel:** Verifizierte E-Mail-Adressen, Selbstbedienung bei vergessenem Passwort, keine Passwortvergabe durch Admins

**Aufgaben:**
- [x] Schema, zweistufige Vorwaertsmigration und Migrationsjournal
- [x] Token-Service mit drei getrennten Zwecken, nur SHA-256-Hashes gespeichert
- [x] Admin-API ohne Passwortfelder, Einladung und Reset-Mail ausloesbar
- [x] Oeffentliche Seiten fuer Passwort setzen, vergessen, zuruecksetzen und bestaetigen
- [x] SMTP ueber World4You mit PHPMailer, Fake-Mailer fuer Tests
- [x] IP-Limit und kontobezogener Cooldown fuer alle mailausloesenden Endpunkte
- [x] Kopierbarer Einladungslink als Rueckfallweg bei gestoertem Versand
- [x] Benutzername in Einladung, Einrichtungsdialog und Abschlussmeldung
- [x] Produktiver Rollout mit Snapshot, Backfill und Smoke-Test
- [ ] Benutzername auch in Reset- und Bestaetigungsmail nennen
- [ ] Vollstaendige Bedienungsabnahme im angemeldeten Adminbereich

**Status:** Am 15.08.2026 produktiv. Wer heute „Passwort vergessen" nutzt, identifiziert sich per Adresse und meldet sich anschliessend mit dem Benutzernamen an, der in dieser Mail noch fehlt. Konzept, Befunde und Rolloutprotokoll stehen in [`email.md`](src/docs/features/email.md).

---

### 4. Testing-Infrastruktur

**Ziel:** Automatisierte Tests für Frontend und kritische API-Endpunkte

**Frontend-Tests:**
- [x] Vitest Setup für Unit-Tests
- [x] React Testing Library für Komponenten-Tests
- [x] Playwright-E2E-Infrastruktur mit isoliertem Docker-Runner und sicherem Fixture
  - [x] Login, vollständiges Exponat anlegen und löschen
  - [x] Katalog-Hierarchie, Bearbeiten, Stilllegen und referenzierte Zusammenführung
  - [x] Benutzer-Einladung, Passwortvergabe und Rollenbegrenzung
  - [x] Suche, Medien-Upload, Metadaten, Duplikaterkennung und Besucherseite
  - [x] Bewertung und Versicherungsreport
  - [x] Logout und serverseitig ungueltige Sitzung
  - [x] Exponat bearbeiten
  - [x] Einzel-Druckblatt, gefilterte Druckliste und CSV-Download

**Backend-Tests:**
- [x] Datenbank-Integrationstests (33 Standardskripte unter `src/api/tests/integration/`)
- [x] API-Endpunkt-Tests ueber echte HTTP-Aufrufe gegen einen eingebetteten Server
- [x] Docker-Abnahme fuer DB, Auth/CSRF, Medien, Backup und Persistenz manuell durchgefuehrt und dokumentiert
- [x] Gemeinsamer Runner, der alle Integrationstests isoliert ausfuehrt und bilanziert
- [ ] PHPUnit Setup (nur sinnvoll, wenn die vorhandenen Skripte davon profitieren)

**Zeitrahmen:** Die kritischen Browserablaeufe und die PHP-Suite laufen
gesammelt. Optional bleibt die Bewertung von PHPUnit.

---

### 5. Monitoring & Error Tracking

**Ziel:** Produktionsfehler frühzeitig erkennen

**Aufgaben:**
- [ ] Sentry aktivieren (Frontend)
- [x] PHP Error Logging optimieren: bereinigtes JSONL-Format, gemeinsame
  Rotation/Append-Sperre, Fatal-/Exception-Erfassung und Adminanzeige; tiefe
  Diagnose bleibt per SSH
- [ ] Performance-Metriken sammeln (Core Web Vitals)
- [ ] Uptime-Monitoring einrichten

**Zeitrahmen:** Backlog, neu zu terminieren

---

### 6. Accessibility-Audit

**Ziel:** WCAG 2.1 AA-Compliance sicherstellen

**Aufgaben:**
- [ ] Lighthouse Accessibility-Audit
- [ ] Screenreader-Tests (NVDA, JAWS)
- [ ] Tastatur-Navigation prüfen
- [ ] Kontrast-Verhältnisse optimieren
- [ ] ARIA-Labels ergänzen

**Zeitrahmen:** Backlog, neu zu terminieren

---

## Feature-Backlog (ab Q4 2026, neu zu priorisieren)

### 7. User Feedback & UX-Verbesserungen

**Ziel:** User Feedback sammeln und umsetzen

**Aufgaben:**
- [ ] Feedback-Formular implementieren
- [ ] Usability-Tests mit echten Nutzern
- [ ] Quick Wins umsetzen
- [ ] Performance-Optimierungen

**Zeitrahmen:** Backlog, nach Nutzerfeedback priorisieren

---

### 8. Erweiterte Such- und Filterfunktionen

**Ziel:** Effizienteres Arbeiten mit großen Datenmengen

**Features:**
- [ ] Volltext-Suche (Titel, Beschreibung, Notizen)
- [ ] Gespeicherte Filter
- [ ] Bulk-Operationen (mehrere Exponate gleichzeitig bearbeiten)
- [ ] Erweiterte Sortierung
- [ ] Favoriten/Merkliste

**Zeitrahmen:** Backlog, neu zu terminieren

---

### 9. Export-Erweiterungen

**Ziel:** Flexible Daten-Exports für verschiedene Anwendungsfälle

**Features:**
- [ ] PDF-Export (Einzelexponat mit Foto)
- [ ] Excel-Export (detaillierter als CSV)
- [ ] Druck-Templates anpassbar machen
- [ ] QR-Code-Labels als PDF-Batch

**Zeitrahmen:** Backlog, neu zu terminieren

---

### 10. Performance-Optimierung

**Ziel:** Schnellere Ladezeiten, bessere Mobile-Performance

**Aufgaben:**
- [ ] Lighthouse-Audit durchführen
- [ ] Image-Optimierung (WebP, responsive images)
- [ ] Code-Splitting optimieren
- [ ] Service Worker für Offline-Capabilities (PWA)
- [ ] API-Caching-Strategie überarbeiten

**Zeitrahmen:** Q4 2026 oder spaeter, nach Audit priorisieren

---

### 11. API-Dokumentation & Erweiterung

**Ziel:** API für externe Nutzung vorbereiten (optional)

**Aufgaben:**
- [ ] OpenAPI/Swagger-Dokumentation
- [ ] API-Versionierung (v2)
- [ ] Webhook-Support für Änderungen
- [x] API-Rate-Limiting (IP-Bremse je Endpunktgruppe, Default 60/Minute, strengere feste Grenzen fuer Anmeldung und Mailversand)

**Zeitrahmen:** Optionaler Backlog

---

## Langfristige Überlegungen (2027+)

### Optional: Backend-Modernisierung
- Evaluierung modernes PHP-Framework (Laravel, Symfony)
- API-Standardisierung (REST, GraphQL)
- Microservices-Architektur (falls Projekt stark wächst)

### Optional: Mobile App
- React Native App für Inventarisierung vor Ort
- Offline-Synchronisation
- Kamera-Integration für Medien-Upload

### Optional: Multi-Tenancy
- Mehrere Museen/Sammlungen in einer Instanz
- Tenant-spezifische Konfiguration
- Berechtigungssystem erweitern

---

## Bewusst nicht geplant

❌ **Vermeiden:**
- Over-Engineering ohne klaren Nutzen
- Features ohne User-Feedback
- Breaking Changes der bestehenden API
- Datenbank-Refactoring ohne zwingenden Grund
- Technologie-Wechsel aus reiner "Modernität"

---

## Arbeitsprinzipien

1. **User-First:** Features nur nach validiertem Bedarf
2. **Stabilität > Features:** Keine Breaking Changes
3. **Dokumentation:** Jede Änderung wird dokumentiert
4. **Testing:** Kritische Flows sind getestet
5. **Performance:** Lighthouse Score > 90
6. **Accessibility:** WCAG 2.1 AA als Minimum

---

## Changelog

**2026-08-20 (Testautomatisierung):**
- Gemeinsamen PHP-Test-Runner mit isolierten Prozessen und Gesamtbilanz eingefuehrt
- Playwright-Suite um kritische Browserablaeufe fuer Exponate, Kataloge,
  Benutzer, Beilagen, Besucherseite, Bewertungen und Versicherungsreport erweitert
- Ausfallsicheres E2E-Fixture bereinigt Konten, Exponate, Beilagendateien und
  reservierte Katalogwerte auch nach Testabbruechen
- Docker-, Headed- und UI-Testablaeufe sowie deren Sicherheitsgrenzen dokumentiert
- Suite um Logout, Sitzungsentzug nach Benutzerdeaktivierung, Bearbeitung sowie
  Einzel-/Listendruck und CSV-Download erweitert
- Allgemeines Request-Limit im regulaeren Compose-Stack auf 60 belassen, die
  Erhoehung auf 600 auf den E2E-Runner begrenzt und mit einem gezielten
  PHP-Integrationstest fuer HTTP 429 abgesichert
- Aktuelle Datenbank-, FTP-, WebDAV- und SMTP-Passwoerter ohne Treffer gegen
  Klartext, URL- und Base64-Darstellung in der lokal erreichbaren Git-Historie geprueft

**2026-08-15 (WebDAV):**
- Auf den produktiven WebDAV-Speicher umgeschaltet; `config/storage.profile.php` am Server auf `'remote'` bestätigt
- Anwendungs-Durchstich im Remote-Profil erfolgreich: Upload, Vorschau, Titelbild, Download, Duplikaterkennung
- Erster wöchentlicher und erster monatlicher Sicherungslauf über den Windows-Scheduler erfolgreich, Snapshot per SCP verifiziert
- `cloud.txt` vom Webspace entfernt

**2026-08-15:**
- E-Mail-Authentifizierung umgesetzt und produktiv ausgerollt: Einladung, Adressbestaetigung, Passwort-Reset, Sitzungsversion und SMTP ueber World4You
- Passwortvergabe durch Admins entfernt; Passwoerter setzt ausschliesslich der Empfaenger ueber einen Einmal-Link
- Rate-Limit produktiv aktiviert und mit sicherem Default im Code hinterlegt
- Vorarlberger Museumswelt Frastanz als vierter Standort im Katalog-Seed
- README als Einstiegspunkt ergaenzt; Dokumentation unter `src/docs/` zusammengefuehrt

**2026-08-14:**
- Serverseitige Bildkompression mit EXIF-Ausrichtung, Alpha-Erhalt, Pixel-/Speicherschutz und WebP-Unterstuetzung umgesetzt
- Upload-Metadaten und Dublettenpruefung auf die tatsaechlich gespeicherte Datei umgestellt
- Storage-Health-Check um GD-, EXIF- und WebP-Faehigkeiten erweitert

**2026-08-12:**
- Lokale Drei-Container-Entwicklungsumgebung umgesetzt und abgenommen
- Nativen MariaDB-Bestand gesichert und mit identischen Tabellenzahlen nach Docker migriert
- Native PHP-Installation entfernt; MariaDB-Deinstallation als administrativer Restschritt dokumentiert
- Provider-Secrets aus dem aktuellen Git-Stand entfernt und Beispielkonfigurationen angelegt
- WebDAV-Implementierung als abgeschlossen markiert; Provider-Rotation und Produktivabnahme bleiben offen

**2025-12-26:**
- Projekt-Reorganisation abgeschlossen (src/dist-Struktur)
- Legacy-UI entfernt
- Build- und Deployment-Doku aktualisiert

**2025-12-30:**
- Frontend-Tests (Vitest + React Testing Library) eingeführt

**2025-12-25:**
- React Frontend produktiv
- Legacy-Migration abgeschlossen

**Frühere Änderungen:** in der Git-Historie. Die alte Roadmap wurde zusammen mit der übrigen Dokumentation aus der Zeit vor dem Datenmodell v2 entfernt.

---

**Verantwortlich:** Günther Meusburger
**Projekttyp:** Museum-Archiv-Verwaltungssystem
**Lizenz:** Proprietär
