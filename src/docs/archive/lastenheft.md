# Lastenheft – Museumsarchiv (Web-UI + REST-API + MariaDB)

**Projektname:** Museumsarchiv / Museum-Archiv  
**Dokumenttyp:** Lastenheft (Anforderungen)  
**Version:** 1.0  
**Stand:** 2025-12-20  

> **Archiviert.** Dieses Lastenheft beschreibt den Stand vor dem Datenmodell v2:
> XAMPP-Betrieb, Exponate mit Medien statt Beilagen, Kategorien statt Kataloge.
> Es bleibt als Anforderungsgeschichte erhalten; verwiesene Dateien wie
> `docs/database.md` oder `db/schema.sql` existieren nicht mehr. Der gültige
> Stand steht in `src/database/v2/01_ddl.sql` und `src/docs/database/Data_Migration.md`.

---

## 1. Ausgangssituation

Ein kleines Museum (Polizeimuseum) verwaltet Exponate und zugehoerige Medien (Fotos/Dateien) bisher nur eingeschraenkt bzw. nicht einheitlich. Es besteht der Bedarf, Exponate strukturiert zu erfassen, zu durchsuchen, zu bearbeiten und Medien sauber zuzuordnen.

Die Loesung soll lokal (XAMPP) betrieben werden koennen und ohne grosse Framework-Abhaengigkeiten auskommen.

---

## 2. Zielsetzung

Ziel ist eine einfach bedienbare Webanwendung zur Verwaltung von:
- Exponaten (Stammdaten + objektart-abhaengige Details)
- Medien zu Exponaten (Upload, Anzeige, Loeschen, Titelbild-Regel)
- Referenzdaten (Kategorien, Aktenplan)

Die Anwendung soll:
- deutschsprachig, uebersichtlich und responsiv sein
- eine REST-API bereitstellen (auch fuer spaetere Integrationen)
- das Datenmodell langfristig wartbar und verstaendlich halten

---

## 3. Auftraggeber, Nutzer, Stakeholder

**Nutzergruppen:**
- Museumsmitarbeiter (Erfassung/Recherche)
- Administrator/Betreiber (Betrieb, Backup, DB-Import)

**Stakeholder:**
- Museum/Tragende Institution
- IT/Technik (Betrieb in lokaler Umgebung, ggf. spaetere Produktion)

---

## 4. Projektabgrenzung

**In Scope (MVP / aktueller Umfang):**
- CRUD fuer Exponate inkl. Detailtabellen (objekt_typ)
- Medienverwaltung pro Exponat (Upload, Liste, Loeschen, Titelbild)
- Suche/Filter/Pagination fuer Exponat-Liste
- Basis-Verwaltung von Kategorien und Aktenplan (Lesen, optional Anlegen)
- Web-UI (Vanilla HTML/JS) fuer Alltagseinsatz im LAN/Lokalbetrieb

**Out of Scope (bewusst spaeter / nicht Teil dieses Lastenhefts):**
- Authentifizierung/Benutzerverwaltung, Rollen/Rechte
- Deployment-Automatisierung, CI/CD
- Cluster-faehige Rate-Limits / zentrale Logs (z. B. Redis/ELK)
- Volltextsuche, Export (CSV/PDF), OpenAPI/Swagger

---

## 5. Rahmenbedingungen und Randbedingungen

### 5.1 Technik
- Serverumgebung: XAMPP/Apache + PHP 8.2
- Datenbank: MariaDB/MySQL (lokal z. B. 10.4.x; Produktion spaeter z. B. 10.11.x)
- Keine Framework-Pflicht (Plain PHP / Vanilla JS)

### 5.2 Datenhaltung
- Relationale DB als Source of Truth fuer Metadaten
- Medien (Bilder/Dateien) werden im Dateisystem gespeichert (keine BLOBs)
- Schema ist in `db/schema.sql` definiert, Migrationen unter `db/migrations/`

### 5.3 Betrieb/Administrierbarkeit
- Import/Update des Schemas via `mysql ... < db/schema.sql`
- Seed-Daten optional via `db/seed.sql`
- Backups muessen DB + `uploads/` umfassen

---

## 6. Fachliches Modell (Kurzueberblick)

### 6.1 Exponat
Ein Exponat besitzt:
- Stammdaten (z. B. Titel, Inventarnummer, Epoche, Standort)
- genau einen `objekt_typ` (z. B. uniform, bewaffnung, ...)
- optional eine Kategorie und einen Aktenplan-Eintrag
- optional objektart-abhaengige Detaildaten (1:1 Detailtabellen)
- 0..n Medien (Fotos/Dateien)

### 6.2 Medien
Medien werden einem Exponat zugeordnet und umfassen:
- Datei im Dateisystem + Metadaten in der DB
- Kennzeichnung Titelbild (pro Exponat maximal 1 Titelbild)
- Sortierung innerhalb der Medienliste

---

## 7. Funktionale Anforderungen (Muss/Kann)

### 7.1 Exponate (MUSS)
- Exponate anlegen, anzeigen, bearbeiten und loeschen (CRUD).
- Objektart (`objekt_typ`) muss gesetzt sein; Detailbereich richtet sich nach Objektart.
- Detaildaten:
  - Pro Exponat existiert maximal ein Detail-Datensatz in der zur Objektart passenden Detailtabelle.
  - Bei Objektart-Wechsel duerfen Detaildaten nicht stillschweigend falsch bleiben; der Nutzer muss bestaetigen, dass Detaildaten ersetzt/entfernt werden.
- Loeschen eines Exponats entfernt zugehoerige Medien-Referenzen und Dateien.

### 7.2 Suche, Filter, Pagination (MUSS)
- Exponat-Liste muss durchsuchbar sein (Titel/Inventarnummer).
- Filter muessen moeglich sein (z. B. objekt_typ, kategorie, aktenzahl, epoche, zustand).
- Pagination via `limit`/`offset`.

### 7.3 Medienverwaltung (MUSS)
- Medienliste pro Exponat anzeigen.
- Upload von Medien mit Metadaten:
  - Titel (optional)
  - Beschreibung (optional)
  - Sortierung (Ganzzahl)
  - Titelbild (ja/nein)
- Medien oeffnen (Direktlink) und loeschen.
- Titelbild-Regel: Pro Exponat maximal ein Titelbild; bei neuem Titelbild wird das vorherige automatisch deaktiviert.

### 7.4 Referenzdaten (MUSS/KANN)
- Kategorien: Liste und Einzelabruf (MUSS); Anlegen optional (KANN).
- Aktenplan: Liste und Einzelabruf (MUSS); Anlegen optional (KANN).

### 7.5 Web-UI (MUSS)
- UI in deutscher Sprache.
- Uebersichtliches linkes Seitenmenue:
  - Suche & Liste
  - Exponat (Formular)
  - Fotos & Dateien
  - Neues Exponat
- Feldtypen passend zum Datenmodell:
  - Jahresfelder als `YYYY` (Ganzzahl, sinnvolle Min/Max)
  - Wert als Ganzzahl (keine Nachkommastellen)
  - Freitextfelder als Textarea
  - Nullable Booleans als Dropdown (unbekannt/ja/nein) wo benoetigt
- Feldnahe Fehlermeldungen bei Validierungsproblemen.
- Schutz vor Datenverlust: Warnung bei Navigation/Wechsel mit ungespeicherten Aenderungen.

---

## 8. Schnittstellenanforderungen (REST-API)

### 8.1 Allgemein
- JSON-basierte REST-API.
- Versionierung: `/api/v1/...` als bevorzugter Pfad, `/api/...` kompatibel.
- Fehlerformat: JSON mit `error`-Code; bei Validierungsfehlern zusaetzlich `fields`.

### 8.2 Exponate
- `GET /api/v1/exponate` (Liste, Filter, Suche, Pagination)
- `GET /api/v1/exponate/{id}` (Einzelobjekt)
- `POST /api/v1/exponate` (Anlegen)
- `PUT/PATCH /api/v1/exponate/{id}` (Aktualisieren)
- `DELETE /api/v1/exponate/{id}` (Loeschen)

### 8.3 Medien
- `GET /api/v1/exponate/{id}/media`
- `POST /api/v1/exponate/{id}/media`
- `DELETE /api/v1/exponate/{id}/media/{media_id}`

### 8.4 Referenzdaten
- `GET /api/v1/kategorien`, `GET /api/v1/kategorien/{id}`, optional `POST`
- `GET /api/v1/aktenplan`, `GET /api/v1/aktenplan/{aktenzahl}`, optional `POST`

---

## 9. Nicht-funktionale Anforderungen

### 9.1 Sicherheit (MUSS, soweit ohne Auth moeglich)
- Keine XSS-Risiken in der UI durch unescaped DB-Inhalte (Rendering per DOM APIs).
- Security-Header in API-Responses (z. B. nosniff, frame-ancestors, referrer-policy, CSP fuer JSON).
- Optional konfigurierbares CORS (nur wenn benoetigt).
- Request-Size-Limits (JSON und Upload) zum Schutz vor Missbrauch.
- Optionales Rate Limiting pro IP.

### 9.2 Robustheit/Fehlerbehandlung (MUSS)
- Transaktionen fuer mutierende DB-Operationen.
- Verstaendliche Fehlercodes (z. B. `validation_error`, `not_found`).
- Titelbild-Regel DB-seitig abgesichert (Unique Key), um Race Conditions/DB-Manipulation abzufangen.

### 9.3 Performance (MUSS)
- Liste darf nicht pro Zeile 7 Detailtabellen joinen; Details sollen effizient geladen werden (bulk/batched).
- Medienliste nach Titelbild/Sortierung sinnvoll sortiert.

### 9.4 Usability/Barrierearmut (SOLL)
- Tastaturbedienung moeglich (Tab-Reihenfolge, Focus-Management).
- Feldfehler sollen per `aria-invalid` erkennbar sein.
- Responsives Layout (Desktop/Mobil).

### 9.5 Wartbarkeit (MUSS)
- Schema und Doku sind konsistent zu halten (`db/schema.sql`, `docs/database.md`).
- Keine hardcodierten Installationspfade in der API (Base-Path Erkennung).
- Konfiguration ueber ENV, keine Credentials im Repo.

---

## 10. Datenqualitaet und Validierungsregeln (Auszug)

- `titel`: Pflichtfeld.
- `objekt_typ`: Pflichtfeld, nur definierte Werte.
- `herkunft_jahr`, `wert_jahr`: Ganzzahl `YYYY` im plausiblen Bereich.
- `wert`: Ganzzahl >= 0 (keine Nachkommastellen).
- Referenzen:
  - `kategorie_id` muss existieren, wenn gesetzt.
  - `aktenzahl` muss existieren, wenn gesetzt.
- Detaildaten:
  - Nur Felder der passenden Objektart duerfen gesetzt werden.
  - `detail: {}` bedeutet „keine Aenderung“; `detail: null` bedeutet „Details loeschen“ (bei Updates).

---

## 11. Akzeptanzkriterien (Beispiele)

- Ein Nutzer kann ein Exponat inkl. Detaildaten anlegen, wiederfinden (Suche/Filter) und bearbeiten.
- Beim Wechsel des `objekt_typ` wird eine klare Warnung angezeigt und nach Bestaetigung werden Detaildaten passend gesetzt/ersetzt.
- Ein Nutzer kann Medien hochladen, als Titelbild markieren und die Medienliste zeigt das Titelbild zuerst.
- Es kann nie mehr als ein Titelbild pro Exponat existieren (auch bei parallelen Uploads).
- UI zeigt Validierungsfehler feldnah und verhindert Datenverlust durch Dirty-Warnungen.
- Installation in Unterordnern (z. B. `/museum/`) funktioniert ohne Pfad-Anpassungen in der API.

---

## 12. Lieferobjekte / Artefakte

- Datenbank-Schema: `db/schema.sql`
- Migrationen (bei Schemaaenderungen): `db/migrations/*.sql`
- Dokumentation: `docs/database.md`, `docs/api.md`, `DECISIONS.md`, `ROADMAP.md`
- API (Plain PHP): `api/`
- Web-UI (Vanilla): `ui/`
- Upload-Verzeichnis: `uploads/`

---

## 13. Risiken und Annahmen

**Annahmen:**
- Betrieb zunaechst lokal/LAN ohne externe Angreifer (keine Auth im MVP).
- Datenmengen sind moderat (kleines Museum), Wachstum ist aber moeglich.

**Risiken:**
- Ohne Auth/HTTPS ist ein Internet-Betrieb nicht sicher.
- Dateisystem-Speicher muss ueberwacht und gesichert werden (Backups, Rechte, Platz).
- Rate Limit und Logging sind file-basiert und nicht cluster-faehig.

