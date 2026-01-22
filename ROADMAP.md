# Museum-Archiv - Roadmap

**Stand:** 2025-12-30
**Status:** Produktivbetrieb (React Frontend + PHP API)

---

## Aktueller Stand

### ✅ Abgeschlossen (2024-2025)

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

---

## Aktuelle Prioritäten (Q1 2026)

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

### 2. WebDAV Medien-Storage (Remote) (IN ARBEIT)

**Ziel:** Medien in Remote via WebDAV speichern, lokal bleibt `uploads/`. Zugriff in der App ueber API-Proxy.

**Aufgaben:**
- [ ] Storage-Abstraktion (local/webdav) + `config/webdav.remote.php` in `dist`
- [ ] Upload-Flow: Resize -> Tempfile -> WebDAV PUT; max. 2048px (optional hoeher), Image-Byte-Limit nur fuer Bilder
- [ ] API-Proxy: `GET /api/v1/exponate/{id}/media/{media_id}/file` + `media_url` in Responses
- [ ] Delete/Backup: WebDAV-Delete; Admin-Backup DB-only (Cloud-Backup manuell)
- [ ] Frontend/Print: `media_url` bevorzugen
- [ ] Doku-Update (api-contract, environment, deployment, edge-cases)
- [ ] Git-Workflow: feature-Branch, Commits pro Phase, Merge nach Tests

**Zeitrahmen:** Q1 2026

---

### 3. Testing-Infrastruktur

**Ziel:** Automatisierte Tests für Frontend und kritische API-Endpunkte

**Frontend-Tests:**
- [x] Vitest Setup für Unit-Tests
- [x] React Testing Library für Komponenten-Tests
- [ ] Playwright für E2E-Tests (kritische User Flows)
  - Login/Logout
  - Exponat anlegen/bearbeiten/löschen
  - Medien-Upload
  - Druckansichten

**Backend-Tests:**
- [ ] PHPUnit Setup
- [ ] API-Endpunkt-Tests (Smoke Tests)
- [ ] Datenbank-Integrationstests

**Zeitrahmen:** Q1 2026

---

### 4. Monitoring & Error Tracking

**Ziel:** Produktionsfehler frühzeitig erkennen

**Aufgaben:**
- [ ] Sentry aktivieren (Frontend)
- [ ] PHP Error Logging optimieren
- [ ] Performance-Metriken sammeln (Core Web Vitals)
- [ ] Uptime-Monitoring einrichten

**Zeitrahmen:** Q1 2026

---

### 5. Accessibility-Audit

**Ziel:** WCAG 2.1 AA-Compliance sicherstellen

**Aufgaben:**
- [ ] Lighthouse Accessibility-Audit
- [ ] Screenreader-Tests (NVDA, JAWS)
- [ ] Tastatur-Navigation prüfen
- [ ] Kontrast-Verhältnisse optimieren
- [ ] ARIA-Labels ergänzen

**Zeitrahmen:** Q1 2026

---

## Geplante Features (Q2-Q4 2026)

### 5. User Feedback & UX-Verbesserungen

**Ziel:** User Feedback sammeln und umsetzen

**Aufgaben:**
- [ ] Feedback-Formular implementieren
- [ ] Usability-Tests mit echten Nutzern
- [ ] Quick Wins umsetzen
- [ ] Performance-Optimierungen

**Zeitrahmen:** Q2 2026

---

### 6. Erweiterte Such- und Filterfunktionen

**Ziel:** Effizienteres Arbeiten mit großen Datenmengen

**Features:**
- [ ] Volltext-Suche (Titel, Beschreibung, Notizen)
- [ ] Gespeicherte Filter
- [ ] Bulk-Operationen (mehrere Exponate gleichzeitig bearbeiten)
- [ ] Erweiterte Sortierung
- [ ] Favoriten/Merkliste

**Zeitrahmen:** Q3 2026

---

### 7. Export-Erweiterungen

**Ziel:** Flexible Daten-Exports für verschiedene Anwendungsfälle

**Features:**
- [ ] PDF-Export (Einzelexponat mit Foto)
- [ ] Excel-Export (detaillierter als CSV)
- [ ] Druck-Templates anpassbar machen
- [ ] QR-Code-Labels als PDF-Batch

**Zeitrahmen:** Q3 2026

---

### 8. Performance-Optimierung

**Ziel:** Schnellere Ladezeiten, bessere Mobile-Performance

**Aufgaben:**
- [ ] Lighthouse-Audit durchführen
- [ ] Image-Optimierung (WebP, responsive images)
- [ ] Code-Splitting optimieren
- [ ] Service Worker für Offline-Capabilities (PWA)
- [ ] API-Caching-Strategie überarbeiten

**Zeitrahmen:** Q4 2026

---

### 9. API-Dokumentation & Erweiterung

**Ziel:** API für externe Nutzung vorbereiten (optional)

**Aufgaben:**
- [ ] OpenAPI/Swagger-Dokumentation
- [ ] API-Versionierung (v2)
- [ ] Webhook-Support für Änderungen
- [ ] API-Rate-Limiting

**Zeitrahmen:** Q4 2026 (optional)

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

**2025-12-26:**
- Projekt-Reorganisation abgeschlossen (src/dist-Struktur)
- Legacy-UI entfernt
- Build- und Deployment-Doku aktualisiert

**2025-12-30:**
- Frontend-Tests (Vitest + React Testing Library) eingeführt

**2025-12-25:**
- React Frontend produktiv
- Legacy-Migration abgeschlossen

**Frühere Änderungen:** Siehe `src/docs/archive/ROADMAPalt.md`

---

**Verantwortlich:** Günther Meusburger
**Projekttyp:** Museum-Archiv-Verwaltungssystem
**Lizenz:** Proprietär
