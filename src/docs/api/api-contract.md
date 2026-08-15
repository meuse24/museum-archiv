# API-Vertrag

Stand: 15. August 2026. Die E-Mail-, Einladungs- und Recovery-Verträge sind
implementiert, automatisiert getestet und produktiv ausgerollt.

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
- `POST /api/v1/auth/index.php/email-verification/request` mit `{ "identifier": "E-Mail oder Benutzername" }` → immer `202 { "accepted": true }`; öffentlich, ohne Session-CSRF.
- `POST /api/v1/auth/index.php/email-verification/confirm` mit `{ "token": "…" }` → `204`; bestätigt ausschließlich die E-Mail-Adresse.
- `POST /api/v1/auth/index.php/initial-password/confirm` mit `{ "token": "…", "new_password": "…" }` → `204`; setzt das erste Passwort und bestätigt zugleich die E-Mail-Adresse.
- `POST /api/v1/auth/index.php/password-reset/request` mit `{ "email": "…" }` → immer `202 { "accepted": true }`; öffentlich, ohne Session-CSRF.
- `POST /api/v1/auth/index.php/password-reset/confirm` mit `{ "token": "…", "new_password": "…" }` → `204`; erhöht `auth_version` und entwertet bestehende Sitzungen.
- Ungültige, abgelaufene, verbrauchte oder zweckfremde Tokens ergeben einheitlich `400 { "error": "token_invalid" }`. Die Gültigkeiten betragen 7 Tage für die Ersteinrichtung, 24 Stunden für die E-Mail-Bestätigung und 30 Minuten für den Reset.
- Request-Endpunkte verraten nie, ob ein Konto existiert oder bereit ist. Feste IP-Grenzen und ein zehnminütiger Cooldown je Konto und Zweck begrenzen den Versand.

## User-Verwaltung (Admin)
- Alle Routen verlangen Adminrolle; Mutationen zusätzlich CSRF. Das User-Objekt lautet `{ id, username, email, display_name, role, active, email_verified, password_set, created_at, updated_at }`.
- `GET /api/v1/users` → Array aller nicht soft-gelöschten Konten.
- `POST /api/v1/users` mit `{ username, email, display_name?, role }` → User-Objekt plus `invitation_email_sent` (201). Das Konto besitzt zunächst kein Passwort; ein Feld `password` wird mit `validation_error` abgewiesen.
- `PATCH /api/v1/users/{id}` erlaubt `email`, `display_name`, `role` und `active`, aber kein Passwort. Eine geänderte Adresse setzt `email_verified=false`, widerruft offene Tokens und löst eine neue Einladung oder Bestätigung aus; die Antwort enthält dann `verification_email_sent`.
- `POST /api/v1/users/{id}/invitation` mit `{ "deliver": "mail" }` → `{ "email_sent": boolean, "delivery_status": "sent|cooldown|failed" }`; bei einem bereits vollständig eingerichteten Konto zusätzlich `already_complete=true`.
- `POST /api/v1/users/{id}/invitation` mit `{ "deliver": "link" }` → `{ "invitation_url": "…" }`. Dies ist die einzige Adminantwort mit einem Klartext-Token; der Aufruf wird protokolliert und entwertet ältere Tokens desselben Zwecks.
- `POST /api/v1/users/{id}/password-reset-email` → `{ "email_sent": boolean, "delivery_status": "sent|cooldown|failed" }`. Nur für aktive Konten mit Passwort und bestätigter E-Mail; ein Reset-Link wird niemals zurückgegeben. Damit kann die Adminoberfläche einen Cooldown von einem SMTP-Fehler unterscheiden.
- `DELETE /api/v1/users/{id}` → `204`; Soft-Delete, Passwort und offene Tokens werden ungültig, die echte E-Mail-Adresse wird anonymisiert und damit zur erneuten Verwendung freigegeben.
- Konflikte heißen `duplicate_username` beziehungsweise `duplicate_email` (409). Selbst-Downgrade, Selbst-Deaktivierung und Selbst-Löschung bleiben gesperrt.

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
- Der v2-Client legt nach Zuordnung und Detailtyp zunächst per POST einen Entwurf an und speichert Detail- und Grunddaten anschließend per PATCH mit dessen `version`. `/exponate/neu` oeffnet die Erfassung, `/exponate/{id}/bearbeiten` dieselbe Maske fuer einen bestehenden Datensatz; sie laedt ihren Ausgangszustand aus `/exponate/{id}/formular` und belegt eine vorhandene Bewertung bewusst nicht vor, damit Speichern die Historie nicht verdoppelt. Für alle 18 Detailtyp-Codes ist eine Maske vorhanden. Sie sendet ausschließlich die Spalten der zugehörigen Detailtabelle und die fachlich passenden m:n-Listen; Fahrzeug und die beiden Sonstiges-Typen verwenden nur `modell` beziehungsweise `anmerkung` aus den Grunddaten.
- `GET /api/v1/exponate/{id}` – Listenzeile eines Exponats; 404 bei fehlend oder soft geloescht.
- `GET /api/v1/exponate/code/{code}` – Gleiches wie `{id}`, Code dekodiert die ID. **Einzige Exponatroute ohne Anmeldung**: sie versorgt die Besucherseite `/exponat?code=…`, die im Museum per QR-Code aufgerufen wird. Der Code ist eine kurze, pruefsummengesicherte Kodierung der ID (`ExponatCode` serverseitig, `lib/exponatCode.ts` im Client) - Nachbarnummern lassen sich damit nicht durchprobieren. Ebenfalls ohne Anmeldung lesbar sind die Beilagen des Exponats, weil die Besucherseite daraus das Titelbild bezieht.
- `GET /api/v1/exponate/{id}/ansicht` – Vollstaendig aufgeloeste Lesesicht fuer Detailansicht und Druck: Katalogbezeichnungen statt Fremdschluessel, `detailfelder` und `mehrfachfelder` als Label/Wert-Paare, aktuelle Bewertung und aktive Beilagen. Login erforderlich.
- `GET /api/v1/exponate/{id}/formular` – Rohform in genau der Gestalt, die `POST`/`PATCH` entgegennehmen (Detailzeile, m:n-Listen, `version`). Grundlage der Bearbeitungsmaske. Login erforderlich.
- `GET /api/v1/exponate/{id}/print` – HTML-Einzelblatt mit allen Grunddaten, Detailfeldern, Zuordnungen, Bewertung und Beilagen (Login erforderlich).
- `GET /api/v1/exponate/print` – HTML-Liste; uebernimmt die Filter der Listenabfrage plus `limit`/`offset`.
- `GET /api/v1/exponate/export` – CSV derselben Auswahl, Semikolon-getrennt mit UTF-8-BOM und `Content-Disposition`. Enthaelt alle Grunddaten inklusive Verfuegbarkeit, Herkunft und Versicherungsstatus, laeuft seitenweise bis zum Ende und praefixt Werte, die mit `=`, `+`, `-` oder `@` beginnen, mit einem Apostroph (Schutz vor CSV-Injection).
- `GET|POST /api/v1/exponate/{id}/werte` – Bewertungshistorie lesen und ergaenzen. Werte werden nie ueberschrieben, deshalb gibt es hier kein PATCH und kein DELETE. Genau ein Eintrag traegt `ist_aktuell = true`. Schaetzwerte sind kein Besucherinhalt: schon das Lesen verlangt eine Anmeldung.
- Fehlermuster: `validation_error` (400, `fields`-Map), `not_found` (404), `duplicate_titelbild`/`duplicate_attachment` (409), `version_conflict` (409), `incomplete_exhibit` (422), `csrf_token_missing|invalid` (403). Mutations erfordern Login + CSRF.

### Exponat Felder (Grunddaten)
`objektnummer` (unique, serverseitig vergeben), `bezeichnung`, `zuordnung_id` (aus dem Detailtyp abgeleitet), `detailtyp_id`, `standort_id`, `raum_id`, `ablage_id`, `ablage_fach`, `verfuegbarkeit_id`, `herkunftsart_id`, `herkunft_name`, `herkunft_jahr`, `herkunft_akte`, `zustand_id`, `ist_versichert`, `modell`, `besonderheit`, `anmerkung`, `erfassungs_status`, `version`, `created_at/by`, `updated_at/by`, `deleted_at`. Massgeblich ist `src/database/v2/01_ddl.sql`.

### Detailfelder je Detailtyp
18 Detailtyp-Codes auf 11 CTI-Tabellen; drei Typen (`dt_fahrzeug`, `dt_sonstiges`, `dt_papier_sonstiges`) haben keine Detailzeile und beschreiben sich ueber `modell`/`anmerkung` in den Grunddaten. Die erlaubten Spalten je Tabelle stehen in `ExponatService::DETAIL_SPALTEN`, die Zuordnung Code → Tabelle in `Detailtypen.php`.

### Berichte
- `GET /api/v1/berichte/versicherung` – Summe der jeweils juengsten Bewertung je Standort, dazu versicherte Teilsumme, Bewertungsjahresspanne und die Zahl noch unbewerteter Exponate. Optional `standort_id` und `nur_versichert=1`.
- `GET /api/v1/berichte/unvollstaendig` – `v_exponat_unvollstaendig` mit getrennten Listen `fehlende_felder` (blockierend) und `hinweise` (empfohlen).
- `GET /api/v1/berichte/konsistenz` – `v_exponat_konsistenz` mit Gruppierung je Pruefzweig. Im Normalbetrieb leer.
- Beide liefern `totalItems` und `nach_pruefung` aus der vollstaendigen View sowie `abgeschnitten`/`limit` fuer die ausgelieferte Seite. `totalItems` ist also nie die Laenge von `items`.
- Alle drei verlangen eine Anmeldung und antworten nur gegen `museum_v2`.

### Response-/Fehler-Shapes
- Erfolg (JSON): `GET /exponate` liefert `{ items, currentPage, pageSize, totalItems, totalPages, sortBy, sortDir, searchMode }`.
- Fehler: `{ error: string, ...extra }`; bei `validation_error` zusätzlich `fields`-Map, bei `incomplete_exhibit` die Liste `fields`, bei `version_conflict` die aktuelle Fassung unter `current`.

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
- Filter-Validierungsfehler (400, `GET /api/v1/exponate/index.php?raum_id=1` ohne `standort_id`):
  ```json
  { "error": "validation_error", "fields": { "standort_id": "required_for_raum_id" } }
  ```
- Exponat anlegen (201, `POST /api/v1/exponate/index.php` mit CSRF):
  ```json
  {
    "id": 42,
    "objektnummer": "EXP-2026-0042",
    "bezeichnung": "Handbuch der Gendarmerie",
    "zuordnung_id": 3,
    "detailtyp_id": 9,
    "detailtyp_code": "dt_buch",
    "erfassungs_status": "entwurf",
    "version": 1,
    "detail": { "werktitel": "Handbuch der Gendarmerie", "autor": "Muster, Anton", "erscheinungsjahr": 1954 },
    "epoche_ids": [5],
    "wert": null
  }
  ```
- Versionskonflikt (409, `PATCH` mit veralteter `version`):
  ```json
  { "error": "version_conflict", "current": { "id": 42, "version": 3 } }
  ```
- Unvollstaendiger Abschluss (422):
  ```json
  { "error": "incomplete_exhibit", "fields": ["Standort", "Zustand", "Epoche"] }
  ```
- Bewertungshistorie (200, `GET /api/v1/exponate/index.php/42/werte`):
  ```json
  [
    { "id": 7, "betrag_eur": 400, "bewertungsjahr": 2024, "schaetzer_bezeichnung": null, "ist_aktuell": true },
    { "id": 3, "betrag_eur": 250.5, "bewertungsjahr": 2020, "schaetzer_bezeichnung": "Externer Gutachter", "ist_aktuell": false }
  ]
  ```
- Versicherungsreport (200, `GET /api/v1/berichte/index.php?_path=versicherung`):
  ```json
  {
    "standorte": [
      { "standort_id": 1, "standort_bezeichnung": "LPD Bregenz", "anzahl": 12, "anzahl_bewertet": 10,
        "anzahl_ohne_bewertung": 2, "summe_eur": 4600.25, "summe_versichert_eur": 4000,
        "aeltestes_bewertungsjahr": 2018, "neuestes_bewertungsjahr": 2026 }
    ],
    "gesamt": { "anzahl": 12, "anzahl_bewertet": 10, "anzahl_ohne_bewertung": 2, "summe_eur": 4600.25, "summe_versichert_eur": 4000 }
  }
  ```
- Konsistenzbefund (200, `GET /api/v1/berichte/index.php?_path=konsistenz`):
  ```json
  {
    "items": [ { "exponat_id": 9, "objektnummer": "EXP-2026-0009",
                 "pruefung": "raum_gehoert_nicht_zum_standort", "befund": "raum_id=3 liegt in standort_id=2" } ],
    "totalItems": 1,
    "nach_pruefung": [ { "pruefung": "raum_gehoert_nicht_zum_standort", "anzahl": 1 } ]
  }
  ```


## Admin

Alle Routen erfordern die Rolle `admin`; ohne Sitzung `401`, als Erfasser `403`. Eine
Sicherung enthält jeden Datensatz und jeden Passwort-Hash.

- `GET /api/v1/admin/db-export` → SQL-Dump als Download (`Content-Disposition: attachment`).
  Enthält Tabellen **und** Views; Views werden nach den Tabellen erzeugt, die `DEFINER`-Klausel
  wird entfernt. Vor der Auslieferung geprüft: fehlt eine Tabelle oder View, antwortet die Route
  mit `backup_incomplete` (500) und `fehlend: [...]`, statt eine unbrauchbare Datei auszuliefern.
- `GET /api/v1/admin/full-backup` → ZIP mit `database.sql`, `README.txt` und den Beilagen unter
  `uploads/`. Dieselbe Prüfung wie oben, dazu ein Abgleich Pfad für Pfad: Jede aktive Beilage
  (`deleted_at IS NULL AND datei_fehlt = 0`) muss als Eintrag im Archiv liegen. Fehlt **jede**
  erwartete Datei, bricht die Sicherung ab — dann stimmt der Pfad nicht. Einzelne Fehlstellen
  brechen nicht ab, werden aber in der `README.txt` namentlich aufgeführt; dort steht auch, wie
  viele der erfassten Beilagen enthalten sind. Liegt der Dateispeicher fern (Profil `remote`,
  WebDAV), enthält das Archiv die Beilagen nicht — die `README.txt` sagt das ausdrücklich.
- `GET /api/v1/admin/wartung` → JSON-Bericht ohne Seiteneffekte:
  `{ geprueft_am, konsistenz: { befunde, items, abgeschnitten }, unvollstaendig: { datensaetze,
  abgeschnitten }, beilagen: { befunde, nach_typ, items } }`. Ist der Dateispeicher nicht
  erreichbar, steht unter `beilagen` stattdessen `{ fehler }` — die übrigen Zahlen bleiben gültig.
  Bereinigt wird nichts; das bleibt `api/bin/nachtlauf.php --apply` vorbehalten.
- `GET /api/v1/admin/webdav-health` → JSON Health-Check fuer WebDAV (nur Admin).

## Referenzdaten
- `GET /api/v1/aktenplan` → Liste `[{ aktenzahl, titel, bemerkung }]`; `POST` zum Anlegen (Login+CSRF).

## Offene Punkte
- Felddefinitionen Exponat-CRUD (Stammdaten + objektart-spezifische Tabellen) explizit auflisten.
- Beispiel-Responses/Fehlershapes notieren; Zod-Schemas anlegen.
- Upload-Limits/Dateitypen confirmen (default 2048px/750KB JPEG fuer Bilder, keine Whitelist fuer Nicht-Bilder ausser Extension-Check).
- Prüfen, ob `/api/v1/` Responses exakt den Dokumenten entsprechen (Gegen-Test mit Backend).
