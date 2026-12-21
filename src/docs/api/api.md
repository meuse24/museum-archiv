# API-Referenz

Stand: 15. August 2026. Diese Datei ist die einzige Endpunktreferenz der API.
Das CSRF-Verfahren beschreibt [`csrf-protection.md`](csrf-protection.md).

---

## Pfadform: so werden die Endpunkte wirklich aufgerufen

**Die kurzen Pfade dieser Referenz sind logische Namen, keine URLs.** Es gibt
keinen Rewrite, der `/api/v1/auth/login` auflöst — ein solcher Aufruf endet mit
`404`. Die `.htaccess` liefert nur vorhandene Dateien aus und schickt alles
Übrige an die SPA.

Jeder Endpunkt wird über die `index.php` seiner Ressource angesprochen, der
Rest des Pfades folgt als `PATH_INFO` oder als Query-Parameter `_path`:

| Logischer Name | Tatsächlicher Aufruf |
|---|---|
| `GET /api/v1/auth/csrf-token` | `GET /api/v1/auth/index.php/csrf-token` |
| `POST /api/v1/auth/password-reset/request` | `POST /api/v1/auth/index.php/password-reset/request` |
| `PATCH /api/v1/users/{id}` | `PATCH /api/v1/users/index.php/{id}` |
| `GET /api/v1/exponate?q=…` | `GET /api/v1/exponate/index.php?q=…` |
| `GET /api/v1/berichte/versicherung` | `GET /api/v1/berichte/index.php?_path=versicherung` |

Der Client erledigt das selbst: `buildApiUrl()` in `src/client/src/lib/api.ts`
setzt jeden logischen Pfad in diese Form um. Wer mit curl testet oder einen
Endpunkt ergänzt, muss sie dagegen ausschreiben.

## Grundlagen

- Alle Endpunkte liegen unter `/api/v1/…`. Einen Alias ohne Version gibt es
  nicht: Unterhalb von `src/api/` existiert allein das Verzeichnis `v1`. Die
  Konsolidierung darauf ist am 26.12.2025 abgeschlossen worden.
- Fehler antworten mit `{ "error": "<code>", … }`. Bei `validation_error` kommt
  eine `fields`-Map dazu, bei `incomplete_exhibit` eine `fields`-Liste, bei
  `version_conflict` die aktuelle Serverfassung unter `current`.
- Die API setzt in jeder Antwort `X-Request-Id`. Der Client darf den Header
  selbst mitgeben (maximal 64 Zeichen aus `[A-Za-z0-9._-]`), um Logs zu
  korrelieren.
- Anmeldung läuft über eine Server-Session mit dem Cookie `museum_session`.
  Mutationen verlangen zusätzlich ein CSRF-Token, Ausnahmen siehe
  [`csrf-protection.md`](csrf-protection.md).
- Für Cross-Origin-Zugriffe muss der Client Cookies senden und
  `MUSEUM_CORS_CREDENTIALS=1` gesetzt sein.

### CORS

Ist `MUSEUM_CORS_ORIGINS` gesetzt, beantwortet die API Anfragen mit
`Origin`-Header zusätzlich mit `Access-Control-Allow-Origin` (passender Origin
oder `*`), `Access-Control-Allow-Methods` und `Access-Control-Allow-Headers`.
`OPTIONS` wird mit `204` beantwortet. `Access-Control-Allow-Origin: *` sendet
die API nur, wenn `MUSEUM_CORS_CREDENTIALS` **nicht** aktiv ist — so verlangt
es die Browser-Spezifikation.

---

## Authentifizierung

Das v2-Seed enthält bewusst kein Passwort. Das erste Admin-Konto legt
`src/api/bin/create-admin.php` über die Kommandozeile an, siehe
[`../development/docker.md`](../development/docker.md).

- `POST /api/v1/auth/login`
  - Body: `{ "username": "…", "password": "…" }`
  - Antwort: `{ id, username, display_name, role }` mit `role` aus `erfasser|admin`
  - Fehler: `invalid_credentials` (401), `validation_error` (400)
  - Abgewiesen werden inaktive, soft-gelöschte, unbestätigte und noch
    passwortlose Konten — einheitlich als `invalid_credentials`, damit der
    Kontostatus nicht nach außen dringt.
  - Kein CSRF-Token nötig; eigenes Limit von fünf Versuchen je Minute und IP.
- `GET /api/v1/auth/me`
  - Antwort: `{ id, username, display_name, role }`
  - Fehler: `unauthorized` (401), auch wenn das Konto inzwischen deaktiviert
    oder die Sitzungsversion überholt wurde
- `POST /api/v1/auth/logout` → `204`, CSRF nötig
- `GET /api/v1/auth/csrf-token`
  - Antwort: `{ "csrf_token": "<64 Hex-Zeichen>" }`, an die Sitzung gebunden,
    Rotation nach 24 Stunden
- `POST /api/v1/auth/password`
  - Body: `{ "old_password": "…", "new_password": "…" }` → `204`, CSRF nötig
  - Ändert das Passwort der eigenen Sitzung. Policy: mindestens 8 Zeichen mit
    Buchstabe und Ziffer.
  - Fehler: `old_password_incorrect` (400), `validation_error` (400),
    `unauthorized` (401)
  - Erhöht `auth_version` und entwertet damit die übrigen Sitzungen desselben
    Kontos; die aufrufende Sitzung wird mitgeführt.

---

## E-Mail, Einladung und Passwort-Wiederherstellung

Neue Konten entstehen ohne Passwort. Der Empfänger setzt es über einen
einmaligen Einladungslink und bestätigt damit zugleich seine Adresse. Über die
Benutzer-API lässt sich ein Passwort weder anlegen noch ändern.

### Öffentliche Endpunkte

Bewusst ohne Session-CSRF, dafür mit festen IP-Grenzen und einem
kontobezogenen Cooldown.

| Endpunkt | Body | Erfolg |
|---|---|---|
| `POST /api/v1/auth/email-verification/request` | `{ "identifier": "E-Mail oder Benutzername" }` | `202 { "accepted": true }` |
| `POST /api/v1/auth/email-verification/confirm` | `{ "token": "…" }` | `204` |
| `POST /api/v1/auth/initial-password/confirm` | `{ "token": "…", "new_password": "…" }` | `204` |
| `POST /api/v1/auth/password-reset/request` | `{ "email": "…" }` | `202 { "accepted": true }` |
| `POST /api/v1/auth/password-reset/confirm` | `{ "token": "…", "new_password": "…" }` | `204` |

Die Anforderungs-Endpunkte antworten immer gleich — unabhängig davon, ob ein
Konto existiert, bereit ist oder der Cooldown den Versand gerade unterdrückt.

### Tokens

| Zweck | Wirkung beim Einlösen | Gültigkeit |
|---|---|---|
| `initial_password` | setzt das Passwort und bestätigt die Adresse | 7 Tage |
| `email_verification` | bestätigt nur die Adresse | 24 Stunden |
| `password_reset` | setzt nur das Passwort | 30 Minuten |

- Tokens sind zweckgebunden, einmalig verwendbar und nur als SHA-256-Hash
  gespeichert. Ein neues Token desselben Zwecks entwertet das vorherige.
- Ungültige, abgelaufene, verbrauchte und zweckfremde Tokens liefern
  einheitlich `400 { "error": "token_invalid" }`.
- Ein erfolgreicher Reset erhöht `auth_version` und macht bestehende
  Sitzungen ungültig.
- E-Mail-Links tragen das Token im URL-Fragment; das Frontend liest es einmal
  und entfernt es sofort aus der sichtbaren Adresse. Fragmente erreichen weder
  Apache noch dessen Zugriffslogs.
- Zusätzlich zum IP-Limit ist der Versand je Konto und Zweck zehn Minuten lang
  gedrosselt. Der Cooldown wird vollständig in SQL gegen `UTC_TIMESTAMP()`
  ausgewertet, kann also von abweichenden PHP- oder Datenbank-Zeitzonen weder
  verlängert noch umgangen werden.

---

## Benutzerverwaltung (Admin)

Alle Routen verlangen die Rolle `admin`, Mutationen zusätzlich CSRF. Das
Benutzerobjekt lautet:

```json
{ "id": 1, "username": "admin", "email": "admin@example.org", "display_name": "Administrator",
  "role": "admin", "active": true, "email_verified": true, "password_set": true,
  "created_at": "…", "updated_at": "…" }
```

`email_verified` und `password_set` erlauben der Oberfläche die Unterscheidung
zwischen „Einladung offen", „Bestätigung ausständig" und einem eingerichteten
Konto.

- `GET /api/v1/users` → Array aller nicht soft-gelöschten Konten
- `POST /api/v1/users`
  - Body: `{ "username": "…", "email": "…", "display_name": "…"?, "role": "erfasser|admin" }`
  - Antwort: Benutzerobjekt plus `invitation_email_sent` und
    `invitation_delivery_status` (201)
  - Legt das Konto ohne Passwort an und versucht anschließend, die Einladung
    zu versenden. Ein übergebenes `password` wird als `not_allowed` abgewiesen.
- `PATCH /api/v1/users/{id}`
  - Body: beliebige Kombination aus `email`, `display_name`, `role`, `active`
  - Antwort: Benutzerobjekt, bei Adressänderung zusätzlich
    `verification_email_sent`
  - Eine geänderte Adresse setzt `email_verified` zurück, widerruft offene
    Tokens und löst passend zum Kontostand eine neue Einladung oder
    Bestätigung aus. Ein gesetztes Passwort bleibt erhalten.
- `POST /api/v1/users/{id}/invitation`
  - `{ "deliver": "mail" }` → `{ "email_sent": bool, "delivery_status": "sent|cooldown|failed" }`;
    bei einem vollständig eingerichteten Konto stattdessen
    `{ "email_sent": false, "already_complete": true }`
  - `{ "deliver": "link" }` → `{ "invitation_url": "…" }`, ohne Mailversand
  - `delivery_status` trennt den Cooldown vom SMTP-Fehler, sodass die
    Oberfläche nicht beides als Störung anzeigt.
  - Der Link-Weg ist die einzige Stelle, an der ein Klartext-Token eine
    Antwort verlässt. Der Aufruf wird protokolliert und entwertet ältere
    Tokens desselben Zwecks; er unterliegt nicht dem Versand-Cooldown, weil
    vom vorherigen Token nur der Hash existiert.
- `POST /api/v1/users/{id}/password-reset-email`
  - Body: `{}` → `{ "email_sent": bool, "delivery_status": "sent|cooldown|failed" }`
  - Nur für aktive, bestätigte Konten mit gesetztem Passwort, sonst
    `account_not_ready` (409). Ein Reset-Link wird **niemals** zurückgegeben —
    sonst könnte ein Admin ein bestehendes Konto übernehmen, ohne dass dessen
    Besitzer es bemerkt.
- `DELETE /api/v1/users/{id}` → `204`
  - Soft-Delete: Passwort entfernen, offene Tokens widerrufen, Adresse
    anonymisieren und damit für ein neues Konto freigeben.

Fehler: `unauthorized` (401), `forbidden` (403), `validation_error` (400),
`duplicate_username` beziehungsweise `duplicate_email` (409). Gesperrt sind
Selbst-Löschung (`cannot_delete_self`), Selbst-Deaktivierung
(`cannot_deactivate_self`) und das eigene Rollen-Downgrade
(`cannot_demote_self`).

---

## Kataloge

Alle lesenden Antworten enthalten ausschließlich `aktiv = 1 AND deleted_at IS NULL`
und sind nach `sortierung`, `bezeichnung` geordnet. Unbekannte Katalognamen
liefern 404 und werden nie als Tabellenname übernommen;
`katalog_detailtyp.detail_tabelle` ist kein Bestandteil der API.

- `GET /api/v1/kataloge/{name}` — freigegebener flacher Katalog
- `GET /api/v1/kataloge/zuordnungen/{id}/detailtypen`
- `GET /api/v1/kataloge/standorte/{id}/raeume`
- `GET /api/v1/kataloge/raeume/{id}/ablagen`
- `GET /api/v1/kataloge/verwendungsgruppen/{id}/dienstgrade`
- `GET /api/v1/kataloge/uniformarten?detailtyp_id={id}`
- `GET /api/v1/kataloge/epochen` — Wurzelepochen mit rekursivem `children`

### Katalogverwaltung (Admin, CSRF)

- `GET /api/v1/kataloge/{name}/verwaltung` — auch stillgelegte Werte samt
  `active`, bei hierarchischen Katalogen zusätzlich `parent_id`
- `POST /api/v1/kataloge/{name}` — `{ bezeichnung, sortierung?, parent_id?, nur_neu?, hat_unterart? }`.
  Der Server erzeugt den dauerhaften `code` aus der Bezeichnung und gegebenenfalls
  dem übergeordneten Eintrag, etwa `st_frastanz__buero` für „Büro“ in Frastanz.
  Bereits vergebene Codes erhalten einen Zusatz wie `_2` oder `_3`. Der Code
  bleibt auf 60 Zeichen begrenzt. Ältere Clients dürfen `code` weiterhin vorgeben.
  Die Schnellanlage setzt `nur_neu: true`. Bei einer vorhandenen Bezeichnung
  unter demselben übergeordneten Eintrag folgt HTTP 409 mit `catalog_duplicate`.
  Das gilt auch für stillgelegte Werte. Nur bei `ausruestungsarten` ist
  `hat_unterart` zulässig. Der Wert `true` macht die Taschenart erforderlich.
- `PATCH /api/v1/kataloge/{name}/{id}` — `bezeichnung`, `sortierung` und/oder
  `active`; der `code` bleibt unveränderlich
- `DELETE /api/v1/kataloge/{name}/{id}` — `204`, setzt nur `aktiv = 0`;
  bestehende Referenzen bleiben erhalten
- `POST /api/v1/kataloge/{name}/{id}/zusammenfuehren` — `{ "ziel_id": 123 }`
  hängt alle Referenzen transaktional um und legt die Quelle still

Kinder lassen sich nur unter aktiven, nicht gelöschten Elternwerten anlegen
oder reaktivieren. Zusammenführen ist bei hierarchischen Katalogen nur
innerhalb desselben Elternwerts zulässig.

---

## Exponate

### Liste und Suche

`GET /api/v1/exponate` liefert
`{ items, currentPage, pageSize, totalItems, totalPages, sortBy, sortDir, searchMode }`.

- Filter: `q`, `zuordnung_id`, `detailtyp_id`, die Standortkaskade
  `standort_id` → `raum_id` → `ablage_id`, `epoche_id`, `zustand_id` und
  `erfassungs_status=entwurf|abgeschlossen`. `raum_id` verlangt `standort_id`,
  `ablage_id` zusätzlich `raum_id`.
- `q` ist auf 200 Zeichen begrenzt und durchsucht `bezeichnung`, `modell`,
  `besonderheit` und `anmerkung` über `ft_exponat_suche`. Bei weniger als 20
  Volltexttreffern ergänzt ein escaped `LIKE`-Fallback Wortteile und deutsche
  Komposita, etwa `Mantel` in `Dienstmantel`. `searchMode` meldet `none`,
  `fulltext` oder `fulltext_like`.
- Paginiert wird ausschließlich mit `page`/`pageSize`. `sort_by` erlaubt `id`,
  `objektnummer`, `bezeichnung`, `detailtyp`, `standort`, `zustand`, `status`
  und `aktualisiert`.
- Soft-gelöschte Exponate erscheinen nie.

### Mutationen

Alle Schreiboperationen laufen über `ExponatService`.

- `POST /api/v1/exponate` → `201` mit `Location`. Nötig ist mindestens
  `detailtyp_id`; `zuordnung_id` leitet der Server daraus ab, die
  `objektnummer` vergibt er atomar.
- `PATCH|PUT /api/v1/exponate/{id}` verlangt die gelesene `version` und
  liefert die aktualisierte Fassung mit erhöhter Version.
- `DELETE /api/v1/exponate/{id}` verlangt dieselbe Fassung als
  `If-Match: "{version}"` und antwortet `204`; in v2 ein Soft-Delete.
- Veraltete Fassungen liefern `409 { "error": "version_conflict", "current": { … } }`.
- `detail` akzeptiert ausschließlich die Felder der zugehörigen CTI-Tabelle.
  Die sechs m:n-Listen heißen `epoche_ids`, `zustandsanmerkung_ids`,
  `verwendungsgruppe_ids`, `ausruestungsart_ids`, `darstellung_ids` und
  `dienstgrad_ids`. Ein Detailtyp-Wechsel löscht die bisherige Detailzeile
  transaktional, bevor die neue entsteht.
- Der Statuswechsel auf `abgeschlossen` prüft die Pflichtfelder aus
  `v_exponat_unvollstaendig`. Lücken liefern `422 { "error": "incomplete_exhibit", "fields": [...] }`;
  die Hinweise „kein Titelbild" und „keine Bewertung" blockieren bewusst nicht.
- Jede erfolgreiche Mutation schreibt in derselben Transaktion genau einen
  Eintrag nach `exponat_aenderung` (`anlage`, `aenderung`, `abschluss`,
  `loeschung`) mit Benutzer und JSON-Diff. Fehlgeschlagene Mutationen
  hinterlassen keinen Eintrag.
- Optional ergänzt `wert: { betrag_eur, bewertungsjahr, schaetzer_id?, anmerkung? }`
  eine Bewertung als neue Zeile in `exponat_wert_historie`. Vorhandene Werte
  werden nie überschrieben; die Antwort liefert unter `wert` die aktuelle
  Bewertung aus `v_exponat_aktueller_wert` oder `null`.
- `POST /api/v1/exponate/{id}/duplizieren` → `201` mit `Location`. Für die
  Serienerfassung: übernommen werden Detailtyp, Standortkaskade inklusive
  `ablage_fach`, Herkunftsfelder und `epoche_ids`; Bezeichnung, Detailfelder,
  Bewertung und übrige Fachdaten bleiben leer. Unbekannte oder gelöschte
  Quellen liefern 404.

### Lesen

- `GET /api/v1/exponate/{id}` — Listenzeile; 404 bei fehlend oder gelöscht
- `GET /api/v1/exponate/code/{code}` — **einzige Exponatroute ohne Anmeldung**.
  Sie versorgt die Besucherseite `/exponat?code=…`, die im Museum per QR-Code
  aufgerufen wird. Der Code kodiert die ID kurz und prüfsummengesichert
  (`ExponatCode` serverseitig, `lib/exponatCode.ts` im Client), Nachbarnummern
  lassen sich nicht durchprobieren. Ohne Anmeldung lesbar sind auch die
  Beilagen des Exponats, weil die Besucherseite daraus das Titelbild bezieht.
- `GET /api/v1/exponate/{id}/ansicht` — aufgelöste Lesesicht mit
  Katalogbezeichnungen statt Fremdschlüsseln, `detailfelder` und
  `mehrfachfelder` als Label/Wert-Paare, aktueller Bewertung und aktiven
  Beilagen
- `GET /api/v1/exponate/{id}/formular` — Rohform in genau der Gestalt, die
  POST und PATCH entgegennehmen; Grundlage der Bearbeitungsmaske
- `GET|POST /api/v1/exponate/{id}/werte` — Bewertungshistorie lesen und
  ergänzen. Kein PATCH und kein DELETE, weil Werte nie überschrieben werden;
  genau ein Eintrag trägt `ist_aktuell = true`. Schätzwerte sind kein
  Besucherinhalt, schon das Lesen verlangt eine Anmeldung.
- `GET /api/v1/exponate/{id}/print` — HTML-Einzelblatt mit Grunddaten,
  Detailfeldern, Zuordnungen, Bewertung und Beilagen
- `GET /api/v1/exponate/print` — HTML-Druckliste der Suchergebnisse; übernimmt
  die Listenfilter plus `limit`/`offset`, sortiert nach `objektnummer ASC`
- `GET /api/v1/exponate/export` — CSV derselben Auswahl, Semikolon-getrennt mit
  UTF-8-BOM. Läuft seitenweise bis zum Ende und stellt Werten, die mit `=`,
  `+`, `-` oder `@` beginnen, ein Apostroph voran (Schutz vor CSV-Injection).

### Beilagen

Unter `/api/v1/exponate/{id}/beilagen`.

- `GET` listet nur aktive Einträge mit Originalname, MIME-Typ, Größe,
  Beschriftung, Urheber, Aufnahmedatum, Sortierung, Titelbild- und Fehlstatus
  sowie `download_url` und `preview_url`. UUID, Storage-Pfad und Prüfsumme
  verlassen die API nie.
- `POST` erwartet `multipart/form-data` mit `file` (JPEG, PNG, WebP, GIF oder
  PDF) und optional `beschriftung`, `urheber`, `aufnahmedatum`, `sortierung`,
  `ist_titelbild`. JPEG und undurchsichtige PNG werden auf maximal 2400 px
  begrenzt und als JPEG kodiert; transparente PNG bleiben PNG, WebP bleibt bei
  vorhandener GD-Unterstützung WebP, GIF und PDF bleiben unverändert. Die
  EXIF-Orientierung wird vor dem Skalieren angewendet. Erst danach berechnet
  die API MIME, Endung, Größe und SHA-256.
- Fehler: `409 duplicate_attachment` bei gleicher Prüfsumme am selben Exponat,
  `409 duplicate_titelbild` beim zweiten aktiven Titelbild, `413` bei zu hohen
  Pixel- oder Speicheranforderungen, `422` bei unlesbaren Bilddaten, `503` bei
  fehlender GD-/EXIF-Umgebung.
- `PATCH .../{beilage_id}` ändert `beschriftung`, `urheber`, `aufnahmedatum`,
  `sortierung` und `ist_titelbild`.
- `PATCH .../order` erwartet `{ "order": [id, …] }` mit allen aktiven Beilagen.
- `DELETE .../{beilage_id}` ist ein Soft-Delete; die Datei bleibt 30 Tage
  erhalten.
- `GET .../{beilage_id}/file` streamt die Datei und baut den sichtbaren
  Downloadnamen bei jeder Anfrage aus der aktuellen Objektnummer. `?inline=1`
  dient ausschließlich der geschützten Bildvorschau.

### Datenmodell in Kürze

Grunddaten: `objektnummer` (eindeutig, serverseitig vergeben), `bezeichnung`,
`zuordnung_id` (aus dem Detailtyp abgeleitet), `detailtyp_id`, `standort_id`,
`raum_id`, `ablage_id`, `ablage_fach`, `verfuegbarkeit_id`, `herkunftsart_id`,
`herkunft_name`, `herkunft_jahr`, `herkunft_akte`, `zustand_id`,
`ist_versichert`, `modell`, `besonderheit`, `anmerkung`, `erfassungs_status`,
`version`, `created_at/by`, `updated_at/by`, `deleted_at`. Maßgeblich bleibt
`src/database/v2/01_ddl.sql`.

18 Detailtyp-Codes verteilen sich auf 11 CTI-Tabellen. Drei Typen
(`dt_fahrzeug`, `dt_sonstiges`, `dt_papier_sonstiges`) haben keine Detailzeile
und beschreiben sich über `modell` und `anmerkung` in den Grunddaten. Die
erlaubten Spalten je Tabelle stehen in `ExponatService::DETAIL_SPALTEN`, die
Zuordnung Code → Tabelle in `Detailtypen.php`.

---

## Berichte

Alle drei verlangen eine Anmeldung und antworten nur gegen `museum_v2`.

- `GET /api/v1/berichte/versicherung` — Summe der jeweils jüngsten Bewertung je
  Standort, dazu versicherte Teilsumme, Bewertungsjahresspanne und die Zahl
  unbewerteter Exponate. Optional `standort_id` und `nur_versichert=1`.
- `GET /api/v1/berichte/unvollstaendig` — `v_exponat_unvollstaendig` mit
  getrennten Listen `fehlende_felder` (blockierend) und `hinweise` (empfohlen)
- `GET /api/v1/berichte/konsistenz` — `v_exponat_konsistenz`, gruppiert je
  Prüfzweig; im Normalbetrieb leer

Die Berichte liefern `totalItems` und `nach_pruefung` aus der vollständigen
View sowie `abgeschnitten`/`limit` für die ausgelieferte Seite. `totalItems`
ist also nie die Länge von `items`.

---

## Referenzdaten

- `GET /api/v1/aktenplan` → `[{ aktenzahl, titel, bemerkung }]`
- `POST /api/v1/aktenplan` legt einen Eintrag an; Login und CSRF nötig

---

## Admin

Alle Routen erfordern die Rolle `admin` — ohne Sitzung `401`, als Erfasser
`403`. Eine Sicherung enthält jeden Datensatz und jeden Passwort-Hash.

- `GET /api/v1/admin/db-export` — SQL-Dump als Download
  (`Content-Disposition: attachment`). Enthält Tabellen **und** Views; Views
  entstehen nach den Tabellen, die `DEFINER`-Klausel wird entfernt. Fehlt vor
  der Auslieferung eine Tabelle oder View, antwortet die Route mit
  `backup_incomplete` (500) und `fehlend: [...]`, statt eine unbrauchbare Datei
  auszuliefern.
- `GET /api/v1/admin/full-backup` — ZIP mit `database.sql`, `README.txt` und
  den Beilagen unter `uploads/`. Dieselbe Prüfung wie beim Dump, dazu ein
  Abgleich Pfad für Pfad: Jede aktive Beilage
  (`deleted_at IS NULL AND datei_fehlt = 0`) muss im Archiv liegen. Fehlt
  **jede** erwartete Datei, bricht die Sicherung ab — dann stimmt der Pfad
  nicht. Einzelne Fehlstellen brechen nicht ab, werden aber in der `README.txt`
  namentlich aufgeführt. Liegt der Dateispeicher fern (Profil `remote`,
  WebDAV), enthält das Archiv keine Beilagen; die `README.txt` sagt das
  ausdrücklich. Benötigt die PHP-Erweiterung ZipArchive.
- `GET /api/v1/admin/speicher` — Speicherstatus als
  `{ mode, used_bytes, available_bytes, capacity_bytes, usage_ratio, warning, source, estimated }`.
  `source` ist `webdav_quota`, wenn der Provider eine RFC-4331-Quota liefert,
  sonst die als `estimated` markierte Summe aus `exponat_beilage`. `warning`
  wird ab 80 Prozent Auslastung gesetzt.
- `GET /api/v1/admin/webdav-health` — Storage- und Bildverarbeitungs-Check.
  Antwort mit `ok`, `mode`, bei WebDAV `status` und `duration_ms`, dazu
  `image_processing` mit `compression_enabled`, `gd`, `exif`, `webp` und
  `ready`. `php_limits` weist `upload_max_filesize`, `post_max_size`,
  `memory_limit`, `max_execution_time_seconds` und die daraus samt
  Anwendungslimit berechnete effektive Uploadgrenze aus. Zugangsdaten enthält
  die Antwort nicht.
- `GET /api/v1/admin/logs` — Loggerstatus und höchstens 100 bereinigte
  Ereignisse in absteigender Reihenfolge. Die Route akzeptiert keine Pfad-,
  Filter-, Zeitraum-, Cursor- oder Limitparameter und antwortet mit
  `Cache-Control: no-store`. Pro Ereignis werden nur Zeitpunkt, Level,
  Event-Name, Request-ID sowie optional Methode, normalisierte Route,
  HTTP-Status, interne Akteur-ID und freigegebene Zähler/IDs ausgeliefert.
  Fehlermeldungen, Dateipfade, SQL-Texte, unbekannter Kontext und Stacktraces
  verlassen den Server nicht. Die Antwortform ist
  `{ logging: { enabled, readable, writable, size_bytes, last_event_at, retention_days, last_write_failed }, events: [...] }`.
- `GET /api/v1/admin/wartung` — Bericht ohne Seiteneffekte:
  `{ geprueft_am, konsistenz: { befunde, items, abgeschnitten }, unvollstaendig: { datensaetze, abgeschnitten }, beilagen: { befunde, nach_typ, items } }`.
  Ist der Dateispeicher nicht erreichbar, steht unter `beilagen` stattdessen
  `{ fehler }`; die übrigen Zahlen bleiben gültig.
- `POST /api/v1/admin/wartung-ausfuehren` — führt die Aufräumarbeiten
  tatsächlich aus: abgelaufene Beilagen löschen, Zwischendateien entfernen,
  verwaiste Dateien zuordnen oder in die Quarantäne verschieben, Einträge ohne
  Datei markieren. Ersetzt den Nachtlauf dort, wo weder Cronjob noch SSH zur
  Verfügung stehen. CSRF nötig.
  - Optionaler Body: `{ "quarantaene_token": "<Token aus GET /admin/wartung>" }`.
    Ohne Body bleibt der Endpunkt kompatibel und führt alle übrigen Arbeiten
    aus; abgelaufene Quarantänedateien werden dann nur gemeldet. Ein
    vorhandener Body muss gültiges JSON sein.
  - Antwort: `{ ausgefuehrt_am, befunde, nach_typ, items, abgebrochen }`.
    `abgebrochen: true` heißt, dass das Zeitbudget nicht gereicht hat und der
    Aufruf zu wiederholen ist. Das Budget bleibt unter `max_execution_time`,
    höchstens 60 Sekunden.
  - Fehler: `storage_unavailable` (503), wenn der Speicher während des Laufs
    ausfällt — bereits ausgeführte Schritte stehen im Journal
    `uploads/.beilagen-operations.jsonl`; `maintenance_in_progress` (409), wenn
    bereits ein schreibender Wartungslauf aktiv ist.

---

## Beispielantworten

Die Aufrufe zeigen die tatsächliche Pfadform.

Anmeldung — `POST /api/v1/auth/index.php/login`:

```json
{ "id": 1, "username": "admin", "display_name": "Administrator", "role": "admin" }
```

Validierungsfehler (400):

```json
{ "error": "validation_error", "fields": { "bezeichnung": "required" } }
```

Filter ohne Voraussetzung (400) — `GET /api/v1/exponate/index.php?raum_id=1`:

```json
{ "error": "validation_error", "fields": { "standort_id": "required_for_raum_id" } }
```

Exponat anlegen (201) — `POST /api/v1/exponate/index.php` mit CSRF:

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

Versionskonflikt (409) bei `PATCH` mit veralteter `version`:

```json
{ "error": "version_conflict", "current": { "id": 42, "version": 3 } }
```

Unvollständiger Abschluss (422):

```json
{ "error": "incomplete_exhibit", "fields": ["Standort", "Zustand", "Epoche"] }
```

Bewertungshistorie (200) — `GET /api/v1/exponate/index.php/42/werte`:

```json
[
  { "id": 7, "betrag_eur": 400, "bewertungsjahr": 2024, "schaetzer_bezeichnung": null, "ist_aktuell": true },
  { "id": 3, "betrag_eur": 250.5, "bewertungsjahr": 2020, "schaetzer_bezeichnung": "Externer Gutachter", "ist_aktuell": false }
]
```

Versicherungsreport (200) — `GET /api/v1/berichte/index.php?_path=versicherung`:

```json
{
  "standorte": [
    { "standort_id": 1, "standort_bezeichnung": "LPD Bregenz", "anzahl": 12, "anzahl_bewertet": 10,
      "anzahl_ohne_bewertung": 2, "summe_eur": 4600.25, "summe_versichert_eur": 4000,
      "aeltestes_bewertungsjahr": 2018, "neuestes_bewertungsjahr": 2026 }
  ],
  "gesamt": { "anzahl": 12, "anzahl_bewertet": 10, "anzahl_ohne_bewertung": 2,
              "summe_eur": 4600.25, "summe_versichert_eur": 4000 }
}
```

Konsistenzbefund (200) — `GET /api/v1/berichte/index.php?_path=konsistenz`:

```json
{
  "items": [ { "exponat_id": 9, "objektnummer": "EXP-2026-0009",
               "pruefung": "raum_gehoert_nicht_zum_standort", "befund": "raum_id=3 liegt in standort_id=2" } ],
  "totalItems": 1,
  "nach_pruefung": [ { "pruefung": "raum_gehoert_nicht_zum_standort", "anzahl": 1 } ]
}
```

---

## Konfiguration

### Datenbank und Speicher

Die Datenbank wählt `MUSEUM_DB_PROFILE` beziehungsweise
`config/db.profile.php`. Die Medienablage ist davon unabhängig:
`MUSEUM_STORAGE_PROFILE` hat Vorrang vor `config/storage.profile.php`. Fehlt
beides, folgt der Speicher aus Rückwärtskompatibilität dem Datenbankprofil.

Für die lokale Entwicklung dient `config/db.local.php`, als Vorlagen
`config/db.remote.example.php` und `config/storage.profile.example.php`. Reale
Konfigurationen werden nicht versioniert; Umgebungsvariablen überschreiben die
Dateiwerte.

### Umgebungsvariablen

| Variable | Bedeutung |
|---|---|
| `MUSEUM_DB_HOST`, `MUSEUM_DB_PORT`, `MUSEUM_DB_NAME`, `MUSEUM_DB_USER`, `MUSEUM_DB_PASS` | Datenbankzugang |
| `MUSEUM_STORAGE_PROFILE` | `local` oder `remote`; vor `config/storage.profile.php` |
| `MUSEUM_DEBUG=1` | liefert Fehlerdetails in API-Antworten; `config/debug.php` setzt den Default |
| `MUSEUM_CORS_ORIGINS` | kommasepariert, z. B. `http://localhost:5175` oder `*` |
| `MUSEUM_CORS_CREDENTIALS=1` | sendet `Access-Control-Allow-Credentials: true` |
| `MUSEUM_MAX_JSON_BYTES` | z. B. `262144` für 256 KiB; `0` = aus |
| `MUSEUM_MAX_UPLOAD_BYTES` | Default `26214400`; Grenze der unverarbeiteten Originaldatei, `0` = aus |
| `MUSEUM_IMAGE_COMPRESSION` | Default `1`; Notschalter für die serverseitige Bildverarbeitung |
| `MUSEUM_IMAGE_MAX_EDGE_PX` | Default `2400`; harte Grenze der längeren Bildkante |
| `MUSEUM_IMAGE_TARGET_BYTES` | Default `819200`; weiches JPEG-/WebP-Ziel |
| `MUSEUM_IMAGE_JPEG_QUALITY_START` / `_MIN` | Defaults `82` / `60` |
| `MUSEUM_IMAGE_MAX_PIXELS` | Default `40000000`; Schutz gegen Dekompressionsbomben |
| `MUSEUM_IMAGE_MEMORY_BUDGET_BYTES` | Default `0` = aus `memory_limit` ableiten |
| `MUSEUM_MEDIA_CACHE_BYTES` | Default `536870912` (512 MiB); `0` deaktiviert den dauerhaften Lesecache |
| `MUSEUM_STORAGE_CAPACITY_BYTES` | Default `10737418240` (10 GiB); Kapazität für die geschätzte Anzeige ohne WebDAV-Quota |
| `MUSEUM_STORAGE_CHECKSUM_SAMPLE_SIZE` | Default `10`; täglich rotierende Beilagen mit vollständiger SHA-256-Prüfung |
| `MUSEUM_QUARANTINE_RETENTION_DAYS` | Default `90`; Mindestaufbewahrung in `.verwaist/`, mindestens `1` |
| `MUSEUM_QUARANTINE_SCAN_TTL_SECONDS` | Default `86400`; Gültigkeit eines Quarantäne-Inventars, mindestens `60` |
| `MUSEUM_LOG_FILE` | Pfad zu einer JSONL-Logdatei |
| `MUSEUM_RATE_LIMIT_PER_MINUTE` | Default `60`; `0` = bewusst aus |
| `MUSEUM_RATE_LIMIT_UPLOAD_PER_MINUTE` | z. B. `30`; `0` = aus |
| `MUSEUM_RATE_LIMIT_WINDOW_SECONDS` | Default `60` |
| `MUSEUM_FORCE_SECURE_COOKIES` | `1` erzwingt Secure-Cookies |
| `MUSEUM_SESSION_SAMESITE` | `Lax`, `Strict` oder `None` |
| `MUSEUM_APP_URL` | Basis der Links in E-Mails |
| `MUSEUM_MAIL_TRANSPORT=null` | unterdrückt jeden Versand; für Tests |

Anmeldung und Mailversand tragen eigene, fest im Code hinterlegte Grenzen, die
unabhängig von `MUSEUM_RATE_LIMIT_PER_MINUTE` gelten.
