# API

## E-Mail, Einladung und Passwort-Wiederherstellung

Neue Benutzer werden ohne Passwort angelegt. `POST /api/v1/users` verlangt
`username`, `email` und `role`; ein übergebenes `password` wird abgewiesen. Der
Empfänger setzt sein Passwort über den einmaligen Einladungslink und bestätigt
damit zugleich seine E-Mail-Adresse. Benutzerantworten enthalten zusätzlich
`email`, `email_verified` und `password_set`, sodass die Oberfläche zwischen
„Einladung offen“, „Bestätigung ausständig“ und einem eingerichteten Konto
unterscheiden kann.

Adminaktionen (Adminrolle und CSRF erforderlich):

- `POST /api/v1/users/{id}/invitation` mit `deliver=mail|link`
- `POST /api/v1/users/{id}/password-reset-email`

`deliver=mail` antwortet mit `email_sent` und `delivery_status` (`sent`,
`cooldown` oder `failed`); `deliver=link` versendet nichts und
liefert einmalig `invitation_url`. Nur dieser Einladungsweg darf einen
Klartext-Token an einen Admin ausgeben. Der Passwort-Reset liefert niemals
einen Link. Eine Änderung der E-Mail-Adresse setzt deren Bestätigung zurück,
widerruft offene Tokens und versendet passend zum Kontostand eine neue
Einladung oder Bestätigung. Passwörter lassen sich über die Benutzer-API weder
anlegen noch ändern.

Öffentliche Endpunkte (bewusst ohne Session-CSRF, dafür mit festen Rate-Limits
und kontobezogenem Cooldown):

- `POST /api/v1/auth/email-verification/request`
- `POST /api/v1/auth/email-verification/confirm`
- `POST /api/v1/auth/initial-password/confirm`
- `POST /api/v1/auth/password-reset/request`
- `POST /api/v1/auth/password-reset/confirm`

Anforderungs-Endpunkte antworten immer neutral mit `202`. Tokens sind
zweckgebunden, einmalig und nur als SHA-256-Hash gespeichert. Ein erfolgreicher
Passwort-Reset erhöht `auth_version` und macht bestehende Sitzungen ungültig.
Die Laufzeiten sind 7 Tage (`initial_password`), 24 Stunden
(`email_verification`) und 30 Minuten (`password_reset`). Neue Anforderungen
sind zusätzlich zum IP-Limit je Konto und Zweck zehn Minuten lang gedrosselt.
Der Cooldown wird vollständig in SQL gegen `UTC_TIMESTAMP()` ausgewertet;
PHP- und Datenbank-Zeitzonen können ihn daher weder verlängern noch umgehen.

Request-Bodies und Erfolgsstatus:

- `email-verification/request`: `{ "identifier": "E-Mail oder Benutzername" }` → `202 { "accepted": true }`
- `email-verification/confirm`: `{ "token": "…" }` → `204`
- `initial-password/confirm`: `{ "token": "…", "new_password": "…" }` → `204`
- `password-reset/request`: `{ "email": "…" }` → `202 { "accepted": true }`
- `password-reset/confirm`: `{ "token": "…", "new_password": "…" }` → `204`

Ungültige, abgelaufene, bereits verwendete und zweckfremde Tokens liefern
einheitlich `400 token_invalid`. E-Mail-Links tragen den Token im URL-Fragment;
das Frontend entfernt ihn sofort aus der sichtbaren Adresse.

## Versionierung

- Alle API-Endpoints sind unter `/api/v1/...` verfügbar.
- Migration abgeschlossen am 2025-12-26: Alle Implementierungen wurden unter `/api/v1/` konsolidiert.

## Konfiguration (ENV)

- `MUSEUM_DB_HOST`, `MUSEUM_DB_PORT`, `MUSEUM_DB_NAME`, `MUSEUM_DB_USER`, `MUSEUM_DB_PASS`
- `MUSEUM_STORAGE_PROFILE` (`local` oder `remote`; vor `config/storage.profile.php`, sonst rueckwaertskompatibler Rueckfall auf das Datenbankprofil)
- `MUSEUM_DEBUG=1` (liefert Fehlermeldungsdetails in API-Errors)
- `config/debug.php` (bool; falls gesetzt, Default fuer Debug-Ausgaben)
- `MUSEUM_CORS_ORIGINS` (Comma-separiert, z. B. `http://localhost:8080,http://localhost` oder `*`)
- `MUSEUM_CORS_CREDENTIALS=1` (optional; wenn gesetzt, sendet die API `Access-Control-Allow-Credentials: true`)
- `MUSEUM_MAX_JSON_BYTES` (z. B. `262144` für 256 KiB; `0` = aus)
- `MUSEUM_MAX_UPLOAD_BYTES` (Default `26214400`; Grenze fuer die unverarbeitete Originaldatei, `0` = aus)
- `MUSEUM_IMAGE_COMPRESSION` (optional; Default `1`, Notschalter fuer die serverseitige Bildverarbeitung)
- `MUSEUM_IMAGE_MAX_EDGE_PX` (optional; Default `2400`, harte Grenze der laengeren Bildkante)
- `MUSEUM_IMAGE_TARGET_BYTES` (optional; Default `819200`, weiches JPEG-/WebP-Ziel)
- `MUSEUM_IMAGE_JPEG_QUALITY_START` / `MUSEUM_IMAGE_JPEG_QUALITY_MIN` (optional; Defaults `82` / `60`)
- `MUSEUM_IMAGE_MAX_PIXELS` (optional; Default `40000000`, Schutz gegen Dekompressionsbomben)
- `MUSEUM_IMAGE_MEMORY_BUDGET_BYTES` (optional; Default `0` = aus `memory_limit` ableiten; hauptsaechlich fuer restriktive Hosting-Umgebungen und Tests)
- `MUSEUM_MEDIA_CACHE_BYTES` (optional; Default `536870912` = 512 MiB; `0` deaktiviert den dauerhaften Lesecache, Downloads bleiben trotzdem Cache-first ueber eine Tempdatei)
- `MUSEUM_STORAGE_CAPACITY_BYTES` (optional; Default `10737418240` = 10 GiB; nur Kapazitaet fuer die als Schaetzung markierte DB-Summen-Anzeige, wenn WebDAV keine RFC-4331-Quota liefert)
- `MUSEUM_STORAGE_CHECKSUM_SAMPLE_SIZE` (optional; Default `10`; Anzahl taeglich rotierender Beilagen, die der Regellauf zusaetzlich zum Metadatenvergleich vollstaendig per SHA-256 prueft)
- `MUSEUM_QUARANTINE_RETENTION_DAYS` (optional; Default `90`; Mindestaufbewahrung fuer verwaiste Dateien in `.verwaist/`, mindestens `1`)
- `MUSEUM_QUARANTINE_SCAN_TTL_SECONDS` (optional; Default `86400`; Gueltigkeitsdauer eines vollstaendigen technischen Quarantaene-Inventars, mindestens `60`; Mutationen invalidieren es sofort)
- `MUSEUM_LOG_FILE` (optional; Pfad zu JSONL-Logfile, z. B. `C:\xampp\htdocs\museum\logs\api.jsonl`)
- `MUSEUM_RATE_LIMIT_PER_MINUTE` (optional; Default `60`, `0` = bewusst aus)
- `MUSEUM_RATE_LIMIT_UPLOAD_PER_MINUTE` (optional; z. B. `30`, `0` = aus)
- `MUSEUM_RATE_LIMIT_WINDOW_SECONDS` (optional; Default `60`)
- `MUSEUM_FORCE_SECURE_COOKIES` (optional; `1` erzwingt Secure-Cookies)
- `MUSEUM_SESSION_SAMESITE` (optional; `Lax`, `Strict` oder `None`)

## Lokale DB-Konfiguration

Fuer lokale Entwicklung kann eine Datei `config/db.local.php` genutzt werden.
Als Vorlage dient `config/db.example.php`. Die Datei wird nicht versioniert.
ENV-Variablen ueberschreiben die Werte aus `config/db.local.php`.

### Datenbank und Speicher umschalten

Die Datenbank wird ueber `MUSEUM_DB_PROFILE` beziehungsweise
`config/db.profile.php` gewaehlt. Die Medienablage ist davon unabhaengig:
`MUSEUM_STORAGE_PROFILE` hat Vorrang vor `config/storage.profile.php`.
Fehlt beides, folgt der Speicher fuer bestehende Installationen weiterhin dem
Datenbankprofil. Als Vorlage fuer die eigene Datei dient
`config/storage.profile.example.php`.

## CORS

Wenn `MUSEUM_CORS_ORIGINS` gesetzt ist, antwortet die API auf Requests mit `Origin`-Header mit:
- `Access-Control-Allow-Origin` (matching Origin oder `*`)
- `Access-Control-Allow-Methods`
- `Access-Control-Allow-Headers`

`OPTIONS` Requests werden mit `204` beantwortet.

Hinweis:
- `Access-Control-Allow-Origin: *` wird nur gesendet, wenn `MUSEUM_CORS_CREDENTIALS` **nicht** aktiv ist (Browser-Spezifikation).

## Authentifizierung (Server-Session)

Die API verwendet Session-Cookies (Server-Session). Login setzt ein Cookie `museum_session`.
Fuer Cross-Origin-Requests muss der Client Cookies senden und `MUSEUM_CORS_CREDENTIALS=1` gesetzt sein.
Das v2-Seed enthält bewusst kein Passwort. Das erste Admin-Konto wird über `src/api/bin/create-admin.php` angelegt; siehe [`../development/docker.md`](../development/docker.md).

### Endpunkte

- `POST /api/v1/auth/login`
  - Body: `{ "username": "...", "password": "..." }`
  - Response: `{ "id": 1, "username": "admin", "display_name": "Administrator", "role": "admin" }`
  - Fehler: `invalid_credentials` (401), `validation_error` (400)

- `GET /api/v1/auth/me`
  - Response: `{ "id": 1, "username": "admin", "display_name": "Administrator", "role": "admin" }`
  - Fehler: `unauthorized` (401)

- `POST /api/v1/auth/logout`
  - Response: `204 No Content` (Session wird geloescht)

- `GET /api/v1/auth/csrf-token`
  - Response: `{ "csrf_token": "64_hex_chars..." }`
  - Beschreibung: Liefert CSRF-Token fuer die aktuelle Session
  - Token ist 24h gueltig und rotiert automatisch

- `POST /api/v1/auth/password`
  - Body: `{ "old_password": "...", "new_password": "..." }`
  - Response: `204 No Content`
  - Beschreibung: Aendert Passwort des eingeloggten Users (Self-Service)
  - Fehler: `old_password_incorrect` (400), `validation_error` (400), `unauthorized` (401)
  - Passwort-Policy: Min. 8 Zeichen, Buchstaben + Zahlen
  - **Hinweis:** Benoetigt CSRF-Token

#### User-Verwaltung (Admin only)

- `GET /api/v1/users`
  - Response: Array von `{ id, username, email, display_name, role, active, email_verified, password_set, created_at, updated_at }`

- `POST /api/v1/users`
  - Body: `{ "username": "...", "email": "...", "display_name": "...", "role": "erfasser|admin" }`
  - Response: User-Objekt plus `invitation_email_sent` (201)
  - Verhalten: legt das Konto ohne Passwort an und versucht anschließend, die Einladung zu versenden

- `PATCH /api/v1/users/{id}`
  - Body: beliebige Kombination aus `email`, `display_name`, `role` und `active`
  - Response: User-Objekt (200), bei Adressänderung zusätzlich `verification_email_sent`
  - Verhalten bei neuer Adresse: Bestätigung zurücksetzen, offene Tokens widerrufen und neue Einladung/Bestätigung versenden

- `POST /api/v1/users/{id}/invitation`
  - Body: `{ "deliver": "mail" }` → `{ "email_sent": true|false }`
  - Body: `{ "deliver": "link" }` → `{ "invitation_url": "…" }`; kein Mailversand

- `POST /api/v1/users/{id}/password-reset-email`
  - Body: `{}`
  - Response: `{ "email_sent": true|false }`
  - Verhalten: nur für aktive, bestätigte Konten mit gesetztem Passwort; liefert niemals einen Reset-Link

- `DELETE /api/v1/users/{id}`
  - Response: `204 No Content`
  - Verhalten: Soft-Delete; Passwort entfernen, Adresse anonymisieren und offene Tokens widerrufen

Fehler (alle User-Endpunkte):
- `unauthorized` (401), `forbidden` (403), `validation_error` (400)
- `duplicate_username` oder `duplicate_email` (409)
- Ein übergebenes `password` wird bei POST und PATCH als `not_allowed` abgewiesen.

#### Kataloge (lesend)

- `GET /api/v1/kataloge/{name}` für freigegebene flache Kataloge
- `GET /api/v1/kataloge/zuordnungen/{id}/detailtypen`
- `GET /api/v1/kataloge/standorte/{id}/raeume`
- `GET /api/v1/kataloge/raeume/{id}/ablagen`
- `GET /api/v1/kataloge/verwendungsgruppen/{id}/dienstgrade`
- `GET /api/v1/kataloge/uniformarten?detailtyp_id={id}`
- `GET /api/v1/kataloge/epochen` mit geschachtelten `children`

Alle Endpunkte liefern nur aktive, nicht soft-gelöschte Werte. Unbekannte Katalognamen liefern 404; `katalog_detailtyp.detail_tabelle` ist kein Bestandteil der API.

#### Katalogverwaltung (Admin only)

- `GET /api/v1/kataloge/{name}/verwaltung` liefert auch stillgelegte Werte samt `active`; bei hierarchischen Katalogen zusätzlich `parent_id`.
- `POST /api/v1/kataloge/{name}` legt `{ code, bezeichnung, sortierung?, parent_id? }` an.
- `PATCH /api/v1/kataloge/{name}/{id}` ändert `bezeichnung`, `sortierung` und/oder `active`.
- `DELETE /api/v1/kataloge/{name}/{id}` legt einen Wert still, ohne ihn oder bestehende Referenzen zu löschen.
- `POST /api/v1/kataloge/{name}/{id}/zusammenfuehren` mit `{ "ziel_id": 123 }` hängt Referenzen transaktional um und legt die Quelle still.

Alle schreibenden Aufrufe benötigen eine Admin-Sitzung und CSRF-Token. Kinder können nur unter aktiven, nicht gelöschten Elternwerten angelegt oder reaktiviert werden. Zusammenführen ist bei hierarchischen Katalogen nur innerhalb desselben Elternwerts zulässig.

#### Exponate

Bei `museum_v2` liefert `GET /api/v1/exponate` immer `{ items, currentPage, pageSize, totalItems, totalPages, sortBy, sortDir, searchMode }`. Unterstützt werden `q`, `zuordnung_id`, `detailtyp_id`, die Standortkaskade `standort_id` → `raum_id` → `ablage_id`, `epoche_id`, `zustand_id` und `erfassungs_status=entwurf|abgeschlossen`. Raum setzt Standort, Ablage zusätzlich Raum voraus. `q` ist auf 200 Zeichen begrenzt und durchsucht `bezeichnung`, `modell`, `besonderheit` und `anmerkung`: zuerst über `ft_exponat_suche`, bei weniger als 20 Volltexttreffern zusätzlich mit einem escaped `LIKE`-Fallback für Wortteile und deutsche Komposita. `searchMode` meldet `none`, `fulltext` oder `fulltext_like`. `page`/`pageSize` paginieren; `sort_by` erlaubt `id`, `objektnummer`, `bezeichnung`, `detailtyp`, `standort`, `zustand`, `status` und `aktualisiert`. Soft-gelöschte Exponate erscheinen nie. Die Antwort enthält die nativen v2-Felder und vorübergehend kompatible Anzeige-Aliase für bestehende Detailkomponenten.

Bei `museum_v2` laufen `POST`, `PUT`, `PATCH` und `DELETE` ausschließlich über `ExponatService`. Ein neues Exponat benötigt `detailtyp_id`; Objektnummer und dazugehörige `zuordnung_id` werden serverseitig bestimmt. `detail` akzeptiert nur die Felder der zugehörigen v2-Detailtabelle. Epochen, Zustandsanmerkungen, Verwendungsgruppen, Ausrüstungsarten, Darstellungen und Dienstgrade werden als die sechs `*_ids`-Listen geschrieben. Ein Detailtyp-Wechsel löscht die bisherige CTI-Zeile transaktional, bevor gegebenenfalls die neue angelegt wird. PUT/PATCH müssen die gelesene `version` mitsenden, DELETE dieselbe Fassung als `If-Match: "{version}"`. Veraltete Fassungen liefern HTTP 409 mit `error=version_conflict` und `current`; erfolgreiche Änderungen erhöhen `version`.

Beim Statuswechsel auf `abgeschlossen` prüft der Service die Pflichtfelder aus `v_exponat_unvollstaendig`. Fehlende Pflichtangaben liefern HTTP 422 `incomplete_exhibit` mit `fields`; die Hinweise „kein Titelbild“ und „keine Bewertung“ bleiben bewusst nicht blockierend.

Jede erfolgreiche v2-Mutation schreibt in derselben Transaktion genau einen Eintrag nach `exponat_aenderung`. Er enthält Benutzer, Aktion und JSON-Diff; bei Validierungs- oder Versionsfehlern bleibt die Historie unverändert.

Mit `wert: { betrag_eur, bewertungsjahr, schaetzer_id?, anmerkung? }` kann POST oder PATCH eine Bewertung ergänzen. Diese wird als neue Zeile in `exponat_wert_historie` gespeichert und nicht überschrieben; die Antwort liefert in `wert` die aktuelle Bewertung aus `v_exponat_aktueller_wert`.

`POST /api/v1/exponate/{id}/duplizieren` legt für die Serienerfassung einen neuen Entwurf mit frischer Objektnummer an. Detailtyp, Standortkaskade, Herkunft und Epochen werden übernommen; Bezeichnung, Detailfelder, Bewertung und sonstige objektspezifische Angaben bleiben leer. Die Mutation verlangt Login und CSRF und liefert 201 samt `Location`.

Die v2-Beilagen liegen unter `/api/v1/exponate/{id}/beilagen`. GET listet aktive Einträge ohne UUID, Storage-Pfad und Prüfsumme. POST akzeptiert Bilder oder PDF als Multipart-Upload. JPEG und undurchsichtige PNG werden auf maximal 2400 px begrenzt und als JPEG kodiert; transparente PNG bleiben PNG, WebP bleibt bei vorhandener GD-Unterstuetzung WebP, GIF und PDF bleiben unveraendert. EXIF-Orientierung wird vor dem Skalieren angewendet. Erst danach berechnet die API MIME, Endung, Groesse und SHA-256, sodass SHA-256-Dubletten und ein zweites aktives Titelbild mit HTTP 409 abgewiesen werden. Zu grosse Pixel- oder Arbeitsspeicheranforderungen liefern 413, unlesbare Bilddaten 422 und eine fehlende GD-/EXIF-Umgebung 503. PATCH aktualisiert `beschriftung`, `urheber`, `aufnahmedatum`, `sortierung` und `ist_titelbild`, `PATCH .../order` sortiert die vollständige aktive Liste, DELETE ist ein Soft-Delete. Der Datei-Endpunkt `GET .../{beilage_id}/file` baut den sichtbaren Downloadnamen bei jeder Anfrage aus der aktuellen Objektnummer; `inline=1` wird von der Vorschau verwendet.

Die Oberfläche `/exponate/{id}/beilagen` bietet Dropzone, Bildvorschau/PDF-Kennzeichnung, Metadatenpflege, Sortierung, Titelbild und Löschen. Sie ist nach dem Abschluss des v2-Wizards direkt erreichbar.

Der v2-Erfassungsclient legt nach Zuordnung und Detailtyp einen Entwurf an und ergänzt ihn im dreistufigen Wizard per PATCH. Dieselbe Maske trägt die Bearbeitung: `/exponate/{id}/bearbeiten` lädt ihren Ausgangszustand aus `GET /api/v1/exponate/{id}/formular`, lässt den Detailtyp unverändert und belegt eine vorhandene Bewertung bewusst nicht vor, damit Speichern die Historie nicht verdoppelt. Alle 18 Detailtyp-Codes besitzen eine Fachmaske. Uniformarten, Dienstgrade und Taschen-Unterarten werden abhängig von der vorangehenden Auswahl geladen; die drei tabellenlosen Typen schreiben ihre Beschreibung ausschließlich in die Grundfelder `modell` und/oder `anmerkung`.

- `GET /api/v1/exponate/code/{code}`
  - Beschreibung: oeffentliche Besucherroute, einzige Exponatroute ohne Anmeldung
  - Verwendung: Besucherseite `/exponat?code=…`, im Museum per QR-Code aufgerufen
  - Der Code kodiert die ID kurz und pruefsummengesichert; Nachbarnummern lassen sich nicht durchprobieren
- `GET /api/v1/exponate/{id}/ansicht`
  - Beschreibung: aufgeloeste Lesesicht (Katalogbezeichnungen statt Fremdschluessel) fuer Detailansicht und Druck
  - Response: Grunddaten, `detailfelder`, `mehrfachfelder`, aktuelle Bewertung, aktive Beilagen
- `GET /api/v1/exponate/{id}/formular`
  - Beschreibung: Rohform in genau der Gestalt, die POST/PATCH entgegennehmen; Grundlage der Bearbeitungsmaske
- `GET|POST /api/v1/exponate/{id}/werte`
  - Beschreibung: Bewertungshistorie lesen und ergaenzen; kein PATCH und kein DELETE, weil Werte nie ueberschrieben werden
  - Hinweis: Schaetzwerte verlangen anders als die Beilagenliste schon zum Lesen eine Anmeldung
- `GET /api/v1/exponate/{id}/print`
  - Beschreibung: HTML-Druckansicht fuer ein einzelnes Exponat (Grunddaten, Detailfelder, Zuordnungen, Bewertung, Beilagen)
  - Response: HTML-Dokument mit Print-Button und print-optimiertem CSS
- `GET /api/v1/exponate/print`
  - Beschreibung: HTML-Druckliste der Suchergebnisse (kompakte Tabelle)
  - Query: wie Listen-Filter (`q`, `zuordnung_id`, `detailtyp_id`, `standort_id`, `raum_id`, `ablage_id`, `epoche_id`, `zustand_id`, `erfassungs_status`, `limit`, `offset`)
  - Sortierung: `objektnummer ASC`
  - Response: HTML-Tabelle mit Spalten: Objektnummer, Bezeichnung, Gruppe, Detailtyp, Standort, Zustand, Status
- `GET /api/v1/exponate/export`
  - Beschreibung: CSV derselben Auswahl, Semikolon-getrennt mit UTF-8-BOM
- `GET /api/v1/berichte/versicherung|unvollstaendig|konsistenz`
  - Beschreibung: Versicherungsreport je Standort sowie die beiden Pruef-Views; Login erforderlich, nur gegen `museum_v2`

#### Admin

- `GET /api/v1/admin/full-backup`
  - Beschreibung: ZIP-Backup (SQL + Medien)
  - Response: ZIP-Datei (Download)

- `GET /api/v1/admin/db-export`
  - Beschreibung: SQL-Dump der aktuellen Datenbank (Schema + Daten)
  - Response: SQL-Datei (Download)
  - Nur fuer Admins

- `GET /api/v1/admin/webdav-health`
  - Beschreibung: Storage- und Bildverarbeitungs-Health-Check
  - Response: JSON mit `ok`, `mode`, bei WebDAV `status` und `duration_ms`, sowie `image_processing` mit `compression_enabled`, `gd`, `exif`, `webp` und `ready`
  - `php_limits` weist `upload_max_filesize`, `post_max_size`, `memory_limit`, `max_execution_time_seconds` und die daraus samt Anwendungslimit berechnete effektive Uploadgrenze aus; die Werte enthalten keine Zugangsdaten.
  - Nur fuer Admins

- `GET /api/v1/admin/wartung`
  - Beschreibung: Konsistenzbefunde und Beilagenpruefung als **Bericht**;
    veraendert nichts
  - Response: JSON mit `konsistenz`, `unvollstaendig`, `beilagen`
  - Nur fuer Admins

- `POST /api/v1/admin/wartung-ausfuehren`
  - Beschreibung: Fuehrt die Aufraeumarbeiten wirklich aus - abgelaufene
    Beilagen loeschen, Zwischendateien entfernen, verwaiste Dateien zuordnen
    oder in die Quarantaene verschieben, Eintraege ohne Datei markieren.
    Ersetzt den Nachtlauf dort, wo kein Cronjob und kein SSH zur Verfuegung
    steht.
  - Optionaler JSON-Body: `{ "quarantaene_token": "<Token aus GET /admin/wartung>" }`.
    Ohne Body bleibt der Endpunkt kompatibel und fuehrt alle anderen
    Aufraeumarbeiten aus; abgelaufene Quarantaenedateien werden dann nur
    gemeldet, nicht geloescht. Ein vorhandener Body muss gueltiges JSON sein.
  - Response: JSON mit `ausgefuehrt_am`, `befunde`, `nach_typ`, `items`,
    `abgebrochen`
  - `abgebrochen: true` heisst, dass das Zeitbudget nicht gereicht hat und
    der Aufruf zu wiederholen ist. Das Budget bleibt unter
    `max_execution_time`, hoechstens 60 Sekunden.
  - Fehler: `storage_unavailable` (503), wenn der Speicher waehrend des Laufs
    ausfaellt. Bereits ausgefuehrte Schritte stehen im Journal
    `uploads/.beilagen-operations.jsonl`.
  - Fehler: `maintenance_in_progress` (409), wenn bereits ein schreibender
    Wartungslauf aktiv ist.
  - Nur fuer Admins, **benoetigt CSRF-Token**

- `GET /api/v1/admin/full-backup`
  - Beschreibung: Vollstaendiges Backup als ZIP (SQL + Medien-Dateien)
  - Response: ZIP-Datei (Download)
  - ZIP-Inhalt:
    - `README.txt` - Wiederherstellungs-Anleitung
    - `database.sql` - Kompletter SQL-Export
    - `uploads/` - Alle hochgeladenen Medien
  - Nur fuer Admins
  - **Hinweis:** Benoetigt PHP ZipArchive Extension

### Zugriffsschutz

- Alle fachlichen Mutations-Endpunkte (`POST`, `PUT`, `PATCH`, `DELETE`) erfordern Login.
- **CSRF-Schutz:** Alle Mutationen außer Login und den öffentlichen Einladungs-/Bestätigungs-/Reset-Endpunkten erfordern ein CSRF-Token.
  - Token via `GET /api/v1/auth/csrf-token` abrufen
  - Token im Header `X-CSRF-Token` oder POST-Body `csrf_token` senden
  - Fehler: `csrf_token_missing` (403), `csrf_token_invalid` (403)
- `GET|POST|PATCH|DELETE /api/v1/users` ist auf `admin` beschraenkt.
  - `PATCH` erlaubt `email`, `display_name`, `role` und/oder `active`, aber kein Passwort.
  - `DELETE` von eigenem User ist blockiert (`cannot_delete_self`).
  - Eigenes Admin-Role-Downgrade ist blockiert (`cannot_demote_self`).

## Request ID

- Die API setzt immer `X-Request-Id` in der Response.
- Optional kann der Client `X-Request-Id` senden (max. 64 Zeichen; `[A-Za-z0-9._-]`), um Logs/Fehler zu korrelieren.
