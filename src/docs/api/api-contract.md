# API Contract (Draft)

Status: in Arbeit. Quelle aktuell: `docs/api.md` + eigene Notizen. Werte/Typen werden noch gegen das echte Backend verifiziert.

## Basis
- API-Versionierung: `/api/v1/...` bevorzugt; `/api/...` Alias.
- Auth: Session-Cookie `museum_session`; CSRF-Token via `GET /api/v1/auth/csrf-token`.
- Request IDs: API setzt `X-Request-Id`; Client kann optional senden.
- Fehler-Shape: `{ error: string, ... }`; bei `validation_error` zusätzlich `fields`-Map.
- Pfade: Apache liefert 404 ohne `index.php` (PATH_INFO). Bei Bedarf Pfade als `/api/v1/{resource}/index.php/...` ansprechen oder Rewrite anpassen.

## Auth
- Basis-Pfad: `/api/v1/auth/index.php/{action}` (Rewrite auf `/auth/{action}` ist nicht aktiv → `index.php` mit PATH_INFO nutzen).
- `POST /api/v1/auth/index.php/login` → `{ id, username, display_name, role }`, Rolle `erfasser|admin`; Fehler: `invalid_credentials` (401), `validation_error` (400). Inaktive und soft-gelöschte Konten werden abgewiesen.
- `GET /api/v1/auth/index.php/me` → `{ id, username, display_name, role }`; 401 bei fehlender oder inzwischen deaktivierter Session.
- `POST /api/v1/auth/index.php/logout` → `204 No Content`; CSRF nötig.
- `POST /api/v1/auth/index.php/password` → `204 No Content`; Fehler: `validation_error`, `old_password_incorrect`, `unauthorized`; CSRF nötig.

## User-Verwaltung (Admin)
- `GET /api/v1/users` → Array von `{ id, username, display_name, role, active, created_at, updated_at }` ohne soft-gelöschte Konten.
- `POST /api/v1/users` → User-Objekt (201); erlaubt `username`, `display_name`, `password`, `role`; Fehler `duplicate_username`.
- `PATCH /api/v1/users/{id}` → User-Objekt; erlaubt `display_name`, `role`, `active` und `password`.
- `DELETE /api/v1/users/{id}` → `204 No Content`; setzt `active=false` und `deleted_at`, löscht nicht physisch.

## Kataloge
- Alle Antworten enthalten ausschließlich `aktiv=1 AND deleted_at IS NULL` und sind nach `sortierung`, `bezeichnung` geordnet.
- `GET /api/v1/kataloge/{name}` → freigegebener flacher Katalog; unbekannte Namen liefern 404 und werden nie als Tabellenname übernommen.
- `GET /api/v1/kataloge/zuordnungen/{id}/detailtypen` → Detailtypen ohne internes Feld `detail_tabelle`.
- `GET /api/v1/kataloge/standorte/{id}/raeume` und `GET /api/v1/kataloge/raeume/{id}/ablagen` → Standortkaskade.
- `GET /api/v1/kataloge/verwendungsgruppen/{id}/dienstgrade` → gruppierte Dienstgrade.
- `GET /api/v1/kataloge/uniformarten?detailtyp_id={id}` → Uniformarten eines Detailtyps.
- `GET /api/v1/kataloge/epochen` → Wurzelepochen mit rekursivem `children`-Array.
- `GET /api/v1/kataloge/{name}/verwaltung` → alle nicht gelöschten Werte einschließlich `active=false`; nur Admin.
- `POST /api/v1/kataloge/{name}` → `{ code, bezeichnung, sortierung?, parent_id? }`; nur Admin, CSRF erforderlich.
- `PATCH /api/v1/kataloge/{name}/{id}` → beliebige Kombination aus `bezeichnung`, `sortierung`, `active`; Codes bleiben unveränderlich.
- `DELETE /api/v1/kataloge/{name}/{id}` → `204`, setzt ausschließlich `aktiv=0`; bestehende Referenzen bleiben erhalten.
- `POST /api/v1/kataloge/{name}/{id}/zusammenfuehren` mit `{ ziel_id }` → verschiebt alle Referenzen transaktional und legt die Quelle still; nur Admin, CSRF erforderlich.

## Exponate
- `GET /api/v1/exponate` verwendet bei `museum_v2` die Volltextsuche `q` (maximal 200 Zeichen) sowie die Filter `zuordnung_id`, `detailtyp_id`, `standort_id`, `raum_id`, `ablage_id`, `epoche_id`, `zustand_id` und `erfassungs_status`; `raum_id` verlangt `standort_id`, `ablage_id` zusätzlich `raum_id`. `q` sucht über den FULLTEXT-Index in Bezeichnung, Modell, Besonderheit und Anmerkung. Unter 20 Volltexttreffern ergänzt ein escaped `LIKE`-Fallback Wortteiltreffer wie `Mantel` in `Dienstmantel`. Pagination erfolgt ausschließlich mit `page/pageSize`, die Antwort ist `{ items, currentPage, pageSize, totalItems, totalPages, sortBy, sortDir, searchMode }`; `searchMode` ist `none|fulltext|fulltext_like`. Sortierfelder: `id|objektnummer|bezeichnung|detailtyp|standort|zustand|status|aktualisiert`. Soft-gelöschte Zeilen sind ausgeschlossen.
- Bei `museum_v2` verwenden alle Schreiboperationen den zentralen `ExponatService`. POST erwartet mindestens `detailtyp_id`; `zuordnung_id` wird serverseitig aus dem Detailtyp abgeleitet und `objektnummer` atomar vergeben. Grundfelder entsprechen dem v2-Schema, `detail` enthält ausschließlich die Felder der zugeordneten CTI-Tabelle. Die m:n-Listen heißen `epoche_ids`, `zustandsanmerkung_ids`, `verwendungsgruppe_ids`, `ausruestungsart_ids`, `darstellung_ids` und `dienstgrad_ids`.
- `POST /api/v1/exponate` → v2-Exponat (201 und `Location`); `PATCH|PUT /api/v1/exponate/{id}` verlangt `version` und liefert die aktualisierte Fassung mit inkrementierter Version. Ein Detailtyp-Wechsel entfernt die bisherige Detailzeile und legt höchstens die neue an.
- `POST /api/v1/exponate/{id}/duplizieren` → neuer v2-Entwurf (201 und `Location`) mit frischer Objektnummer. Übernommen werden Detailtyp, `standort_id`, `raum_id`, `ablage_id`, `ablage_fach`, die Herkunftsfelder und `epoche_ids`; Bezeichnung, Detailfelder, Bewertung und übrige Fachdaten werden nicht kopiert. Gelöschte oder unbekannte Quellen liefern 404.
- `DELETE /api/v1/exponate/{id}` verlangt `If-Match: "{version}"` und liefert `204`; in v2 als Soft-Delete mit `deleted_at` und erhöhter `version`.
- Veraltete Versionen liefern `409 { "error": "version_conflict", "current": { ... } }` mit der aktuellen Serverfassung.
- Ein Speichern mit `erfassungs_status="abgeschlossen"` wird gegen `v_exponat_unvollstaendig.fehlende_felder` geprüft. Fachliche Lücken liefern `422 { "error": "incomplete_exhibit", "fields": [...] }`; reine Hinweise wie fehlendes Titelbild oder fehlende Bewertung blockieren nicht.
- Erfolgreiche v2-Mutationen schreiben atomar genau einen JSON-Diff nach `exponat_aenderung` (`anlage`, `aenderung`, `abschluss` oder `loeschung`) und ordnen ihn dem angemeldeten Benutzer zu. Fehlgeschlagene Mutationen erzeugen keinen Historieneintrag.
- Optional schreibt `wert: { betrag_eur, bewertungsjahr, schaetzer_id?, anmerkung? }` eine neue Zeile in `exponat_wert_historie`; vorhandene Bewertungen werden nicht überschrieben. Die Antwort enthält unter `wert` die durch `v_exponat_aktueller_wert` bestimmte aktuelle Bewertung oder `null`.
- v2-Beilagen:
  - `GET /api/v1/exponate/{id}/beilagen` liefert nur aktive Beilagen. Die Antwort enthält Originalname, MIME-Typ, Größe, Beschriftung, Urheber, Aufnahmedatum, Sortierung, Titelbild-/Fehlstatus sowie `download_url` und `preview_url`; UUID, interner Pfad und Prüfsumme werden nie ausgeliefert.
  - `POST /api/v1/exponate/{id}/beilagen` akzeptiert `multipart/form-data` mit `file` (JPEG, PNG, WebP, GIF oder PDF) und optional `beschriftung`, `urheber`, `aufnahmedatum`, `sortierung`, `ist_titelbild`. Gleiche SHA-256-Prüfsummen am selben Exponat liefern `409 duplicate_attachment`; ein zweites aktives Titelbild liefert `409 duplicate_titelbild`.
  - `PATCH /api/v1/exponate/{id}/beilagen/{beilage_id}` ändert Metadaten oder Titelbildstatus; `PATCH .../beilagen/order` erwartet `{ "order": [id, ...] }` mit allen aktiven Beilagen.
  - `DELETE /api/v1/exponate/{id}/beilagen/{beilage_id}` setzt `deleted_at`; die Datei bleibt 30 Tage erhalten. `GET .../{beilage_id}/file` streamt sie mit einem aus der aktuellen Objektnummer erzeugten `Content-Disposition`-Namen. `?inline=1` dient ausschließlich der geschützten Bildvorschau.
- Der v2-Client legt nach Zuordnung und Detailtyp zunächst per POST einen Entwurf an und speichert Detail- und Grunddaten anschließend per PATCH mit dessen `version`. Die direkte Migrationsroute lautet `/exponate/neu-v2`; bei `VITE_DATA_MODEL=museum_v2` verwendet auch `/exponate/neu` den Wizard. Für alle 18 Detailtyp-Codes ist eine Maske vorhanden. Sie sendet ausschließlich die Spalten der zugehörigen Detailtabelle und die fachlich passenden m:n-Listen; Fahrzeug und die beiden Sonstiges-Typen verwenden nur `modell` beziehungsweise `anmerkung` aus den Grunddaten.
- Nur Datenmodell `museum`: `GET /api/v1/exponate` – Liste mit Filtern `q`, `objekt_typ`, `kategorie_id`, `aktenzahl`, `epoche`, `zustand`; Sortierung `sort_by` (id|titel|objekt_typ|kategorie), `sort_dir`; Pagination wahlweise `page/pageSize` oder `limit/offset`. Response: Array oder `{ items, currentPage, pageSize, totalItems, totalPages }` bei Pagination. Items enthalten `detail` je nach Objektart.
- `GET /api/v1/exponate/{id}` – Einzelnes Exponat (inkl. detail + Kategorie-Name); 404 bei fehlend.
- `GET /api/v1/exponate/code/{code}` – Gleiches wie `{id}`, Code dekodiert ID.
- `POST /api/v1/exponate` – Anlegen; Body mit Stammdaten + objektart-spezifischem Detailblock (Felder siehe `db/schema.sql`/`api/exponate/index.php`). Response 201 + Location `/exponate/{id}`; Fehler: `validation_error` (fields-map), `duplicate_inventarnummer` (409).
- `PUT /api/v1/exponate/{id}` – Update; Body wie POST, ersetzt Detailtabelle pro Objektart. 404 wenn ID fehlt, 400 bei Validation, 409 bei `duplicate_inventarnummer`.
- `DELETE /api/v1/exponate/{id}` – Löscht Exponat + Medien; 404 bei fehlend.
- `GET /api/v1/exponate/{id}/print` – HTML-Detaildruck (Login erforderlich).
- `GET /api/v1/exponate/print` – HTML-Liste der Treffer (Filter wie GET-Liste).
- Legacy-Medien (nur Datenmodell `museum`):
  - `GET /api/v1/exponate/{id}/media` – Liste Medien für Exponat.
    - Response enthaelt `media_url` (API-Proxy). Client sollte diese URL bevorzugen.
  - `POST /api/v1/exponate/{id}/media` – Upload (multipart/form-data: `file`, optional `titel`, `beschreibung`, `ist_titelbild`, `sortierung`). Bilder werden auf max. 2048px lange Seite und max. 750 KB JPEG konvertiert (konfigurierbar via `MUSEUM_MAX_IMAGE_LONG_SIDE_PX` und `MUSEUM_MAX_IMAGE_BYTES`). Fehler: `missing_file`, `upload_failed`, `invalid_image`, `request_too_large`, `duplicate_titelbild` (409 wenn zweites Titelbild).
  - `PATCH /api/v1/exponate/{id}/media/{media_id}` – Metadaten/Flags aktualisieren (Titel, Beschreibung, ist_titelbild, sortierung). 404 bei fehlend.
  - `DELETE /api/v1/exponate/{id}/media/{media_id}` – Löscht Media + Datei.
  - `GET /api/v1/exponate/{id}/media/{media_id}/file` – Proxy-Stream der Datei (fuer WebDAV).
- Fehlermuster: `validation_error` (400, `fields`-Map), `not_found` (404), `duplicate_inventarnummer`/`duplicate_titelbild` (409), `csrf_token_missing|invalid` (403). Mutations erfordern Login + CSRF.

### Exponat Felder (Stammdaten)
- `id` (int, auto)
- `inventarnummer` (string|null, unique)
- `titel` (string, required)
- `beschreibung` (string|null)
- `objekt_typ` (enum: `uniform|bewaffnung|ausruestung|fahrzeug|inventar|abzeichen|sonstiges`, required)
- `kategorie_id` (int|null, FK kategorie.id)
- `aktenzahl` (int|null, FK aktenplan.aktenzahl)
- `epoche` (enum siehe ENUMs, nullable)
- `herkunft`, `herkunft_jahr` (smallint|null), `herkunft_notiz`
- `standort`, `raum`, `raum_detail`
- `zustand` (enum siehe ENUMs, nullable), `zustand_notiz`
- `wert` (decimal(12,2)|null), `wert_jahr` (smallint|null), `wert_schaetzer`, `wert_notiz`, `wert_versicherung`
- `erstellt_am`, `aktualisiert_am` (server timestamps)

### Detailfelder je Objektart
- `uniform`: `art`, `rang`, `mannschaft` (bool|null), `modell`, `anmerkung`
- `bewaffnung`: `art`, `modell`, `anmerkung`
- `ausruestung`: `tasche|beleuchtung|fesselung|kommunikation|schutzausruestung|sonstiges` (bool|null), `anmerkung`
- `fahrzeug`: `modell`, `anmerkung`
- `inventar`: `art`, `modell`, `anmerkung`
- `abzeichen`: `art`, `material`, `etui` (bool|null), `urkunde` (bool|null), `anmerkung`
- `sonstiges`: `beschreibung`

### Medien-Response-Felder
- `id`, `exponat_id`, `dateiname` (Storage-Key, z. B. `exponate/{id}/...`), `media_url`, `titel|null`, `beschreibung|null`, `ist_titelbild` (bool), `sortierung` (int), `mime_typ|null`, `dateigroesse|null`, `hochgeladen_am`.

### Response-/Fehler-Shapes
- Erfolg (JSON): `GET /exponate` liefert Array oder `{ items, currentPage, pageSize, totalItems, totalPages }`; einzelne Items inklusive `detail`.
- Fehler: `{ error: string, ...extra }`; bei `validation_error` zusätzlich `fields`-Map. 409-Duplicate liefert `error: duplicate_inventarnummer|duplicate_titelbild`.

### Beispiel-Responses (live getestet per curl + PATH_INFO)
- Login (200, `POST /api/v1/auth/index.php/login`):
  ```json
  { "id": 1, "username": "admin", "role": "admin" }
  ```
- Session prüfen (200, `GET /api/v1/auth/index.php/me`):
  ```json
  { "id": 1, "username": "admin", "role": "admin" }
  ```
- Validierungsfehler (400):
  ```json
  { "error": "validation_error", "fields": { "titel": "required" } }
  ```
- Filter-Validierungsfehler (400, `GET /api/v1/exponate/index.php?objekt_typ=foobar`):
  ```json
  { "error": "validation_error", "fields": { "objekt_typ": "invalid" } }
  ```
- Exponat Update (200, `PUT /api/v1/exponate/index.php/1`):
  ```json
  {
    "id": 1,
    "titel": "Dienstuniform Sommer 1985 (angepasst)",
    "objekt_typ": "uniform",
    "aktenzahl": 1200,
    "epoche": "1945-2005",
    "detail": { "art": "Dienstuniform", "rang": "Inspektor", "mannschaft": true, "modell": "Sommer 1985", "anmerkung": "Geprüft" }
  }
  ```
- Exponat-Validierungsfehler (400, `PUT /api/v1/exponate/index.php/1` mit leerem Titel/invalid objekt_typ):
  ```json
  { "error": "validation_error", "fields": { "titel": "required", "objekt_typ": "invalid" } }
  ```
- Exponat anlegen (201, `POST /api/v1/exponate/index.php` mit CSRF, Beispiel Sonstiges):
  ```json
  {
    "id": 201,
    "titel": "Testexponat Curl",
    "objekt_typ": "sonstiges",
    "kategorie_id": 7,
    "aktenzahl": 1800,
    "epoche": "1945-2005",
    "detail": { "beschreibung": "Sonstiges Detail" }
  }
  ```
- Exponate Liste (GET `/api/v1/exponate/index.php?limit=2`):
  ```json
  [
    {
      "id": 1,
      "inventarnummer": "INV-0001",
      "titel": "Dienstuniform Sommer 1985",
      "objekt_typ": "uniform",
      "kategorie_id": 1,
      "kategorie_name": "Uniformen",
      "aktenzahl": 1200,
      "epoche": "1945-2005",
      "detail": { "art": "Dienstuniform", "rang": "Inspektor", "mannschaft": false, "modell": "Sommer 1985", "anmerkung": "Jacke und Hose" }
    },
    {
      "id": 2,
      "inventarnummer": "INV-0002",
      "titel": "Dienstuniform Winter 1992",
      "objekt_typ": "uniform",
      "kategorie_id": 1,
      "kategorie_name": "Uniformen",
      "aktenzahl": 1200,
      "epoche": "1945-2005",
      "detail": { "art": "Dienstuniform", "rang": "Inspektor", "mannschaft": false, "modell": "Winter 1992", "anmerkung": "Mantel" }
    }
  ]
  ```
- Exponat Detail (GET `/api/v1/exponate/index.php/1`):
  ```json
  {
    "id": 1,
    "inventarnummer": "INV-0001",
    "titel": "Dienstuniform Sommer 1985",
    "objekt_typ": "uniform",
    "kategorie_id": 1,
    "kategorie_name": "Uniformen",
    "aktenzahl": 1200,
    "epoche": "1945-2005",
    "detail": { "art": "Dienstuniform", "rang": "Inspektor", "mannschaft": false, "modell": "Sommer 1985", "anmerkung": "Jacke und Hose" }
  }
  ```
- Media Upload (200, `POST /api/v1/exponate/index.php/1/media` mit CSRF, Textdatei):
  ```json
  {
    "id": 2,
    "exponat_id": 1,
    "dateiname": "exponate/1/367c848bb11f6aa014af1790b8f3d11a.txt",
    "media_url": "/api/v1/exponate/1/media/2/file",
    "titel": "Media 2",
    "beschreibung": null,
    "ist_titelbild": 0,
    "sortierung": 1,
    "mime_typ": "text/plain",
    "dateigroesse": 13,
    "hochgeladen_am": "2025-12-25 10:03:50"
  }
  ```
- Exponat (GET /exponate/1, gekürzt):
  ```json
  {
    "id": 1,
    "inventarnummer": "INV-0001",
    "titel": "Dienstuniform Sommer 1985",
    "beschreibung": "Sommerjacke und Hose, vollständig.",
    "objekt_typ": "uniform",
    "kategorie_id": 1,
    "kategorie_name": "Uniformen",
    "aktenzahl": 1200,
    "epoche": "1945-2005",
    "herkunft": "Polizeidirektion Mitte",
    "herkunft_jahr": 1985,
    "herkunft_notiz": "Aussonderung 2005",
    "standort": "Depot A",
    "raum": "Regal 1",
    "raum_detail": "Box U1",
    "zustand": "gut",
    "zustand_notiz": null,
    "wert": "250.00",
    "wert_jahr": 2020,
    "wert_schaetzer": "Vereinsgutachten",
    "wert_notiz": "Komplett",
    "wert_versicherung": "Sammlungspolice 2021",
    "erstellt_am": "2025-12-25 04:53:25",
    "aktualisiert_am": "2025-12-25 04:53:25",
    "detail": {
      "art": "Dienstuniform",
      "rang": "Inspektor",
      "mannschaft": false,
      "modell": "Sommer 1985",
      "anmerkung": "Jacke und Hose"
    }
  }
  ```

## Admin
- `GET /api/v1/admin/full-backup` → ZIP (SQL + Medien) Download. In Remote-Umgebungen mit WebDAV wird nur die DB gesichert (Cloud-Backup der Medien manuell).
- `GET /api/v1/admin/db-export` → SQL Dump Download.
- `GET /api/v1/admin/webdav-health` → JSON Health-Check fuer WebDAV (nur Admin).

## Referenzdaten
- `GET /api/v1/kategorien` → Liste `[{ id, name, beschreibung }]` (Cache-Control via ETag); `POST` zum Anlegen (Login+CSRF).
- `GET /api/v1/aktenplan` → Liste `[{ aktenzahl, titel, bemerkung }]`; `POST` zum Anlegen (Login+CSRF).

## Offene Punkte
- Felddefinitionen Exponat-CRUD (Stammdaten + objektart-spezifische Tabellen) explizit auflisten.
- Beispiel-Responses/Fehlershapes notieren; Zod-Schemas anlegen.
- Upload-Limits/Dateitypen confirmen (default 2048px/750KB JPEG fuer Bilder, keine Whitelist fuer Nicht-Bilder ausser Extension-Check).
- Prüfen, ob `/api/v1/` Responses exakt den Dokumenten entsprechen (Gegen-Test mit Backend).
