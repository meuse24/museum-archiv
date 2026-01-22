# Museumsdatenbank - Datenmodell

## 1. Zweck und Kontext

Diese Datenbank dient der Verwaltung der Exponate eines kleinen Polizeimuseums.
Sie ist fuer eine Webanwendung mit REST-API (PHP) und MariaDB/MySQL als Datenbank konzipiert.

Ziel des Modells ist ein **Kompromiss zwischen Einfachheit und Struktur**:
- verstaendlich fuer Nicht-Datenbank-Spezialisten
- gut wartbar ueber viele Jahre
- maschinenlesbar fuer CLI-Tools und KI-Systeme (z. B. Codex, LLMs)

---

## 2. Grundprinzipien des Datenmodells

- Jedes Exponat ist ein eigenstaendiges Objekt
- Zentrale Tabelle ist `exponat`
- Objektarten sind als **Detailtabellen** umgesetzt (siehe Abschnitt 4.6)
- Medien (Fotos, Dateien) liegen im Dateisystem, nicht als BLOB in der Datenbank
- Normalisierung ist bewusst begrenzt (kein akademisches 3NF-Ziel)
- Fachliche Logik liegt primaer in der API, nicht in komplexen DB-Constraints

---

## 3. Tabellenuebersicht (High Level)

### Kern- und Referenztabellen
- `exponat`
- `kategorie`
- `aktenplan`
- `user`

### Medien
- `exponat_media`

### Objektarten (Detailtabellen)
- `exponat_uniform`
- `exponat_bewaffnung`
- `exponat_ausruestung`
- `exponat_fahrzeug`
- `exponat_inventar`
- `exponat_abzeichen`
- `exponat_sonstiges`

---

## 4. Tabellenbeschreibung im Detail

### 4.1 Tabelle: `exponat`

Zentrale Tabelle fuer alle Exponate. Enthaelt alle gemeinsamen Stammdaten.

| Feld | Typ | NULL | Beschreibung |
|-----|-----|------|-------------|
| id | INT PK | nein | Technischer Primaerschluessel |
| inventarnummer | VARCHAR(50) | ja | Archiv-/Inventarnummer |
| titel | VARCHAR(255) | nein | Kurzbezeichnung des Exponats |
| beschreibung | TEXT | ja | Freitextbeschreibung |
| objekt_typ | ENUM | nein | Objektart (Discriminator) |
| kategorie_id | INT FK | ja | Verweis auf Kategorie |
| aktenzahl | INT FK | ja | Verweis auf Aktenplan |
| epoche | ENUM | ja | Historische Epoche |
| herkunft | VARCHAR(255) | ja | Herkunft (Text) |
| herkunft_jahr | SMALLINT | ja | Jahr der Herkunft |
| herkunft_notiz | TEXT | ja | Zusatzinfos zur Herkunft |
| standort | VARCHAR(255) | ja | Gebaeude / Standort |
| raum | VARCHAR(255) | ja | Raum |
| raum_detail | VARCHAR(255) | ja | Detail zum Raum |
| zustand | ENUM | ja | Erhaltungszustand (NULL = noch nicht bewertet) |
| zustand_notiz | TEXT | ja | Zusatzinfos zum Zustand |
| wert | DECIMAL | ja | Schaetzwert |
| wert_jahr | SMALLINT | ja | Jahr der Schaetzung |
| wert_schaetzer | VARCHAR(255) | ja | Wer hat geschaetzt |
| wert_notiz | TEXT | ja | Anmerkungen zum Wert |
| wert_versicherung | VARCHAR(255) | ja | Versicherungsangaben |
| erstellt_am | DATETIME | nein | Zeitpunkt der Anlage |
| aktualisiert_am | DATETIME | nein | Letzte Aenderung |

---

### 4.2 Tabelle: `kategorie`

Klassifikation der Exponate.

| Feld | Typ | NULL | Beschreibung |
|-----|-----|------|-------------|
| id | INT PK | nein | Technischer Primaerschluessel |
| name | VARCHAR(255) | nein | Kategoriename (eindeutig) |
| beschreibung | TEXT | ja | Beschreibung |

---

### 4.3 Tabelle: `aktenplan`

Archivische Ordnung der Exponate.

| Feld | Typ | NULL | Beschreibung |
|-----|-----|------|-------------|
| aktenzahl | INT PK | nein | Aktenplanschluessel |
| titel | VARCHAR(255) | nein | Bezeichnung |
| bemerkung | TEXT | ja | Zusatzinfo |

---

### 4.4 Tabelle: `user`

Benutzerkonten fuer die API (Login + Rollen).

| Feld | Typ | NULL | Beschreibung |
|-----|-----|------|-------------|
| id | INT PK | nein | Technischer Primaerschluessel |
| username | VARCHAR(50) | nein | Benutzername (eindeutig) |
| password_hash | VARCHAR(255) | nein | Passwort-Hash (bcrypt) |
| role | ENUM | nein | Rolle (`user` / `admin`) |
| created_at | DATETIME | nein | Anlegezeit |
| updated_at | DATETIME | nein | Letzte Aenderung |

---

### 4.5 Tabelle: `exponat_media`

Medien (Fotos, Dateien) zu einem Exponat.

| Feld | Typ | NULL | Beschreibung |
|-----|-----|------|-------------|
| id | INT PK | nein | Technischer Primaerschluessel |
| exponat_id | INT FK | nein | Zugehoeriges Exponat |
| dateiname | VARCHAR(255) | nein | Dateiname / relativer Pfad |
| titel | VARCHAR(255) | ja | Bildtitel |
| beschreibung | TEXT | ja | Beschreibung |
| ist_titelbild | BOOLEAN | nein | Kennzeichnung Titelbild |
| sortierung | INT | nein | Reihenfolge |
| mime_typ | VARCHAR(100) | ja | MIME-Typ |
| dateigroesse | INT | ja | Dateigroesse in Bytes |
| hochgeladen_am | DATETIME | nein | Upload-Zeitpunkt |
| titelbild_key | TINYINT (generated) | ja | Hilfsspalte fuer UNIQUE Titelbild (nur bei `ist_titelbild=TRUE` gesetzt) |

---

### 4.6 Objektarten (Detailtabellen)

Objektarten sind als Detailtabellen umgesetzt:
- Primaerschluessel = `exponat_id`
- gleichzeitig Fremdschluessel auf `exponat(id)`

Wichtig (Ist-Zustand):
- Pro Exponat existiert **0 oder 1** Detail-Datensatz.
- Die API legt eine Detailzeile nur an, wenn im Request unter `detail` mindestens ein Feld gesetzt ist.
- Beim Lesen liefert die API `detail = null`, wenn alle Detailfelder `NULL` sind.

#### 4.6.1 `exponat_uniform`

| Feld | Typ | NULL | Beschreibung |
|-----|-----|------|-------------|
| exponat_id | INT PK/FK | nein | Referenz Exponat |
| art | VARCHAR(255) | ja | Uniformart |
| rang | VARCHAR(255) | ja | Dienstgrad |
| mannschaft | BOOLEAN | ja | Mannschaftszuordnung |
| modell | VARCHAR(255) | ja | Modell |
| anmerkung | TEXT | ja | Zusatzinfos |

(Weitere Objektarten analog.)

---

## 5. ENUM-Definitionen

### 5.1 `objekt_typ`
- uniform
- bewaffnung
- ausruestung
- fahrzeug
- inventar
- abzeichen
- sonstiges

### 5.2 `epoche`
- 1848-1918
- 1918-1938
- 1938-1945
- 1945-2005
- ab 2006

### 5.3 `zustand`
- sehr gut
- gut
- mittel
- schlecht

`NULL` = noch nicht bewertet

### 5.4 `role`
- user
- admin

---

## 6. Fachliche Regeln (nicht durch SQL erzwungen)

- Jedes Exponat hat genau eine Objektart (`objekt_typ`)
- Pro Exponat kann es maximal ein Titelbild geben (durch UNIQUE KEY `uq_media_titelbild` in `exponat_media` erzwungen)
- Medien werden im Dateisystem gespeichert
- NULL-Werte sind bewusst erlaubt, um fruehes Erfassen zu ermoeglichen
- Passwoerter werden nur als Hash gespeichert (kein Klartext)

Hinweis zur Umsetzung "max. 1 Titelbild":
- MariaDB/MySQL haben kein echtes "partial unique index" Feature wie PostgreSQL.
- Stattdessen wird ein generated column Trick verwendet: `titelbild_key` ist nur bei `ist_titelbild = TRUE` gesetzt, sonst `NULL`.
- Dadurch erlaubt der UNIQUE Key mehrere NULLs, aber nur ein `titelbild_key = 1` pro `exponat_id`.
- Voraussetzungen: MariaDB >= 10.2 (lokal: 10.4.32 OK; Produktion: 10.11 OK).
- Upgrade einer bestehenden DB: siehe `db/migrations/2025-12-19_add_uq_media_titelbild.sql`.

---

## 7. Seed-Daten

Initialdaten fuer Entwicklung/Tests liegen in `db/seed.sql` (Kategorien, Aktenplan).
Default-Admin: `admin` / `admin` (bitte nach dem ersten Login aendern).

---

## 8. Medien-Dateisystem

```text
exponate/{exponat_id}/
```

Dateinamen werden serverseitig vergeben (z. B. UUID/Random). In der DB wird ein Storage-Key gespeichert; lokal mapped dieser nach `uploads/`, remote nach WebDAV.

---

## 9. Zielsetzung der Dokumentation

Dieses Dokument dient:
- als fachliche Beschreibung des Datenmodells
- als Referenz fuer Entwickler
- als Wissensbasis fuer CLI-Tools und KI-Systeme
- als Grundlage fuer Migration, Wartung und Erweiterung
