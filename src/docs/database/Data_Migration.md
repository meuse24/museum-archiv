# Datenmodell Exponatverwaltung Polizeimuseum Vorarlberg

**Stand:** 15. August 2026 · **Revision 4** (E-Mail-Authentifizierung ergänzt)
**Auftraggeber:** Landespolizeidirektion Vorarlberg, Polizeimuseum
**DBMS:** MariaDB 12.1 · InnoDB · utf8mb4 / utf8mb4_unicode_ci
**Stack:** PHP 8.2 (REST-API, Apache) · React 19 / TypeScript / Vite 7 / Material UI / TanStack Query
**Lauffähiges Schema:** [`src/database/v2/01_ddl.sql`](../../database/v2/01_ddl.sql) · [`src/database/v2/02_seed.sql`](../../database/v2/02_seed.sql) · [`src/database/v2/03_verify.sql`](../../database/v2/03_verify.sql) · [`src/database/v2/04_beilagen.sql`](../../database/v2/04_beilagen.sql)

---

## Inhalt

1. [Aufgabenstellung und Rahmenbedingungen](#1-aufgabenstellung-und-rahmenbedingungen)
2. [Gesetzte Architekturentscheidungen](#2-gesetzte-architekturentscheidungen)
3. [Beantwortete Rückfragen und getroffene Annahmen](#3-beantwortete-rückfragen-und-getroffene-annahmen)
4. [Konzeptioneller Überblick](#4-konzeptioneller-überblick-für-die-fachseite)
5. [ER-Diagramm](#5-er-diagramm)
6. [Tabellenverzeichnis](#6-tabellenverzeichnis)
7. [DDL](#7-ddl)
8. [Objektnummer, Entwurfsstatus und Vollständigkeitsprüfung](#8-objektnummer-entwurfsstatus-und-vollständigkeitsprüfung)
9. [Beilagen: Ablage, Namenskonvention, Deployment](#9-beilagen-ablage-namenskonvention-deployment)
10. [Suche, Indizes und Auswertungen](#10-suche-indizes-und-auswertungen)
11. [Erfassungs-Wizard und REST-Endpunkte](#11-erfassungs-wizard-und-rest-endpunkte)
12. [Erweiterbarkeit](#12-erweiterbarkeit)
13. [Mapping-Tabelle Excel → Datenbank](#13-mapping-tabelle-excel--datenbank)
14. [Fachliche Entscheidungen und verbliebene Empfehlungen](#14-fachliche-entscheidungen-und-verbliebene-empfehlungen)
15. [Abgleich mit dem Prototyp-Schema](#15-abgleich-mit-dem-prototyp-schema)
16. [Umstellungsplan und Arbeitspakete](#16-umstellungsplan-anwendung-umschaltung-rückfallebene)
17. [Testplan und Abnahmekriterien](#17-testplan-und-abnahmekriterien)
18. [Optionale Erweiterungen](#18-optionale-erweiterungen-über-den-auftrag-hinaus)

> **Freigabestand — umsetzungsbereit.** Der fachliche Entwurf ist abgestimmt, alle offenen Punkte sind entschieden (Kap. 14.1), das Schema ist gegen MariaDB 12.1 verifiziert und der Umsetzungsplan in 27 Arbeitspakete gegliedert (Kap. 16.6).
>
> **Keine Datenmigration:** Es sind keine Alt- oder Bestandsdaten zu übernehmen — einzig die Auswahllisten aus dem Excel-Sheet, und die sind in `src/database/v2/02_seed.sql` vollständig umgesetzt (Kap. 16.1).
>
> **Zwei Dinge, die vor der Terminplanung bekannt sein sollten:** Der Umstellungsaufwand in der Anwendung (Kap. 16.2) ist eine Neuimplementierung der Exponat-Funktionalität, kein Refactoring. Und die Katalogverwaltung samt Zusammenführen-Funktion (Pakete A7–A9) muss vor der ersten echten Erfassung stehen — sie ersetzt die gestrichenen „Sonstiges"-Ventile.

---

## 1. Aufgabenstellung und Rahmenbedingungen

Der fachlich verantwortliche Leiter des Polizeimuseums — Experte für Polizeihistorie, IT-Laie — hat seine Überlegungen zur elektronischen Erfassung in einem Excel-Sheet notiert (`Projekt hist. Erfassungsunterlagen.xlsx`), als verschachtelte Einrückstruktur, nicht als Datenmodell. Vermerke wie „Auswahl", „Freitext", „mehrfache Nennung möglich", „Untergliederung" und „???" sind seine Hinweise auf Feldtyp beziehungsweise offene Punkte.

Dieses Dokument überführt das Sheet in ein normalisiertes relationales Modell (Ziel 3NF, begründete Abweichungen ausgewiesen) und dient als Basis für die Weiterentwicklung der Webapplikation.

### Rahmen

| Punkt | Festlegung |
|---|---|
| **Ausgangslage** | Grüne Wiese, vom Auftraggeber bestätigt: keine Echtdaten, keine Altnummern, keine Datenmigration. Übernommen werden ausschließlich die Auswahllisten aus dem Excel-Sheet (Kap. 16.1). Das vorhandene Prototyp-Schema ist **nicht** bindend und wird ersetzt (Kap. 15). |
| **Mengengerüst** | ca. 2.000 Exponate initial, Zuwachs ca. 500/Jahr, 4 gleichzeitige Erfasser |
| **Infrastruktur** | Docker Compose (MariaDB, PHP/Apache, Node 24 Alpine); Docker-Volume für die DB, Bind-Mount für Uploads |
| **Deployment** | separates `dist/`-Paket für World4You (FTP/WebDAV) |
| **Sprache im Schema** | deutsche Fachbegriffe, `snake_case`; technische Präfixe/Suffixe englisch (`_id`, `created_at`, `updated_by`, `deleted_at`) |
| **Priorität** | schneller Erfassungsprozess: Zuordnung → Detaildaten → Grunddaten → Beilagen, überwiegend per Dropdown |

### MariaDB-Spezifika, die den Entwurf beeinflusst haben

- **`JSON` ist ein Alias für `LONGTEXT`** mit `json_valid()`-CHECK — kein Binärformat, keine Pfad-Indizes ohne virtuelle Spalten. Deshalb wird JSON nur an einer Stelle verwendet und dort ausdrücklich nicht auswertbar (`exponat_aenderung.aenderungen`).
- **Keine partiellen Indizes.** Die Regel „höchstens ein aktives Titelbild pro Exponat" wird deshalb über eine `STORED`-generierte Spalte plus `UNIQUE`-Index gelöst, nicht per Trigger (NULL-Werte kollidieren in einem UNIQUE-Index nicht). Die generierte Spalte muss `deleted_at` einbeziehen — sonst blockiert eine soft gelöschte Beilage dauerhaft jedes neue Titelbild. „Mindestens ein Titelbild" ist damit **nicht** abgedeckt und wird in `v_exponat_unvollstaendig` geprüft.
- **CHECK-Constraints werden erzwungen**, dürfen aber **keine Unterabfragen** enthalten. Das hat direkte Folgen für die Freitext-Regel — siehe Kap. 2.4.
- **FULLTEXT ist unter InnoDB verfügbar**, mit `innodb_ft_min_token_size = 3` als Standard.
- `TIMESTAMP` wurde durchgängig durch `DATETIME` ersetzt (2038-Grenze; Museumsbestände sind Langzeitdaten).

---

## 2. Gesetzte Architekturentscheidungen

Diese vier Punkte waren vorgegeben und werden umgesetzt. Wo sie zu einem konkreten Problem führen, ist die Lösung an Ort und Stelle vermerkt.

### 2.1 Detaildaten: Class Table Inheritance (CTI)

Gemeinsame Grunddaten in `exponat`, je Objektart eine 1:1-Detailtabelle mit FK auf `exponat.id` und `ON DELETE CASCADE`. Kein EAV (erzwingt Pivotierung und vielfache JOINs), kein Single Table Inheritance (eine sehr breite Tabelle voller NULL-Spalten).

> **Konkretes Problem und Lösung — CTI auf der richtigen Ebene.**
> Hängt man die Detailtabellen an die **Zuordnung** (die 8 Werte aus Sheet A21–B28), bricht das Muster bei zwei Zuordnungen:
> - **Papier/Daten** hat sieben Untertypen mit nahezu disjunkten Feldern (Buch: Titel/Autor/Auflage — Foto: Farbe/SW/Darstellung — Akte: Aktenzahl — Chronik: Dienststelle/Band/Kopie). Eine gemeinsame Tabelle hätte über 20 Spalten, von denen je Datensatz rund 80 % NULL wären. Das ist exakt das Single-Table-Inheritance-Problem, das CTI vermeiden soll.
> - **Uniformierung** ebenso: „Dienstgradabzeichen" braucht Träger, Dienstgrad, Paar-Kennzeichen und Seite — Felder, die bei „Zubehör: Schuhe" bedeutungslos sind.
>
> **Lösung:** Die Gliederung ist dreistufig, nicht zweistufig. Wir führen eine Ebene `katalog_detailtyp` ein. Sie ist der eigentliche CTI-Diskriminator; `katalog_zuordnung` bleibt als Gruppierung für das Dropdown erhalten. Ergebnis: **18 Detailtypen auf 11 schlanke Detailtabellen**. Detailtypen mit identischer Feldstruktur teilen sich eine Tabelle (Buch + Zeitung → `exponat_druckwerk`; Fotos + Karten/Pläne → `exponat_bildmedium`; Uniform + Kopfbedeckung + Zubehör → `exponat_uniform`; die beiden „Sonstiges" → `exponat_sonstiges`), unterschieden über `exponat.detailtyp_id`.

### 2.2 Standort: feste Ebenen als kaskadierende Kataloge

`katalog_standort` 1:n `katalog_raum` 1:n `katalog_ablage`, dazu die Fach-/Schubladennummer als Freitext am Exponat. Keine rekursive Adjazenzliste — die reale Tiefe ist immer identisch (Gebäude → Raum → Möbel), und drei flache Kataloge lassen sich in Material UI als abhängige Dropdowns flüssiger abbilden.

> **Konkretes Problem und Lösung — Teilangaben und Vorgangszustände.**
> 1. Hängt am Exponat nur `ablage_id`, lässt sich ein Objekt, von dem nur „Bregenz LPD" bekannt ist, nicht erfassen — ein direkter Widerspruch zum Entwurfsmodus (2.3). Zudem kostet jeder Standortfilter drei JOINs. **Lösung:** Alle drei FKs (`standort_id`, `raum_id`, `ablage_id`) liegen nullable am Exponat. Bewusste Denormalisierung; die Kaskaden-Konsistenz stellt das Backend beim Speichern her, die View `v_exponat_konsistenz` macht Abweichungen sichtbar — sie prüft „Raum gehört nicht zum Standort", „Ablage gehört nicht zum Raum" und Lücken in der Kaskade (Prüfzweige 2–4, Kap. 8.2).
> 2. „Leihgabe" und „Restauration" stehen im Sheet unter *Raum* (G33/G34), sind aber keine Räume, sondern **Vorgangszustände**: Ein Exponat in Restauration behält seinen Platz im Depotregal. **Lösung:** herausgelöst nach `katalog_verfuegbarkeit` (`exponat.verfuegbarkeit_id`). Der Raumkatalog enthält damit nur noch Archiv, Depot, Ausstellung und das Freitext-Ventil.

### 2.3 Pflichtfelder und Entwurfsstatus

Auf DB-Ebene sind nur `objektnummer` und `detailtyp_id` (plus die redundante `zuordnung_id`) `NOT NULL`. Alles Übrige ist optional, damit eine Erfassung jederzeit pausiert werden kann. `erfassungs_status` kennt `entwurf` und `abgeschlossen`.

Die Verankerung der Vollständigkeitsprüfung und die Vergabe der Objektnummer sind in **Kapitel 8** ausgeführt.

### 2.4 „Sonstiges + Freitext" — bewusst **nicht** umgesetzt

Die ursprüngliche Vorgabe lautete: jede Katalogtabelle bekommt ein Flag `ist_freitext`, jede Katalog-Fremdschlüsselspalte eine Partnerspalte `<name>_freitext`. Dieser Weg wurde nach der Auswertung **verworfen**. Er ist der einzige Punkt, an dem der Entwurf von den gesetzten Entscheidungen abweicht — die Begründung deshalb ausführlich.

**Warum das Muster im Sheet steht.** Der Auftraggeber hat seine Überlegungen notiert, ohne zu wissen, dass die Auswahllisten in der Anwendung **jederzeit erweiterbar** sind. Aus dieser Sicht ist „Sonstiges + Freitext" die einzig mögliche Notlösung für einen fehlenden Wert. Diese Annahme trifft nicht zu — und mit ihr entfällt der Grund für das gesamte Muster.

**Was daraus geworden wäre.** Umgesetzt hätte das Sheet **43 Ventile in 21 Katalogen** und **24 Freitextspalten** erzeugt, dazu ein `ist_freitext`-Flag in allen 26 Katalogen. Konkret entstanden dabei:

- **20 identische Ventile allein im Standortbaum** — 4× „Sonstiger Raum" (je Standort) und 16× „Sonstiges" (je Raum), weil Räume und Ablagen je Elternknoten instanziiert werden. Ausgerechnet für Kästen und Regale, also das Abzählbarste im ganzen Modell.
- **Ein „Sonstiges"-Exponat mit drei Freitextfeldern für dieselbe Frage:** `zuordnung_freitext`, `detailtyp_freitext` und die Anmerkung der Detailtabelle.
- **Eine tote Spalte** (`material_freitext`, weil der Materialkatalog gar kein Ventil hat) und **vier Kataloge mit einem Flag, das sie nie nutzen**.
- **Zwei Bedeutungen unter einem Flag:** In `katalog_abzeichentraeger` trugen sowohl „Sonstige" (*Auffang*) als auch „Zubehör" (*Präzisierung*, Sheet E81) `ist_freitext = 1` und teilten sich ein Feld.
- Vor allem aber: **jeder Freitext fällt aus jeder Auswertung.** „Insektenfraß", bei 30 Objekten von Hand getippt, ist für den Restaurator nicht auffindbar. Als Katalogeintrag ist es eine Abfrage.

**Die Regel dieses Schemas.** Alle Auswahllisten sind vom Museum selbst pflegbar. Fehlt ein Wert, wird er **in der Liste angelegt** — nicht in ein Freitextfeld getippt. Es gibt daher weder `ist_freitext` noch `<name>_freitext`. Ein NULL-Fremdschlüssel bedeutet ausschließlich *noch nicht erfasst*.

**Zwei Ausnahmen, die keine Ventile sind, sondern echte Restkategorien:** `katalog_zuordnung.Sonstiges` (Sheet B27) und die beiden „Sonstiges"-Detailtypen (Sheet B138 und C201). Eine Sammlung braucht ein Fach für Kuriositäten; man legt nicht für jedes Einzelstück eine neue Zuordnung mit eigener Detailtabelle an. Sie sind normale Katalogwerte ohne Sonderbehandlung — was das Objekt ist, steht in `bezeichnung` und `anmerkung`.

**Was das einspart:**

| entfällt | Umfang |
|---|---|
| Freitextspalten | 24 |
| `ist_freitext`-Spalten | 26 Kataloge |
| Katalogeinträge „Sonstiges" | 43 |
| Hilfsview `v_freitext_belegung` | 21 handgepflegte UNION-Zweige |
| Prüfzweige in `v_exponat_konsistenz` | 2 |
| Freitext-Validator im Backend | ganz |

Und damit entfällt das Problem, das diese Entscheidung ursprünglich aufwarf: Die Regel „Freitext nur bei gesetztem Flag" war in MariaDB **nicht als CHECK ausdrückbar** (Unterabfragen sind dort verboten) und hätte dauerhaft von Anwendungslogik plus Reportviews abgehangen. Ohne Ventile gibt es nichts mehr zu prüfen.

> **Preis, den das Projekt tragen muss:** Die **Katalogverwaltung in der Oberfläche inklusive Zusammenführen-Funktion** wird von einer Komfortfunktion zur Voraussetzung für den Erfassungsstart. Ohne sie blockiert jeder fehlende Wert die Arbeit. Sie ist deshalb Arbeitspaket der ersten Ausbaustufe (Kap. 16.6), nicht Nacharbeit.

**Fließtext hat genau zwei Orte am Exponat:** `besonderheit` (was ist an diesem Stück bemerkenswert — Sheet I47) und `anmerkung` (interne Notiz zur Erfassung — Sheet Spalte Q). Das früher zusätzlich vorgesehene Feld `beschreibung` ist entfallen; drei Fließtextfelder ohne trennscharfe Bedeutung hätten vier Erfasser zu vier verschiedenen Gewohnheiten geführt.

**JSON** kommt im Schema nur noch an einer Stelle vor: `exponat_aenderung.aenderungen` als Diff der Änderungshistorie, ausdrücklich nicht auswertbar. Die frühere Tabelle `exponat_generisch` mit `zusatzdaten` ist entfallen — seit `modell` und `anmerkung` an `exponat` liegen, braucht ein neuer Detailtyp keinen Zwischenspeicher mehr.

---

## 3. Beantwortete Rückfragen und getroffene Annahmen

### 3.1 Vom Auftraggeber entschieden

| # | Frage | Entscheidung |
|---|---|---|
| 1 | Epochen doppelt definiert (Grundmaske „1848–1918" vs. Foto „Monarchie") | **Zusammenführen** zu einem hierarchischen `katalog_epoche`. Ein Oberbegriff je Zeitraum, Untergliederungen als Kinder. |
| 2 | Kataloghierarchie der Zuordnung bei ungleicher Tiefe | Oberste Ebene fixiert; tiefere Ebenen in fachspezifische Kataloge, die an der jeweiligen Detailtabelle hängen. Keine generische Adjazenzliste über vier Ebenen. |
| 3 | „GrInsp" erscheint bei Dienstführung **und** Mannschaft | **In beiden belassen** — historisch korrekt. Umgesetzt als ein Dienstgrad-Datensatz mit m:n-Zuordnung zu zwei Verwendungsgruppen (`katalog_dienstgrad_gruppe`). |
| 4 | „Modell" und „Anmerkung" quer über alle Detailtypen | Standardfelder `modell` + `anmerkung` in jeder Detailtabelle, außer wo das Sheet die Modellspalte leer lässt (Inventar, Papier/Daten → nur `anmerkung`). |
| 5 | „EDV ???" bei Datenträgern | Generischer `katalog_datentraegerart`: Film, Video, Diskette, CD/DVD, Festplatte, USB-Stick, Sonstiges. |
| 6 | Objektnummer beim Entwurf | **Echte Objektnummer sofort bei der Erstanlage** — keine Platzhalter, kein späteres Überschreiben. Vergabeverfahren siehe Kap. 8.1. |
| 7 | „Summenbildung?" beim Wert | Zurückgestellt; wird softwareseitig behandelt. Das Modell liefert dafür `v_exponat_aktueller_wert` (Kap. 10.3). |

### 3.2 Vom Entwurf getroffene Annahmen — bitte gegenprüfen

| # | Annahme | Begründung |
|---|---|---|
| A1 | **`exponat.bezeichnung`** (VARCHAR 255) neu eingeführt, DB-seitig nullable, beim Abschluss verpflichtend | Das Sheet kennt unter „Objekt" nur die Nummer. Ohne sprechende Bezeichnung zeigt jede Trefferliste nur Nummern — die Anwendung wäre praktisch unbedienbar. Entschieden — Kap. 14.1, Nr. 1. |
| A2 | **`modell`, `besonderheit`, `anmerkung` liegen an `exponat`**, nicht in den Detailtabellen | Nur dort erfasst sie der FULLTEXT-Index. `anmerkung` lag zuvor 14-mal verstreut und war damit grundsätzlich nicht durchsuchbar — ausgerechnet das Feld, in dem das meiste Wissen landet (Kap. 6.3a). Ein ursprünglich zusätzlich vorgesehenes `beschreibung` ist entfallen: zwei klar getrennte Fließtextfelder sind besser als drei unscharfe. |
| A3 | Epoche `ab 2006` ergänzt | Das Sheet endet bei 2005. Neuzugänge nach 2006 hätten sonst keine Epoche. |
| A4 | „Leihgabe"/„Restauration" aus dem Raumkatalog herausgelöst | Siehe 2.2. Bestätigt — Kap. 14.1, Nr. 3. |
| A5 | Ausrüstungsart als **Mehrfachnennung** modelliert | Sheet G109 vermerkt „mehrfache Nennung möglich" neben der Liste Beleuchtung/Fesselung/… |
| A6 | Räume und Ablagen je Standort **instanziiert** (3 Räume + Freitext je Standort, 3 Ablagen + Freitext je Raum) | Der Katalog braucht echte Orte, keine Ortsarten. Der Seed legt die Kombinationen an, damit vor der ersten Erfassung nichts gepflegt werden muss. |
| A7 | Aktenplan als eigene Tabelle beibehalten | Sheet E169 verweist ausdrücklich auf „Kanzleiordnung/Aktenplan der Bundesgendarmerie". Der Seed enthält nur einen Platzhalter; die Inhalte liefert das Museum. |

---

## 4. Konzeptioneller Überblick (für die Fachseite)

Sechs Sätze, die dem Museumsleiter ohne IT-Fachjargon erklärt werden können.

**1 · Baukasten-Prinzip.** Jedes Exponat bekommt einen Haupteintrag mit allem, was für *alle* Objekte gleich ist: Nummer, Bezeichnung, Epoche, Standort, Herkunft, Zustand, Wert. Zusätzlich wird genau ein passender „Detail-Waggon" angehängt — bei einer Kopfbedeckung ein anderer als bei einem Buch. So gibt es nirgends leere Felder, die niemanden interessieren.

**2 · Der Waggon hängt am Detailtyp, nicht an der groben Gruppe.** „Papier/Daten" ist zu grob: Ein Buch und ein Foto haben fast nichts gemeinsam. Deshalb wählt der Erfasser im zweiten Schritt den Detailtyp („Buch", „Foto", „Akte"), und daran hängt die Detailmaske. Die acht Gruppen aus dem Sheet bleiben als Überschriften im Dropdown erhalten.

**3 · Alle Auswahllisten sind pflegbar.** Standorte, Zustände, Dienstgrade, Materialien — alles liegt in eigenen Listen, die der Museumsleiter selbst ergänzen kann, ohne dass ein Programmierer eingreift. Gestrichene Einträge werden nur stillgelegt, nicht gelöscht, damit alte Exponate ihre Zuordnung behalten.

**4 · Kein Sammelfach „Sonstiges".** Im Erfassungsblatt steht an vielen Stellen „Sonstiges: Freitext" — nach unserem Verständnis deshalb, weil beim Notieren nicht klar war, dass die Auswahllisten später jederzeit erweitert werden können. Genau das können sie. Fehlt ein Wert, wird er in der Liste angelegt, statt ihn in ein Textfeld zu tippen. Der Unterschied ist praktisch: Was in der Liste steht, findet man später wieder und kann es auszählen. Was im Textfeld steht, ist für jede Auswertung verloren. Bleibt ein Objekt eine echte Kuriosität, gibt es weiterhin die Gruppe „Sonstiges" — aber als richtige Kategorie, nicht als Notausgang.

**5 · Standort-Wasserfall mit Zwischenstopp.** Gebäude → Raum → Kasten bauen aufeinander auf. Man kann aber auch nur das Gebäude angeben, wenn der genaue Platz noch unklar ist. Ob ein Objekt gerade verliehen ist oder restauriert wird, steht getrennt davon — sein Lagerplatz bleibt erhalten.

**6 · Kassenbuch statt Radiergummi.** Der Wert wird nie überschrieben, sondern als Liste von Bewertungen geführt. So sieht man die Entwicklung über die Jahre, und für die Versicherung rechnet das System automatisch mit der jeweils neuesten Schätzung.

**7 · Zwei Textfelder, klar getrennt.** *Besonderheit* — was ist an diesem Stück bemerkenswert. *Anmerkung* — interne Notiz zur Erfassung. Beide stehen am Exponat selbst und werden von der Volltextsuche erfasst, ebenso wie Bezeichnung und Modell. Damit findet die Suche auch das, was jemand nur nebenbei notiert hat.

---

## 5. ER-Diagramm

```mermaid
erDiagram
    KATALOG_ZUORDNUNG ||--o{ KATALOG_DETAILTYP : "gruppiert"
    KATALOG_DETAILTYP ||--o{ EXPONAT : "bestimmt Detailtabelle"
    KATALOG_ZUORDNUNG ||--o{ EXPONAT : "Filterebene"

    KATALOG_STANDORT ||--o{ KATALOG_RAUM : "enthaelt"
    KATALOG_RAUM     ||--o{ KATALOG_ABLAGE : "enthaelt"
    KATALOG_STANDORT ||--o{ EXPONAT : "Gebaeude (optional)"
    KATALOG_RAUM     ||--o{ EXPONAT : "Raum (optional)"
    KATALOG_ABLAGE   ||--o{ EXPONAT : "Ablage (optional)"
    KATALOG_VERFUEGBARKEIT ||--o{ EXPONAT : "Vorgangszustand"
    KATALOG_HERKUNFTSART   ||--o{ EXPONAT : "Erwerbsart"
    KATALOG_ZUSTAND        ||--o{ EXPONAT : "Erhaltungsgrad"

    EXPONAT {
        bigint id PK
        varchar objektnummer UK
        varchar bezeichnung
        bigint zuordnung_id FK
        bigint detailtyp_id FK
        bigint standort_id FK
        bigint raum_id FK
        bigint ablage_id FK
        varchar ablage_fach
        bigint verfuegbarkeit_id FK
        bigint herkunftsart_id FK
        varchar herkunft_name
        smallint herkunft_jahr
        varchar herkunft_akte
        bigint zustand_id FK
        tinyint ist_versichert
        varchar modell
        text besonderheit
        text anmerkung
        enum erfassungs_status
        int version
        datetime created_at
        bigint created_by FK
        datetime updated_at
        bigint updated_by FK
        datetime deleted_at
    }

    KATALOG_DETAILTYP {
        bigint id PK
        bigint zuordnung_id FK
        varchar code UK
        varchar bezeichnung
        varchar detail_tabelle "NULL = keine Detailzeile"
        smallint sortierung
        tinyint aktiv
    }

    %% Mehrfachnennungen - Freitext jeweils neben dem FK
    EXPONAT ||--o{ EXPONAT_EPOCHE : "Epochen"
    EXPONAT_EPOCHE }o--|| KATALOG_EPOCHE : "Katalog"
    KATALOG_EPOCHE ||--o{ KATALOG_EPOCHE : "Untergliederung"

    EXPONAT ||--o{ EXPONAT_ZUSTANDSANMERKUNG : "Maengel"
    EXPONAT_ZUSTANDSANMERKUNG }o--|| KATALOG_ZUSTANDSANMERKUNG : "Katalog"

    EXPONAT ||--o{ EXPONAT_VERWENDUNGSGRUPPE : "Mannschaft/DF/Offizier"
    EXPONAT_VERWENDUNGSGRUPPE }o--|| KATALOG_VERWENDUNGSGRUPPE : "Katalog"

    EXPONAT ||--o{ EXPONAT_AUSRUESTUNGSART : "Ausruestungsarten"
    EXPONAT ||--o{ EXPONAT_DARSTELLUNG : "Bildinhalte"
    EXPONAT ||--o{ EXPONAT_DIENSTGRAD : "dargestellte Dienstgrade"
    EXPONAT_DIENSTGRAD }o--|| KATALOG_DIENSTGRAD : "Katalog"
    KATALOG_DIENSTGRAD ||--o{ KATALOG_DIENSTGRAD_GRUPPE : "GrInsp in zwei Gruppen"
    KATALOG_VERWENDUNGSGRUPPE ||--o{ KATALOG_DIENSTGRAD_GRUPPE : "Gruppe"

    %% 1:n
    EXPONAT ||--o{ EXPONAT_WERT_HISTORIE : "Bewertungen"
    EXPONAT ||--o{ EXPONAT_BEILAGE : "Fotos und Dokumente"
    EXPONAT ||--o{ EXPONAT_AENDERUNG : "Aenderungshistorie"

    %% CTI: genau eine Detailzeile, bestimmt durch detailtyp_id
    EXPONAT ||--o| EXPONAT_ABZEICHEN : "Ehre/Abzeichen"
    EXPONAT ||--o| EXPONAT_UNIFORM : "Uniform, Kopfbedeckung, Zubehoer"
    EXPONAT ||--o| EXPONAT_DIENSTGRADABZEICHEN : "Dienstgradabzeichen"
    EXPONAT ||--o| EXPONAT_AUSRUESTUNG : "Ausruestung"
    EXPONAT ||--o| EXPONAT_BEWAFFNUNG : "Bewaffnung"
    EXPONAT ||--o| EXPONAT_INVENTAR : "Inventar"
    EXPONAT ||--o| EXPONAT_DRUCKWERK : "Buch, Zeitung"
    EXPONAT ||--o| EXPONAT_CHRONIK : "Chronik"
    EXPONAT ||--o| EXPONAT_AKTE : "Akten"
    EXPONAT ||--o| EXPONAT_BILDMEDIUM : "Fotos, Karten"
    EXPONAT ||--o| EXPONAT_DATENTRAEGER : "Datentraeger"

    EXPONAT_AKTE }o--|| AKTENPLAN : "Kanzleiordnung"
    BENUTZER ||--o{ EXPONAT : "erfasst/aendert"
```

---

## 6. Tabellenverzeichnis

Feldlisten mit Datentypen, Schlüsseln und Constraints stehen vollständig im DDL. Hier der Zweck jeder Tabelle und die Besonderheiten.

### 6.1 System (5)

| Tabelle | Zweck | Anmerkung |
|---|---|---|
| `benutzer` | Anmeldung an der REST-API | eindeutige persönliche E-Mail, Verifizierungszeitpunkt, optionaler Passwort-Hash für offene Einladungen und `auth_version` zur Session-Invalidierung |
| `benutzer_token` | Einladungs-, Bestätigungs- und Reset-Tokens | nur SHA-256-Hash; Zweck, Ablauf, Verbrauch und Einmaligkeit werden serverseitig geprüft |
| `schema_migration` | Journal für Vorwärtsmigrationen | verhindert die doppelte Anwendung produktiver Migrationen |
| `nummernkreis` | fortlaufende Objektnummern | PK = Kreisname; Vergabe per `SELECT … FOR UPDATE`, siehe Kap. 8.1 |
| `exponat_aenderung` | einfache Änderungshistorie | `aenderungen` als JSON-Diff, ausdrücklich nur zur Anzeige |

### 6.2 Globale Kataloge (15)

Einheitliches Muster: `id`, `code` (stabiler Schlüssel für Seed und Backend, UNIQUE), `bezeichnung` (vom Museum änderbar), `sortierung`, `aktiv`, `created_at`, `updated_at`, `deleted_at`. **Kein `ist_freitext`** — siehe Kap. 2.4.

| Tabelle | Zweck | Besonderheit |
|---|---|---|
| `katalog_zuordnung` | 8 Hauptgruppen aus Sheet A21–B28 | reine UI-Gruppierung |
| `katalog_detailtyp` | 18 Detailtypen | **CTI-Diskriminator**; `detail_tabelle` benennt die Zieltabelle, `NULL` = keine Detailzeile (3 von 18 Typen) |
| `katalog_epoche` | Zeiträume | `parent_id`, zweistufig; vereint Grundmasken- und Fotoepochen |
| `katalog_standort` | Gebäude/Dienststelle | |
| `katalog_raum` | Raum je Standort | FK `standort_id` |
| `katalog_ablage` | Möbel/Behältnis je Raum | FK `raum_id` |
| `katalog_verfuegbarkeit` | im Bestand / verliehen / in Restauration | aus dem Raumkatalog herausgelöst |
| `katalog_herkunftsart` | Erwerbsart | |
| `katalog_zustand` | I / II / III / IV | |
| `katalog_zustandsanmerkung` | Mängel | Mehrfachnennung |
| `katalog_schaetzer` | Wertermittler | |
| `katalog_verwendungsgruppe` | Mannschaft / Dienstführung / Offizier | |
| `katalog_dienstgrad` | 16 Dienstgrade, gruppenunabhängig | `langtext` für die Langform |
| `katalog_dienstgrad_gruppe` | m:n Dienstgrad ↔ Verwendungsgruppe | löst „GrInsp in zwei Gruppen" |
| `aktenplan` | Kanzleiordnung der Bundesgendarmerie | PK = `aktenzahl` (fachlicher Schlüssel) |

### 6.3 Detailkataloge (12)

`katalog_abzeichenart`, `katalog_abzeichenmaterial`, `katalog_uniformart` (mit `detailtyp_id`, damit das Dropdown je Detailtyp filtert), `katalog_abzeichentraeger`, `katalog_ausruestungsart` (mit `hat_unterart`), `katalog_taschenart`, `katalog_waffenart`, `katalog_inventarart`, `katalog_sachzuordnung`, `katalog_dienststelle`, `katalog_darstellung`, `katalog_datentraegerart` — alle nach demselben Katalogmuster.

### 6.4 Kern und Mehrfachnennungen (9)

| Tabelle | Zweck | Anmerkung |
|---|---|---|
| `exponat` | Grunddaten | `NOT NULL` nur bei `objektnummer`, `zuordnung_id`, `detailtyp_id`; FULLTEXT über `bezeichnung, modell, besonderheit, anmerkung`; `version` als optimistische Sperre |
| `exponat_epoche` | m:n Epochen | dient auch Foto- und Kartenepochen |
| `exponat_zustandsanmerkung` | m:n Mängel | mit `freitext` |
| `exponat_verwendungsgruppe` | m:n Mannschaft/DF/Offizier | gilt für alle Uniform-Detailtypen |
| `exponat_ausruestungsart` | m:n Ausrüstungsarten | mit `freitext` |
| `exponat_darstellung` | m:n Bildinhalte bei Fotos | mit `freitext` |
| `exponat_dienstgrad` | m:n dargestellte Dienstgrade | mit `freitext` |
| `exponat_wert_historie` | 1:n Bewertungen | `betrag_eur`, `bewertungsjahr`, Schätzer; CHECK auf Jahr und Betrag |
| `exponat_beilage` | 1:n Dateien | `titelbild_key` als `STORED`-Spalte + UNIQUE → **höchstens ein** aktives Titelbild; „mindestens eines" prüft `v_exponat_unvollstaendig` |

### 6.5 CTI-Detailtabellen (11)

Die Detailtabellen enthalten **nur noch echte Fachfelder**. `modell` und `anmerkung` liegen an `exponat` (Kap. 6.3a), Ränge an `exponat_dienstgrad`.

| Tabelle | bediente Detailtypen | Kernfelder |
|---|---|---|
| `exponat_abzeichen` | Ehre/Abzeichen | Art, Material (Metall/Stoff), `hat_etui`, `hat_urkunde` |
| `exponat_uniform` | Uniform, Kopfbedeckung, Zubehör | `uniformart_id`, nach Detailtyp gefiltert. Rang über `exponat_dienstgrad` |
| `exponat_dienstgradabzeichen` | Dienstgradabzeichen | Träger, `ist_paar`, `seite`; Dienstgrade über `exponat_dienstgrad` |
| `exponat_ausruestung` | Ausrüstung | `taschenart_id`; Arten über `exponat_ausruestungsart` |
| `exponat_bewaffnung` | Bewaffnung | Waffenart |
| `exponat_inventar` | Inventar | Inventarart |
| `exponat_druckwerk` | Buch, Zeitung/Zeitschrift | Werktitel, Autor, Erscheinungsjahr, Auflage, Ausgabe-Nr., `ist_gebunden`, Sachzuordnung |
| `exponat_chronik` | Chronik | Dienststelle, Band, `enthaltene_beilagen`, `ist_original` |
| `exponat_akte` | Akten | `aktenzahl` (FK Aktenplan), `aktennummer` |
| `exponat_bildmedium` | Fotos, Karten/Pläne | `ist_farbe`; Epoche über `exponat_epoche`, Darstellung über `exponat_darstellung` |
| `exponat_datentraeger` | Daten/Datenträger | Datenträgerart |

**Drei Detailtypen haben gar keine Detailtabelle** (`detail_tabelle IS NULL`): *Fahrzeug* (Sheet D136), *Sonstiges* (D139) und *Sonstiges (Papier/Daten)* (E201). Das Sheet sieht dort ausschließlich Freitext vor — und der steht seit der Zusammenführung vollständig in den Grunddaten (`modell`, `anmerkung`). Für sie entsteht keine Detailzeile; `v_exponat_konsistenz` berücksichtigt das (Prüfzweige 5 und 6). Dieselbe Mechanik trägt später neue Detailtypen, solange sie keine eigenen Fachfelder brauchen (Kap. 12.1).

### 6.3a Zusammengeführte Felder an `exponat`

`modell`, `besonderheit` und `anmerkung` lagen ursprünglich in den einzelnen Detailtabellen — `anmerkung` allein 14-mal. Sie liegen jetzt an `exponat`, aus drei Gründen:

1. **Volltextsuche.** Ein FULLTEXT-Index kann nur eine Tabelle umfassen. In den Detailtabellen war `anmerkung` grundsätzlich nicht durchsuchbar — ausgerechnet das Feld, das laut Sheet (Spalte Q) bei praktisch jedem Detailtyp vorgesehen ist und in dem das meiste Wissen landen wird. Jetzt deckt `ft_exponat_suche` `bezeichnung`, `modell`, `besonderheit` und `anmerkung` ab.
2. **Kein Informationsverlust.** Ein Exponat hat höchstens eine Detailzeile, also gab es schon vorher genau ein Anmerkungsfeld je Objekt.
3. **Keine 11 JOINs** für eine Listenansicht mit Anmerkungs- oder Modellspalte.

Das Sheet vermerkt in den Spalten N und Q zeilenweise, *wo* Modell und Anmerkung vorgesehen sind — bei Inventar etwa nur die Anmerkung. Diese Information steckt jetzt nicht mehr im Schema, sondern in der Maskensteuerung des Frontends, genau wie die detailtypabhängigen Pflichtfelder.

### 6.6 Views (4)

| View | Zweck |
|---|---|
| `v_exponat_aktueller_wert` | jüngste Bewertung je Exponat, eindeutig per Tie-Breaker (Kap. 10.3) |
| `v_exponat_unvollstaendig` | **abgeschlossene** Datensätze mit fachlichen Lücken, inkl. detailtyp-spezifischer Pflichtfelder (Kap. 8.2) |
| `v_exponat_konsistenz` | 12 Prüfzweige für alle Invarianten, die kein Constraint erzwingen kann (Kap. 8.2) |
| `v_exponat_detailzeile` | Hilfsview: welche Detailtabelle enthält tatsächlich eine Zeile |

`v_exponat_detailzeile` ist eine UNION-View und wird von MariaDB als TEMPTABLE materialisiert. Die Prüf-Views laufen als Wartungs- und Reportabfragen, nicht im Erfassungspfad — bei wenigen tausend Datensätzen unkritisch.

Die frühere Hilfsview `v_freitext_belegung` ist mit den Freitext-Ventilen entfallen (Kap. 2.4).

**Gesamt: 52 Tabellen und 4 Views.**

---

## 7. DDL

Das vollständige, lauffähige Skript liegt in **[`src/database/v2/01_ddl.sql`](../../database/v2/01_ddl.sql)**, das Seed-Skript in **[`src/database/v2/02_seed.sql`](../../database/v2/02_seed.sql)**. Es liegt bewusst neben dem Altschema `src/database/schema.sql`, das bis zum Cutover in Betrieb bleibt (Kap. 16.4).

> **Zieldatenbank ist `museum_v2`, nicht `museum`.** Das DDL beginnt mit `DROP TABLE IF EXISTS` über alle eigenen Tabellen; ein Lauf gegen `museum` würde das Prototyp-Schema samt Inhalt vernichten. Der Umstieg auf den Namen `museum` erfolgt erst, wenn der Altbestand gesichert und die Umstellung entschieden ist.

```bash
docker exec -i museum-archiv-mariadb-1 \
  mariadb -uroot -p"$MUSEUM_DB_ROOT_PASSWORD" < src/database/v2/01_ddl.sql
docker exec -i museum-archiv-mariadb-1 \
  mariadb -uroot -p"$MUSEUM_DB_ROOT_PASSWORD" < src/database/v2/02_seed.sql
```

**Verifikationsstand (15.08.2026, MariaDB 12.1):** DDL und Seed laufen fehlerfrei durch — 52 Tabellen, 4 Views, 181 Katalogwerte und 16 Dienstgrad-Zuordnungen. Der zusätzlich zur ursprünglichen Übernahme aufgenommene Standort `st_frastanz` wird mit Code, Bezeichnung und Sortierung eigens verifiziert. Die E-Mail-Migrationen wurden zusätzlich auf einer Bestandsdatenbank mit genau einem Admin per Expand, geschütztem Backfill und Enforce geprüft. Die Beispielerfassung aus Kap. 11.3 läuft unverändert. Zusätzlich ausgeführt und bestanden: sämtliche Negativtests aus Kap. 17.1, darunter alle 14 Prüfzweige von `v_exponat_konsistenz` (je ein gezielt erzeugter Verstoß wird gefunden, ein sauberer Datensatz erscheint in keiner Prüf-View) sowie der Titelbild-Fall „soft gelöscht blockiert nicht, zweites aktives wird abgewiesen".

Die tragenden Ausschnitte zur Illustration:

```sql
-- Der CTI-Diskriminator: eine Ebene unterhalb der Zuordnung.
CREATE TABLE katalog_detailtyp (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  zuordnung_id    BIGINT UNSIGNED NOT NULL,
  code            VARCHAR(60)  NOT NULL,
  bezeichnung     VARCHAR(150) NOT NULL,
  detail_tabelle  VARCHAR(64)  NULL
                  COMMENT 'Nur Doku/Abgleich - nie in SQL interpolieren; NULL = keine Detailzeile',
  sortierung      SMALLINT     NOT NULL DEFAULT 100,
  aktiv           TINYINT(1)   NOT NULL DEFAULT 1,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at      DATETIME     NULL,
  UNIQUE KEY uq_detailtyp_code (code),
  KEY idx_detailtyp_zuordnung (zuordnung_id, aktiv, sortierung),
  CONSTRAINT fk_detailtyp_zuordnung FOREIGN KEY (zuordnung_id)
    REFERENCES katalog_zuordnung(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

```sql
-- Genau ein Titelbild je Exponat, ohne Trigger und ohne partiellen Index:
-- NULL-Werte kollidieren in einem UNIQUE-Index nicht.
ist_titelbild TINYINT(1) NOT NULL DEFAULT 0,
titelbild_key TINYINT UNSIGNED AS (IF(ist_titelbild = 1, 1, NULL)) STORED,
UNIQUE KEY uq_beilage_titelbild (exponat_id, titelbild_key),
```

```sql
-- Mehrfachnennungen sind reine Verknuepfungen - kein Freitext, weil ein
-- fehlender Wert im Katalog angelegt wird (Kap. 2.4).
CREATE TABLE exponat_zustandsanmerkung (
  exponat_id           BIGINT UNSIGNED NOT NULL,
  zustandsanmerkung_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (exponat_id, zustandsanmerkung_id),
  ...
);
```

---

## 8. Objektnummer, Entwurfsstatus und Vollständigkeitsprüfung

### 8.1 Aufbau und Vergabe der Objektnummer

**Format:** `EXP-JJJJ-NNNN` — z. B. `EXP-2026-0001`. Präfix, Jahr, vierstellige laufende Nummer. Bei 500 Zugängen pro Jahr reichen vier Stellen mit großem Abstand; das Format ist kurz genug für ein Etikett und sortiert alphabetisch korrekt.

**Vergabe:** Es gibt keine Platzhalter — die Nummer wird beim ersten Speichern vergeben und ist ab dann die echte, am Objekt angebrachte Nummer. `MAX(objektnummer)+1` scheidet aus: Bei vier gleichzeitigen Erfassern erzeugt das Duplicate-Key-Fehler. Stattdessen sperrt die Vergabe eine Zeile in `nummernkreis`:

```sql
START TRANSACTION;

-- (a) Jahr IMMER aus der Datenbank, nie aus der PHP-Laufzeit.
SELECT YEAR(CURDATE()) INTO @jahr;

-- (b) Jahreskreis selbst anlegen, falls er noch nicht existiert.
--     INSERT IGNORE ist idempotent: der zweite Erfasser am 1. Januar
--     laeuft ins Duplicate und macht folgenlos weiter.
INSERT IGNORE INTO nummernkreis (kreis, praefix, letzter_wert, stellen)
VALUES (CONCAT('objekt-', @jahr), CONCAT('EXP-', @jahr, '-'), 0, 4);

-- (c) Zeile sperren, hochzaehlen, Nummer bilden.
SELECT praefix, letzter_wert + 1, stellen
  INTO @praefix, @wert, @stellen
  FROM nummernkreis
 WHERE kreis = CONCAT('objekt-', @jahr)
   FOR UPDATE;                       -- sperrt die Zeile bis COMMIT

UPDATE nummernkreis SET letzter_wert = @wert
 WHERE kreis = CONCAT('objekt-', @jahr);

SET @objektnummer = CONCAT(@praefix, LPAD(@wert, @stellen, '0'));

INSERT INTO exponat (objektnummer, zuordnung_id, detailtyp_id, created_by)
VALUES (@objektnummer, :zuordnung, :detailtyp, :benutzer);

COMMIT;
```

### Jahreswechsel und Grenzfälle

| Frage | Antwort |
|---|---|
| **Wer legt `objekt-2027` an?** | Niemand. Schritt (b) legt den Kreis beim ersten Zugriff des neuen Jahres selbst an. Kein administrativer Eingriff, kein Termin, der vergessen werden kann. |
| **Was passiert am 1. Januar, wenn zwei Erfasser gleichzeitig speichern?** | Der erste `INSERT IGNORE` gewinnt, der zweite läuft folgenlos ins Duplicate. Beide sperren danach dieselbe Zeile und erhalten `…-0001` bzw. `…-0002`. |
| **Zeitzone?** | Das Jahr kommt aus `YEAR(CURDATE())` der **Datenbank**. Ein Webserver mit abweichender Zeitzone kann damit nicht in den falschen Kreis schreiben. Die DB-Zeitzone gehört einmalig in die Docker-Konfiguration (`TZ=Europe/Vienna`) und ist Teil der Abnahme. |
| **Mehr als 9.999 Einträge in einem Jahr?** | `LPAD` füllt nur auf, es kürzt nicht: aus 10000 wird `EXP-2026-10000`. Die Nummer wächst auf fünf Stellen, bleibt eindeutig und sortiert weiterhin korrekt (weil die Vorjahre alle vierstellig sind). Kein Fehlerfall — bei 500 Zugängen pro Jahr aber ohnehin theoretisch. |
| **Lücken in der Nummernfolge?** | Möglich, wenn eine Transaktion nach der Nummernvergabe scheitert. Fachlich unkritisch — die Nummer ist ein Identifikator, keine Zählung. Wer eine lückenlose Folge braucht, müsste die Vergabe bis zum erfolgreichen Commit hinauszögern und damit die Sperre verlängern. |

Die Sperre hält nur für die Dauer dieser kurzen Transaktion. `UNIQUE KEY uq_exponat_objektnummer` sichert das Ergebnis zusätzlich ab.

**Manuelle Korrektur** bleibt möglich: `objektnummer` ist ein VARCHAR ohne Formatzwang. Weicht das Museum später von der Konvention ab, verhindert nur der UNIQUE-Index Doppelvergaben. Eine Korrektur zieht **keine** Dateisystemoperation nach sich — die Ablage der Beilagen hängt an `exponat.id`, nicht an der Objektnummer (Kap. 9).

### 8.2 Wo die Vollständigkeitsprüfung verankert ist

Da auf DB-Ebene nur drei Felder erzwungen sind, greift die Qualitätssicherung dreistufig:

| Stufe | Mechanismus | Wirkung |
|---|---|---|
| **1 — Anwendungslogik** | Ein Validator im PHP-Backend prüft beim Wechsel `entwurf → abgeschlossen` dieselben Regeln, die `v_exponat_unvollstaendig` abbildet. Der Statuswechsel wird sonst mit HTTP 422 und Feldliste abgelehnt. | verhindert unvollständige Abschlüsse **im UI-Pfad** |
| **2 — Vollständigkeits-View** | `v_exponat_unvollstaendig` | fängt alles ab, was an Stufe 1 vorbeikommt |
| **3 — Konsistenz-View** | `v_exponat_konsistenz` | fängt strukturelle Fehler ab |

Stufe 1 allein wäre nicht ausreichend: Importe, Wartungsskripte, direkte SQL-Eingriffe und fehlerhafte API-Pfade können den Validator umgehen. Deshalb sind die Stufen 2 und 3 **nicht Doku, sondern ausformulierte Views**, die als Nachtlauf und als Abnahmetest nach jedem Release ausgeführt werden (Kap. 17).

**`v_exponat_unvollstaendig`** filtert bewusst auf `erfassungs_status = 'abgeschlossen'` — ein Entwurf *darf* unvollständig sein, das ist sein Zweck. Die View liefert zwei getrennte Spalten:

- **`fehlende_felder`** — fachlich zwingend: Bezeichnung, Standort, Zustand, Herkunft, mindestens eine Epoche, eine vorhandene Detailzeile, plus die **detailtyp-spezifischen** Pflichtfelder. Beispiele: bei *Dienstgradabzeichen* Träger, „Paar ja/nein" und mindestens ein Dienstgrad; bei *Buch* der Werktitel; bei *Chronik* die Dienststelle; bei *Akten* Aktenzahl oder Nummer; bei *Fotos/Karten* Farbe/SW; bei *Fahrzeug* und *Sonstiges* eine Beschreibung.
- **`hinweise`** — empfohlen, aber nicht blockierend: kein Titelbild, keine Bewertung.

**`v_exponat_konsistenz`** deckt 12 Prüfzweige ab. Jede Zeile nennt `exponat_id`, `objektnummer`, `pruefung` und einen konkreten `befund`:

| # | Prüfung | fängt ab |
|---|---|---|
| 1 | `zuordnung_passt_nicht_zum_detailtyp` | Klassifikation widerspricht sich |
| 2 | `raum_gehoert_nicht_zum_standort` | Kaskade gebrochen |
| 3 | `ablage_gehoert_nicht_zum_raum` | Kaskade gebrochen |
| 4 | `standortkaskade_unvollstaendig` | Raum ohne Standort, Ablage ohne Raum |
| 5 | `detailzeile_fehlt` | abgeschlossen ohne Detaildaten — nur wenn der Detailtyp eine Tabelle hat |
| 6 | `detailzeile_in_falscher_tabelle` | falsche Zieltabelle, oder Detailzeile bei einem Detailtyp, der keine kennt |
| 7 | `mehrere_detailzeilen` | ein Exponat hat Zeilen in mehreren Detailtabellen |
| 8 | `uniformart_passt_nicht_zum_detailtyp` | Tellerkappe an einem Uniformrock |
| 9 | `taschenart_ohne_auswahl_taschen` | Unterart ohne Oberart |
| 10 | `material_ohne_funktionsabzeichen` | Metall/Stoff an einem Orden |
| 11 | `dienstgrad_passt_nicht_zur_verwendungsgruppe` | General bei Verwendungsgruppe Mannschaft |
| 12 | `referenzierter_katalogwert_inaktiv` | Pflegehinweis, kein Fehler |

Die früheren Zweige `freitext_ohne_erlaubnis` und `sonstiges_ohne_freitext` sind mit den Freitext-Ventilen entfallen (Kap. 2.4).

Prüfzweige 5–7 sind die technische Absicherung der CTI-Invariante „höchstens eine Detailzeile je Exponat, und zwar die richtige". Die Fremdschlüssel allein garantieren nur *höchstens eine je Tabelle* — die Datenbank würde einem Exponat gleichzeitig eine Zeile in `exponat_uniform` und `exponat_akte` erlauben. Eine harte Durchsetzung bräuchte Trigger auf allen 11 Detailtabellen; gewählt wurde stattdessen: **eine zentrale Schreibschnittstelle** im Backend (kein direkter Detailtabellen-Zugriff aus Controllern) plus diese Views als Netz darunter.

Ein CHECK-Constraint der Form „wenn `erfassungs_status = 'abgeschlossen'`, dann ist `bezeichnung` nicht NULL" wäre zeilenlokal formulierbar und damit technisch möglich. Er wurde **bewusst nicht** gesetzt: Die Pflichtfelder unterscheiden sich je Detailtyp, und ein DB-Fehler beim Speichern liefert dem Erfasser keine brauchbare Rückmeldung. Stufe 1 kann sagen, *welche* Felder fehlen.

### 8.3 Optimistische Sperre

`exponat.version` startet bei 1. Jedes Update lautet:

```sql
UPDATE exponat
   SET ..., version = version + 1, updated_by = :benutzer
 WHERE id = :id AND version = :gelesene_version;
```

Betroffene Zeilen = 0 bedeutet: Ein anderer Erfasser war schneller. Die API antwortet mit HTTP 409 und der aktuellen Fassung, das Frontend zeigt einen Konflikt-Dialog.

---

## 9. Beilagen: Ablage, Namenskonvention, Deployment

**Keine BLOBs.** Dateien liegen im Bind-Mount, die Datenbank speichert nur den relativen Pfad.

### Der physische Pfad hängt an `exponat.id`, nicht an der Objektnummer

Die Leitplanke schlug eine Namenskonvention „basierend auf der Objektnummer" vor. Davon weicht der Entwurf **bewusst ab**, und zwar aus einem harten technischen Grund:

> **Eine Datenbanktransaktion kann keine Dateisystem-, FTP- oder WebDAV-Operation zurückrollen.** Leitet man den Pfad aus der Objektnummer ab, erzwingt jede Korrektur der Nummer eine Umbenennung von Ordner und Dateien. Bricht der Prozess zwischen Dateioperation und `COMMIT` ab, reißt die Verbindung zum WebDAV-Ziel mittendrin ab oder schlägt der Commit nach erfolgreichem Verschieben fehl, laufen Datenbank und Dateisystem auseinander — und niemand merkt es, bis ein Bild fehlt.

Deshalb: Der Pfad wird aus einem **unveränderlichen** Schlüssel gebildet.

```
uploads/beilagen/<id div 1000, 3-stellig>/<exponat_id, 6-stellig>/<uuid>.<ext>

uploads/beilagen/000/000001/9f1c4a2e-7b03-4d51-9e88-3c6f0a5b21d4.jpg
uploads/beilagen/000/000742/1a7d9e30-55c1-4f2a-8b60-e4d2c7913f8a.pdf
uploads/beilagen/002/002105/c3b81f47-9a26-40de-bd15-7e0398a4c6b2.jpg
```

| Element | Begründung |
|---|---|
| **Bucket `id div 1000`** | Hält die Verzeichnisse klein. Bei 500 Zugängen pro Jahr entsteht alle zwei Jahre ein neuer Bucket mit maximal 1.000 Unterordnern. FTP-Clients und der WebDAV-Sync werden bei einigen tausend Einträgen pro Verzeichnis spürbar langsam. |
| **`exponat_id` statt Objektnummer** | Die ID ändert sich nie. **Eine korrigierte Objektnummer löst damit null Dateioperationen aus** — das gesamte Fehlerbild oben entfällt ersatzlos. |
| **UUID statt sprechendem Namen** | Kein Umlaut-, Leerzeichen- oder Längenproblem beim FTP-Transfer, keine Kollision, keine Wiederverwendung nach dem Löschen. |
| **`originalname` in der DB** | Der Download liefert den sprechenden Namen per `Content-Disposition: attachment; filename="EXP-2026-0001_Vorderansicht.jpg"`, aus der *aktuellen* Objektnummer zur Laufzeit gebildet. Der Anwender sieht nie eine UUID. |

Für den Export („alle Bilder eines Exponats als ZIP") erzeugt das Backend die sprechenden Namen ebenfalls zur Laufzeit. Menschenlesbarkeit entsteht dort, wo Menschen hinschauen — nicht auf der Platte.

### Wo trotzdem kompensiert werden muss

Zwei Operationen bleiben nicht-transaktional und brauchen ein explizites Verfahren:

**1 · Upload.** Reihenfolge: Datei unter einem temporären Namen schreiben → `fsync` → DB-Insert → atomares `rename` auf den Zielnamen. Bricht es vor dem Insert ab, bleibt eine temporäre Datei ohne DB-Eintrag zurück; der Aufräumjob löscht `*.tmp` älter als 24 Stunden. Bricht es nach dem Insert ab, greift Punkt 3.

**2 · Löschen.** `deleted_at` setzt den Eintrag still, die Datei bleibt zunächst liegen. Ein Aufräumjob entfernt sie erst nach 30 Tagen und nur, wenn der DB-Eintrag weiterhin soft-gelöscht ist. Damit ist ein Fehlklick reversibel, und ein abgebrochener Löschvorgang hinterlässt keinen Schaden — die Datenbank ist immer die Wahrheit.

**3 · Reparaturjob (`beilagen:pruefen`).** Ein idempotentes Wartungsskript gleicht beide Richtungen ab und ist beliebig oft wiederholbar:

| Befund | Aktion |
|---|---|
| DB-Eintrag, Datei fehlt | Report, Eintrag als `fehlend` markieren — nie automatisch löschen |
| Datei ohne DB-Eintrag | über `pruefsumme` einem Eintrag zuordnen; sonst nach `uploads/.verwaist/` verschieben |
| Prüfsumme weicht ab | Report — Datei wurde außerhalb der Anwendung verändert |
| Temporärdatei älter 24 h | löschen |

`pruefsumme` (SHA-256, beim Upload berechnet) ist der Anker dafür und erkennt zusätzlich Duplikate schon beim Upload.

**4 · Operationsjournal.** Jede Dateioperation wird vor ihrer Ausführung mit Absicht, Quelle und Ziel protokolliert (Datei-Log genügt, keine Tabelle). Nach einem Absturz beantwortet das Journal die Frage, was gerade lief — sonst ist der Zustand nach einem halb abgeschlossenen WebDAV-Sync nicht rekonstruierbar. Lokale Storage-Verzeichnisse und das Journal bleiben auch dann gemeinsam schreibbar, wenn der Reparaturjob als CLI-Benutzer und der Upload als Webserver-Benutzer laufen.

### Deployment nach World4You

Der Bind-Mount ist **nicht** Teil des `dist/`-Pakets. Code und Uploads werden getrennt übertragen: `dist/` per FTP komplett ersetzt, `uploads/` ausschließlich **additiv** per WebDAV synchronisiert — der Sync darf niemals löschen (kein `--delete`), sonst entfernt ein unvollständiger lokaler Stand produktive Bilder. Löschungen laufen ausschließlich über den Aufräumjob auf dem Zielsystem. Der Pfad zum Upload-Verzeichnis gehört in die Konfiguration, nicht in den Code.

---

## 10. Suche, Indizes und Auswertungen

### 10.1 Indizes

Auf `exponat`:

| Index | Zweck |
|---|---|
| `uq_exponat_objektnummer` | Eindeutigkeit, direkter Zugriff über die Nummer |
| `idx_exponat_zuordnung`, `idx_exponat_detailtyp` | Filter nach Gruppe und Detailtyp |
| `idx_exponat_standort (standort_id, raum_id, ablage_id)` | Standortfilter über alle drei Ebenen mit einem Index |
| `idx_exponat_zustand`, `idx_exponat_herkunft`, `idx_exponat_verfuegbar` | Filterspalten der Listenansicht |
| `idx_exponat_liste (deleted_at, erfassungs_status, zuordnung_id)` | Standardabfrage der Trefferliste |
| `idx_exponat_geaendert (updated_at)` | „zuletzt bearbeitet", Serienerfassung |
| `ft_exponat_suche` | FULLTEXT über `bezeichnung`, `modell`, `besonderheit`, `anmerkung` |

Jede m:n-Tabelle hat zusätzlich zum zusammengesetzten PK einen Index auf der Katalogspalte, damit auch die Gegenrichtung („alle Exponate der Epoche 1970er") indiziert ist.

### 10.2 Volltextsuche — mit einer Einschränkung, die man kennen muss

```sql
SELECT e.id, e.objektnummer, e.bezeichnung
FROM exponat e
WHERE MATCH(e.bezeichnung, e.modell, e.besonderheit, e.anmerkung)
      AGAINST ('dienstmantel*' IN BOOLEAN MODE)
  AND e.deleted_at IS NULL;
```

Zwei Punkte:

1. **`innodb_ft_min_token_size = 3`** (Standard). Kürzere Suchbegriffe werden nicht indiziert. Für dieses Fachgebiet unkritisch, sollte aber bekannt sein.
2. **Deutsche Komposita.** FULLTEXT indiziert ganze Wörter. „Dienstmantel" findet man nicht mit „Mantel". Die Empfehlung lautet, im Backend die Volltextsuche mit einem `LIKE '%…%'`-Fallback zu kombinieren: erst FULLTEXT (schnell, gut rankbar), bei zu wenigen Treffern zusätzlich LIKE. Bei 2.000 bis 5.000 Datensätzen ist der Fallback-Scan unproblematisch. Ein eigener Trigram-Index ist bei dieser Größenordnung nicht gerechtfertigt.

### 10.3 Aktueller Wert und Summenbildung

Die Regel für „aktuell" muss eindeutig sein — `MAX(bewertungsjahr)` allein ist es nicht, sobald zwei Schätzer im selben Jahr bewerten. Deshalb der Tie-Breaker über Erfassungszeitpunkt und `id`:

```sql
CREATE VIEW v_exponat_aktueller_wert AS
SELECT w.*
FROM exponat_wert_historie w
WHERE w.id = (
  SELECT w2.id FROM exponat_wert_historie w2
  WHERE w2.exponat_id = w.exponat_id
  ORDER BY w2.bewertungsjahr DESC, w2.created_at DESC, w2.id DESC
  LIMIT 1
);
```

Versicherungssumme je Standort:

```sql
SELECT s.bezeichnung AS standort,
       COUNT(*)              AS anzahl_exponate,
       SUM(w.betrag_eur)     AS versicherungswert_eur
FROM exponat e
JOIN v_exponat_aktueller_wert w ON w.exponat_id = e.id
LEFT JOIN katalog_standort s    ON s.id = e.standort_id
WHERE e.deleted_at IS NULL
  AND e.ist_versichert = 1
GROUP BY s.id, s.bezeichnung
ORDER BY versicherungswert_eur DESC;
```

Alle Beträge in Euro (`betrag_eur`). Historische Fremdwährungen gehören in `exponat_wert_historie.anmerkung` und fließen nicht in die Summe ein.

---

## 11. Erfassungs-Wizard und REST-Endpunkte

> **Hinweis zu diesem Kapitel.** Die folgenden Endpunktskizzen sind der
> ursprüngliche Planungsstand. Gebaut wurde eine schlankere Variante ohne
> separate `/detail`- und `/abschluss`-Routen — Detaildaten und der
> Statuswechsel laufen über dasselbe `PATCH`/`PUT /exponate/{id}` wie die
> Grunddaten, siehe Arbeitspaket B1/B3 in Kap. 16.7. Die verbindliche
> Endpunktreferenz ist [`src/docs/api/api.md`](../api/api.md); Zellen unten,
> die davon abweichen, sind als „geplant, nicht so gebaut" markiert.

### 11.1 Maskenaufbau

| Schritt | Maske | Was passiert |
|---|---|---|
| **1 · Zuordnung** | Zwei Dropdowns: Zuordnung (8 Werte) → Detailtyp (gefiltert). Hat eine Zuordnung nur einen Detailtyp (Bewaffnung, Inventar, Fahrzeuge, Sonstiges), wird er automatisch gesetzt und das zweite Dropdown ausgeblendet. | `POST /exponate` legt den Entwurf an und vergibt die Objektnummer |
| **2 · Detaildaten** | Die zum Detailtyp gehörende Maske, über `katalog_detailtyp.code` ausgewählt | *geplant, nicht so gebaut:* ~~`PUT /exponate/{id}/detail`~~ — tatsächlich schreibt `PATCH/PUT /exponate/{id}` mit dem Feld `detail` in genau eine Detailtabelle, zusammen mit den Grunddaten |
| **3 · Grunddaten** | Bezeichnung, Epoche (Mehrfach), Standort-Kaskade, Herkunft, Zustand + Mängel, Wert, Versicherung, Besonderheit. Vorbelegt aus dem zuletzt gespeicherten Datensatz desselben Erfassers. | `PATCH/PUT /exponate/{id}` mit gelesener `version` |
| **4 · Beilagen** | Dropzone für Fotos und PDFs, Titelbild markieren, sortieren | `POST /exponate/{id}/beilagen` |
| **5 · Abschluss** | Prüfung, dann Status `abgeschlossen`. Bei Lücken: Feldliste statt Fehlermeldung. | *geplant, nicht so gebaut:* ~~`POST /exponate/{id}/abschluss`~~ — tatsächlich `PATCH/PUT /exponate/{id}` mit `erfassungs_status: "abgeschlossen"` im selben Aufruf wie Schritt 3 |

**Serienerfassung:** `POST /exponate/{id}/duplizieren` kopiert Zuordnung, Detailtyp, Standort, Herkunft und Epochen in einen neuen Entwurf mit frischer Objektnummer — Detailfelder bleiben leer. Für zwölf gleichartige Tellerkappen aus derselben Schenkung ist das der Unterschied zwischen zwölf und zwei Minuten Arbeit.

**Defaults:** Die zuletzt verwendeten Werte für Standort, Herkunft und Epoche werden je Benutzer in der Session gehalten und im Formular vorbelegt. Kein Feld in der Datenbank nötig.

### 11.2 REST-Endpunkte für die abhängigen Dropdowns

Alle Katalog-Endpunkte liefern nur `aktiv = 1 AND deleted_at IS NULL`, sortiert nach `sortierung, bezeichnung`. Jedes Dropdown bekommt zusätzlich die Aktion „Wert fehlt – anlegen“, die in die Katalogverwaltung führt und danach in die Erfassung zurückkehrt. Das ist der Ersatz für die gestrichenen Freitext-Ventile.

```
GET /api/v1/kataloge/zuordnungen
GET /api/v1/kataloge/zuordnungen/{id}/detailtypen      -> id, code, bezeichnung, sortierung
                                                          NIE detail_tabelle (siehe Kap. 12.3)

GET /api/v1/kataloge/standorte
GET /api/v1/kataloge/standorte/{id}/raeume
GET /api/v1/kataloge/raeume/{id}/ablagen

GET /api/v1/kataloge/epochen                            -> geschachtelt (parent/children)
GET /api/v1/kataloge/verwendungsgruppen
GET /api/v1/kataloge/verwendungsgruppen/{id}/dienstgrade
GET /api/v1/kataloge/uniformarten?detailtyp_id={id}

GET /api/v1/kataloge/{name}    -> generisch fuer die flachen Kataloge
                                  (herkunftsarten, zustaende, zustandsanmerkungen,
                                   schaetzer, verfuegbarkeiten, abzeichenarten,
                                   abzeichenmaterialien, abzeichentraeger,
                                   ausruestungsarten, taschenarten, waffenarten,
                                   inventararten, sachzuordnungen, dienststellen,
                                   darstellungen, datentraegerarten)
```

Empfehlung für TanStack Query: alle Katalog-Queries mit `staleTime: Infinity` und einer gemeinsamen Invalidierung nach Katalogpflege. Kataloge ändern sich selten. *Geplant, nicht so gebaut:* Ein hier ursprünglich vorgesehener Bulk-Endpunkt `GET /api/v1/kataloge/bootstrap` existiert nicht — die Oberfläche lädt die Filterwerte über die einzelnen Katalogendpunkte oben (Kap. 16.7, Arbeitspaket B5), was sich in der Praxis als ausreichend erwiesen hat.

### 11.3 Durchgespieltes Beispiel

> *„Dienstgradabzeichen Kragen, Bezirksinspektor, Paar, 1970er, Depot Bregenz, Schenkung"*

**Klicks und Eingaben — insgesamt 11 Interaktionen, keine einzige Freitexteingabe außer der Bezeichnung:**

| Schritt | Aktion |
|---|---|
| 1 | „Neues Exponat" |
| 2 | Zuordnung → *Uniformierung* |
| 3 | Detailtyp → *Dienstgradabzeichen* |
| 4 | Träger → *Kragen* |
| 5 | Paar → *ja* (Feld „Seite" bleibt ausgeblendet) |
| 6 | Dienstgrad → *BezInsp* (Liste gefiltert über Verwendungsgruppe *Dienstführung*) |
| 7 | Verwendungsgruppe → *Dienstführung* |
| 8 | Bezeichnung → *„Dienstgradabzeichen Kragen BezInsp"* |
| 9 | Epoche → *1945–2005 › 1970er Jahre* |
| 10 | Standort → *Bregenz LPD* › Raum *Depot* › Ablage *Kasten/Vitrine*, Fach *„3"* |
| 11 | Herkunft → *Schenkung* · „Speichern & Abschließen" |

**Die dahinterliegenden Statements:**

```sql
START TRANSACTION;

-- Schritt 1-3: Entwurf anlegen, Nummer ziehen
SELECT praefix, letzter_wert, stellen FROM nummernkreis
 WHERE kreis = 'objekt-2026' FOR UPDATE;
UPDATE nummernkreis SET letzter_wert = letzter_wert + 1 WHERE kreis = 'objekt-2026';

INSERT INTO exponat (objektnummer, zuordnung_id, detailtyp_id, created_by)
SELECT 'EXP-2026-0001', d.zuordnung_id, d.id, 1
  FROM katalog_detailtyp d WHERE d.code = 'dt_dienstgradabzeichen';
SET @exponat = LAST_INSERT_ID();
COMMIT;

-- Schritt 4-5: Detaildaten (genau eine Detailtabelle)
INSERT INTO exponat_dienstgradabzeichen (exponat_id, traeger_id, ist_paar, seite)
SELECT @exponat, t.id, 1, NULL
  FROM katalog_abzeichentraeger t WHERE t.code = 'tr_kragen';

-- Schritt 6: dargestellter Dienstgrad (Mehrfachnennung moeglich)
INSERT INTO exponat_dienstgrad (exponat_id, dienstgrad_id)
SELECT @exponat, d.id FROM katalog_dienstgrad d WHERE d.code = 'dg_bezinsp';

-- Schritt 7: Verwendungsgruppe
INSERT INTO exponat_verwendungsgruppe (exponat_id, verwendungsgruppe_id)
SELECT @exponat, g.id FROM katalog_verwendungsgruppe g WHERE g.code = 'vg_dienstfuehrung';

-- Schritt 9: Epoche
INSERT INTO exponat_epoche (exponat_id, epoche_id)
SELECT @exponat, e.id FROM katalog_epoche e WHERE e.code = 'ep_1970er';

-- Schritt 8, 10, 11: Grunddaten
UPDATE exponat e
   SET e.bezeichnung    = 'Dienstgradabzeichen Kragen BezInsp',
       e.standort_id    = (SELECT id FROM katalog_standort WHERE code = 'st_bregenz'),
       e.raum_id        = (SELECT id FROM katalog_raum     WHERE code = 'st_bregenz__depot'),
       e.ablage_id      = (SELECT id FROM katalog_ablage   WHERE code = 'st_bregenz__depot__kasten'),
       e.ablage_fach    = '3',
       e.verfuegbarkeit_id = (SELECT id FROM katalog_verfuegbarkeit WHERE code = 'vf_bestand'),
       e.herkunftsart_id   = (SELECT id FROM katalog_herkunftsart   WHERE code = 'hk_schenkung'),
       e.erfassungs_status = 'abgeschlossen',
       e.version           = e.version + 1,
       e.updated_by        = 1
 WHERE e.id = @exponat AND e.version = 1;

INSERT INTO exponat_aenderung (exponat_id, benutzer_id, aktion)
VALUES (@exponat, 1, 'abschluss');
```

Sieben INSERTs und ein UPDATE über acht Tabellen — für den Erfasser elf Klicks.

---

## 12. Erweiterbarkeit

Bei CTI bedeutet eine neue Objektart grundsätzlich eine neue Tabelle. Der Ablauf ist deshalb bewusst zweistufig, damit der Museumsleiter nicht auf einen Entwicklungstermin warten muss.

### 12.1 Stufe 1 — sofort, ohne Schemaänderung

Der Museumsleiter legt in der Katalogverwaltung einen neuen Detailtyp an, z. B. „Musikinstrument" unter der Zuordnung *Inventar*, und lässt `detail_tabelle` leer.

```sql
INSERT INTO katalog_detailtyp (zuordnung_id, code, bezeichnung, detail_tabelle, sortierung)
SELECT id, 'dt_musikinstrument', 'Musikinstrument', NULL, 40
  FROM katalog_zuordnung WHERE code = 'inventar';
```

Weil `detail_tabelle` NULL ist, entsteht keine Detailzeile. Die Erfassung läuft über die Grunddaten — inklusive `modell`, `besonderheit` und `anmerkung`, die an `exponat` liegen. Die Objekte sind ab sofort vollständig durchsuchbar und auswertbar; es fehlen nur strukturierte Fachfelder. Genau so arbeiten auch die drei Detailtypen Fahrzeug, Sonstiges und Sonstiges (Papier/Daten) dauerhaft.

### 12.2 Stufe 2 — später, wenn Detailfelder gebraucht werden

1. **Migration schreiben** (`src/database/v2/migrations/2027_01_musikinstrument.sql`):
   ```sql
   CREATE TABLE exponat_musikinstrument (
     exponat_id  BIGINT UNSIGNED PRIMARY KEY,
     holzart     VARCHAR(150) NULL,
     stimmung    VARCHAR(100) NULL,
     modell      VARCHAR(255) NULL,
     anmerkung   TEXT NULL,
     CONSTRAINT fk_dt_mus_exponat FOREIGN KEY (exponat_id)
       REFERENCES exponat(id) ON DELETE CASCADE
   ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
   ```
2. **Detailzeilen anlegen** — die Bestandsobjekte bekommen ihre zunächst leere Detailzeile; ihre bisherigen Angaben in `modell` und `anmerkung` bleiben unangetastet an `exponat`:
   ```sql
   INSERT INTO exponat_musikinstrument (exponat_id)
   SELECT e.id FROM exponat e
     JOIN katalog_detailtyp d ON d.id = e.detailtyp_id
    WHERE d.code = 'dt_musikinstrument';
   ```
3. **Katalog umschalten:**
   ```sql
   UPDATE katalog_detailtyp
      SET detail_tabelle = 'exponat_musikinstrument'
    WHERE code = 'dt_musikinstrument';
   ```
4. **Backend/Frontend:** Eintrag in der Allowlist (12.3) ergänzen, `MusikinstrumentForm.tsx` anlegen.

`exponat` bleibt in beiden Stufen unangetastet — kein `ALTER TABLE` auf der wachsenden Haupttabelle, keine Sperre auf den Bestandsdaten.

### 12.3 `detail_tabelle` darf niemals SQL steuern

`katalog_detailtyp.detail_tabelle` enthält einen **Tabellennamen in einer durch Fachanwender pflegbaren Tabelle**. Tabellenbezeichner lassen sich in SQL nicht als Parameter binden — sie müssten in den Statement-Text interpoliert werden. Damit wären zwei Dinge möglich, die beide inakzeptabel sind: SQL-Injection über einen Katalogeintrag, und ein stiller Totalausfall des Detailformulars durch einen Tippfehler in der Katalogpflege.

**Regel:** Der Wert wird nie interpoliert und nie an das Frontend ausgeliefert. Die Abbildung Detailtyp → Tabelle liegt als **fest einkompilierte Allowlist** im Backend — schlanker als ursprünglich skizziert: keine DTO-Klassen je Detailtyp, nur die Tabellennamen, `NULL` für die drei tabellenlosen Typen:

```php
// src/api/src/Detailtypen.php — einzige Quelle der Wahrheit fuer den Tabellenzugriff
final class Detailtypen
{
    /** @var array<string, string|null> */
    private const TABELLEN = [
        'dt_abzeichen'           => 'exponat_abzeichen',
        'dt_uniform'             => 'exponat_uniform',
        'dt_kopfbedeckung'       => 'exponat_uniform',
        'dt_dienstgradabzeichen' => 'exponat_dienstgradabzeichen',
        'dt_fahrzeug'            => null,
        // ... alle 18 Detailtypen, 3 davon NULL
    ];

    public static function istBekannt(string $code): bool
    {
        return array_key_exists($code, self::TABELLEN);
    }

    public static function tabelle(string $code): ?string
    {
        if (!self::istBekannt($code)) {
            throw new UnbekannterDetailtypException($code);   // niemals Fallback auf DB-Wert
        }
        return self::TABELLEN[$code];
    }
}
```

Das Frontend erhält ausschließlich `katalog_detailtyp.code` (`dt_buch`) und wählt darüber die Formularkomponente — ein stabiler fachlicher Schlüssel, kein Datenbankinterna.

Die Spalte `detail_tabelle` bleibt trotzdem im Schema. Sie dient zwei Zwecken, die beide **lesend** sind: der Dokumentation im DDL und dem Abgleich in `v_exponat_konsistenz` (Prüfzweige 5 und 6), wo sie als Wert verglichen, nie als Bezeichner ausgeführt wird.

### 12.4 Kontrolliert und wiederholbar

- Migrationen liegen nummeriert unter `src/database/v2/migrations/` und werden nur vorwärts angewendet.
- Der Produktions-Build übernimmt DDL, Seed, Verifikation und Migrationen geschlossen nach `dist/database/v2/`. Neuinstallationen tragen bereits im DDL enthaltene Migrationen in `schema_migration` ein. Vor und nach einem World4You-Deployment prüft der CLI-Status die tatsächlichen Spalten, Indizes und Tabellen sowie das Journal; ein unvollständiges Schema beendet den Deploymentlauf vor dem Anwendungsupload.
- Ein Integrationstest verifiziert bei jedem Build, dass **Allowlist und Katalog deckungsgleich** sind: Jeder aktive Detailtyp hat einen Allowlist-Eintrag, jeder Allowlist-Eintrag benennt eine existierende Tabelle mit `exponat_id` und FK auf `exponat`, und `detail_tabelle` stimmt mit der Allowlist überein. Weicht etwas ab, schlägt der Build fehl — nicht erst der Erfasser.
- Eine neue **Zuordnung** (nicht nur Detailtyp) funktioniert genauso: Zeile in `katalog_zuordnung`, mindestens ein Detailtyp darunter, fertig.

---

## 13. Mapping-Tabelle Excel → Datenbank

Vollständige Ableitung aus `Projekt hist. Erfassungsunterlagen.xlsx`, Blatt 1. Zellbezüge beziehen sich auf das Original.

### Kopf und Beilagen

| Zelle | Begriff im Sheet | Ziel |
|---|---|---|
| A7 | „Verknüpfung mit beilagen: Bild-Dateien, PDF, etc." | `exponat_beilage` (Kap. 9) |
| A12–B13 | Objekt · Nummer · Freitext | `exponat.objektnummer` (UNIQUE, Format `EXP-JJJJ-NNNN`) |
| — | *(nicht im Sheet)* Bezeichnung | `exponat.bezeichnung` — **Ergänzung**, siehe Annahme A1. Ohne sie zeigt die Trefferliste nur Nummern. |

### Grunddaten

| Zelle | Begriff im Sheet | Ziel |
|---|---|---|
| A15, B15 | Epoche 1848–1918 | `katalog_epoche.ep_1848_1918` |
| C15 | Untergliederung bis 1899 / ab 1899, mehrfach | `katalog_epoche.ep_bis_1899`, `ep_ab_1899` (parent) · `exponat_epoche` (m:n) |
| B16, C16 | 1918–1938 · 1. Republik / Ständestaat | `ep_1918_1938` + Kinder `ep_1_republik`, `ep_staendestaat` |
| B17 | 1938–1945 | `ep_1938_1945` |
| B18, C18 | 1945–2005 · 1945–49 / Jahrzehnte, mehrfach | `ep_1945_2005` + 7 Kinder (`ep_1945_1949` … `ep_2000_2005`) |
| A21–B28 | Zuordnung, 8 Werte | `katalog_zuordnung` (`ehre_abzeichen` … `sonstiges`) |
| B27 | „Sonstiges Freitext" | `katalog_zuordnung.sonstiges` als **Restkategorie**, ohne Freitextfeld. Was das Objekt ist, steht in `bezeichnung` und `anmerkung`. |
| A30–B32 | Standort Bregenz LPD / Feldkirch Gisingen / Nenzing PI | `katalog_standort` |
| B33 | Sonstige Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) — Gebäude sind abzählbar |
| E30, G30–G32 | Raum: Archiv · Depot · Ausstellung | `katalog_raum` je Standort → `exponat.raum_id` |
| G35 | Raum: Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) |
| G33, G34 | Raum: Leihgabe · Restauration | **`katalog_verfuegbarkeit`** → `exponat.verfuegbarkeit_id` — bewusst herausgelöst (2.2) |
| H30, I31–I32 | Ablage: Kasten/Vitrine · Regal | `katalog_ablage` je Raum → `exponat.ablage_id` |
| I33 | Ablage: Sonstiges | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) — hätte 16 identische Einträge erzeugt |
| J31–J33 | Fach/Schublade-Nummer, Freitext | `exponat.ablage_fach` |
| A37, B38–B43 | Herkunft: Bestand · Schenkung · Ankauf · Tausch · Leihgabe · Überlassung | `katalog_herkunftsart` → `exponat.herkunftsart_id` |
| B44 | Herkunft: Sonstige | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) |
| D37–D44 | Name, Freitext | `exponat.herkunft_name` |
| E37–E44 | Jahr, Freitext | `exponat.herkunft_jahr` (SMALLINT, CHECK 1800–2200) |
| F37–F44 | Akte, Freitext | `exponat.herkunft_akte` |
| I37, J37–J40 | Zustand I / II / III / IV | `katalog_zustand` → `exponat.zustand_id` |
| L37, M37–M39 | Anmerkung Zustand: Restaurierung · Schimmelbefall · Fehlstücke | `katalog_zustandsanmerkung` |
| M40 | Anmerkung Zustand: Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4). Gerade hier wäre Freitext am schädlichsten: ein von Hand getippter Mangel taucht in keiner Restauratorenliste auf. |
| O37 | „mehrfache Nennung möglich" | `exponat_zustandsanmerkung` als m:n |
| A46, B46 | Wert, € | `exponat_wert_historie.betrag_eur` DECIMAL(12,2) |
| B47, D47–D50 | Jahr: 2023 / 2024 / 2025 / Freitext | `exponat_wert_historie.bewertungsjahr` SMALLINT — kein Katalog nötig, da echte Jahreszahl |
| D46 | „Freitext – Summenbildung?" | zurückgestellt; `v_exponat_aktueller_wert` als Grundlage (Kap. 10.3) |
| G46, G47–G48 | Schätzer: Beyrer · Mesmer | `katalog_schaetzer` → `exponat_wert_historie.schaetzer_id` |
| G49 | Schätzer: Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) — ein dritter Schätzer ist ein Eintrag |
| I46, I47 | Besonderheit, Freitext | `exponat.besonderheit` (FULLTEXT) |
| I49, I50 | Versicherung ja/nein | `exponat.ist_versichert` |
| M51, P51 | Spalten „Modell" und „Anmerkung", Freitext | **`exponat.modell` und `exponat.anmerkung`** — zusammengeführt aus den früher 14 Detailtabellen, damit beide vom FULLTEXT-Index erfasst werden (Kap. 6.3a). Die Spalten N und Q des Sheets steuern jetzt die Maske, nicht das Schema. |

### Detaildaten — Ehre/Abzeichen

| Zelle | Begriff | Ziel |
|---|---|---|
| B52 | Ehre/Abzeichen | Detailtyp `dt_abzeichen` → `exponat_abzeichen` |
| C53–C56 | Orden/Ehrenzeichen · Funktionsabzeichen · Taschenkokarden · Preise/Pokale | `katalog_abzeichenart` |
| C57, E57 | Sonstige, Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) |
| E54 | Auswahl Metall/Stoff (nur Funktionsabzeichen) | `katalog_abzeichenmaterial` → `exponat_abzeichen.material_id` |
| H53–H57 | Etui ja/nein | `exponat_abzeichen.hat_etui` |
| J53–J57 | Urkunde ja/nein | `exponat_abzeichen.hat_urkunde` |

### Detaildaten — Uniformierung

| Zelle | Begriff | Ziel |
|---|---|---|
| E60, E67, E76 | „Untergliederung hier immer: Mannschaft / Dienstführung / Offizier, mehrfach" | `katalog_verwendungsgruppe` + **`exponat_verwendungsgruppe`** (m:n) |
| C61 | Uniform | Detailtyp `dt_uniform` → `exponat_uniform` |
| E61–E64 | Waffen-/Uniformrock · Mantel/Umhang · Blouson/Weste · Hose/Rock | `katalog_uniformart` (detailtyp_id = dt_uniform) |
| E65, G65 | Sonstige, Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) |
| G61–G63 | Rang, Freitext | **`exponat_dienstgrad`** → `katalog_dienstgrad`. Kein Freitextfeld: Sheet F87 nennt für denselben Sachverhalt selbst „oder Auswahl", und ein fehlender Rang wird im Katalog angelegt (Entscheidung Kap. 3.1). |
| C67 | Kopfbedeckung | Detailtyp `dt_kopfbedeckung` → `exponat_uniform` |
| E68–E73 | Tellerkappe · hohe Kappe · Barett · Schiffchen · Mütze · Helm | `katalog_uniformart` (detailtyp_id = dt_kopfbedeckung) |
| E74, F74 | Sonstiges, Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) |
| C76 | Dienstgradabzeichen | Detailtyp `dt_dienstgradabzeichen` → `exponat_dienstgradabzeichen` |
| E77–E80 | Träger: Kragen · Hemd · Mantel · Sonstige | `katalog_abzeichentraeger` → `traeger_id` |
| E81, F81 | Zubehör, Freitext | `katalog_abzeichentraeger.tr_zubehoer` als **regulärer Wert**. Das war im Sheet kein Auffang, sondern eine Präzisierung — die gehört nach `exponat.anmerkung`. |
| H77, I77–I83 | Offizier: Lt · Oblt · Hptm · Mjr · Obstlt · Obst · Gen | `katalog_dienstgrad` + `katalog_dienstgrad_gruppe` (vg_offizier) |
| I84, J84 | Offizier: Sonstige, Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) — Dienstgrade sind historisch abgeschlossen und sollen ausgewertet werden |
| K77, L77–L81 | Dienstführung: GrInsp · BezInsp · AbtInsp · KontrInsp · ChefInsp | `katalog_dienstgrad_gruppe` (vg_dienstfuehrung) |
| L82, M82 | Dienstführung: Sonstige, Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) |
| K86, L86–L89 | Mannschaft: Asp · Insp · RevInsp · **GrInsp** | `katalog_dienstgrad_gruppe` (vg_mannschaft) — GrInsp derselbe Datensatz wie unter Dienstführung |
| L90, M90 | Mannschaft: Sonstige, Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) |
| E86, F86, F87 | Rang: Freitext „oder Auswahl" | **`exponat_dienstgrad`** — ausschließlich die Auswahl |
| E89, F89 | Paar: ja | `exponat_dienstgradabzeichen.ist_paar = 1` |
| F90, G90 | Paar: nein → links/rechts | `ist_paar = 0`, `seite ENUM('links','rechts')`, CHECK: `seite` nur wenn kein Paar |
| C92 | Zubehör | Detailtyp `dt_uniformzubehoer` → `exponat_uniform` |
| E92–E94 | Schuhe · Gürtel · Krawatte/Kragen | `katalog_uniformart` (detailtyp_id = dt_uniformzubehoer) |
| E95, F95 | Sonstiges, Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) |

### Detaildaten — Ausrüstung, Bewaffnung, Inventar, Fahrzeuge, Sonstiges

| Zelle | Begriff | Ziel |
|---|---|---|
| B100 | Ausrüstung | Detailtyp `dt_ausruestung` → `exponat_ausruestung` |
| C101 | Taschen (Auswahl) | `katalog_ausruestungsart.ar_taschen` mit `hat_unterart = 1` |
| E101–E105 | Umhänge- · Rucksack · Koffer · Waffen- · Patronentasche | `katalog_taschenart` → `exponat_ausruestung.taschenart_id` |
| E106, F106 | Sonstiges, Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) |
| C109–C117 | Beleuchtung · Fesselung · Schreibzeug · Kommunikation · Alpindienst · Kriminaldienst · Verkehrsdienst · Sonderverwendung · Schutzausrüstung | `katalog_ausruestungsart` |
| C118, E118 | Sonstiges, Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) |
| G109 | „mehrfache Nennung möglich" | **`exponat_ausruestungsart`** (m:n) |
| E109 | „Vorschlag: alphabetisch ??" | über `sortierung` frei einstellbar; Reihenfolge nach Häufigkeit statt alphabetisch (Kap. 14.2 A) |
| B120, C121–C126 | Bewaffnung: Bajonett · Säbel · Messer · Stock · Gas · Zubehör | `katalog_waffenart` → `exponat_bewaffnung.waffenart_id` |
| C127, D127 | Sonstiges, Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) |
| B129, C130–C132 | Inventar: Möbel · Einrichtung · Schilder/Bilder | `katalog_inventarart` → `exponat_inventar.inventarart_id` |
| C133, D133 | Sonstiges, Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) |
| B135, D136 | Fahrzeuge, Freitext | Detailtyp `dt_fahrzeug` **ohne Detailtabelle** → `exponat.modell`, `exponat.anmerkung` |
| B138, D139 | Sonstiges, Freitext | Detailtyp `dt_sonstiges` **ohne Detailtabelle** → `exponat.anmerkung` |

### Detaildaten — Papier/Daten

| Zelle | Begriff | Ziel |
|---|---|---|
| B153 | Papier/Daten | `katalog_zuordnung.papier_daten` (7 Detailtypen darunter) |
| C153 | Buch | Detailtyp `dt_buch` → `exponat_druckwerk` |
| E153/E154 | Titel, Freitext | `exponat_druckwerk.werktitel` |
| F153/F154 | Autor, Freitext | `.autor` |
| G153/G154 | Erscheinungsjahr, Freitext | `.erscheinungsjahr` SMALLINT, CHECK 1500–2200 |
| I153/I154 | Auflage, Freitext | `.auflage` |
| J153/J154 | Zuordnung (Auswahl) | `katalog_sachzuordnung` → `.sachzuordnung_id` |
| K153–K160 | Recht · Kriminaldienst · Verkehrsdienst · Alpindienst · Sonderverwendung · Unterricht · Geschichte/Politik · Geisteswissenschaft | `katalog_sachzuordnung` |
| K161, L161 | Sonstige, Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) |
| C163 | Chronik | Detailtyp `dt_chronik` → `exponat_chronik` |
| E163/E164, F163–F166 | Dienststelle (Auswahl): GP · BGK · GAK · LGK/Abt. | `katalog_dienststelle` → `.dienststelle_id` |
| F167, G167 | Sonstige, Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) |
| H163/H164 | Band, Freitext | `.band` |
| I163/I164 | Beilagen, Freitext | `exponat_chronik.enthaltene_beilagen` — bewusst **nicht** `beilagen`, das meint hier eingelegte Karten und Fotos IM Band, nicht hochgeladene Dateien |
| J163 | Kopie/Original (Auswahl) | `.ist_original` (1 = Original, 0 = Kopie) |
| C169, E169 | Akten · „Ablage lt. Kanzleiordnung/Aktenplan der Bundesgendarmerie" | Detailtyp `dt_akte` → `exponat_akte.aktenzahl` FK auf `aktenplan` |
| K169, L169 | Nummer, Freitext | `exponat_akte.aktennummer` |
| C171 | Fotos | Detailtyp `dt_foto` → `exponat_bildmedium` |
| E171/E172 | Farbe/SW (Auswahl) | `.ist_farbe` |
| F171/F172, G172–G175 | Epoche: Monarchie · 1918–1938 · 1938–1945 · ab 1945 | **`exponat_epoche`** — auf den gemeinsamen `katalog_epoche` abgebildet (Rückfrage 1) |
| H175, H176 | „Unterteilung in Jahrzehnte? Mehrfachnennung möglich" | durch die Kinder von `ep_1945_2005` abgedeckt; m:n erlaubt Mehrfachnennung |
| J171/J172, K172–K178 | Darstellung: Ausbildung · Einsatz · Feierlichkeit/Repräsentation · Ausrüstung/Bewaffnung · Dienststellen · Porträt · Fuhrpark | `katalog_darstellung` + **`exponat_darstellung`** (m:n) |
| K179, L179 | Sonstiges, Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) — Bildmotive sollen suchbar sein |
| C181 | Karten/Pläne | Detailtyp `dt_karte` → `exponat_bildmedium` |
| E181/E182 | Farbe/SW | `.ist_farbe` |
| F181/F182, G182–G185 | Epoche | `exponat_epoche` |
| C187 | Zeitung/Zeitschrift | Detailtyp `dt_zeitung` → `exponat_druckwerk` |
| E187/E188 | Jahr, Freitext | `.erscheinungsjahr` |
| F187/F188 | Nr./Monat, Freitext | `.ausgabe_nr_monat` |
| G187/G188 | gebunden ja/nein | `.ist_gebunden` |
| H187/H188, I188–I194 | Zuordnung wie Buch | `katalog_sachzuordnung` → `.sachzuordnung_id` |
| I195, J195 | Sonstige, Freitext | **entfällt** — fehlender Wert wird im Katalog angelegt (Kap. 2.4) |
| C197 | Daten/-träger | Detailtyp `dt_datentraeger` → `exponat_datentraeger` |
| E197, E198 | Film · Video | `katalog_datentraegerart` |
| E199 | „EDV ???" | `katalog_datentraegerart`: Diskette, CD/DVD, Festplatte, USB-Stick, Sonstiges (Rückfrage 5) |
| C201, E201 | Sonstiges, Freitext | **Achter Detailtyp** unter Papier/Daten — steht in Spalte C und ist damit ein Geschwister von Buch/Chronik/Akten, kein Unterwert von „Daten/-träger". `katalog_detailtyp.dt_papier_sonstiges` **ohne Detailtabelle** → `exponat.anmerkung` |

**Nicht übernommen:** Die Spalten N und Q des Sheets (durchgehend „ja") sind Vermerke des Museumsleiters, wo Modell- bzw. Anmerkungsfelder vorgesehen sind. Sie sind über die Standardfelder `modell` und `anmerkung` je Detailtabelle abgedeckt und benötigen keine eigene Struktur.

### 13.1 Vollständigkeitsnachweis des Seeds

Der Seed wurde maschinell gegen das Sheet abgeglichen: **157 Auswahlwerte** aus 28 Wertelisten, dazu alle 14 mit „Auswahl" markierten Zellen und alle Boolean-Felder („ja/nein"). Ergebnis: **keine Werteliste fehlt**. Die Abweichungen im Wortlaut sind vollständig und einzeln begründet:

| Sheet | Seed | Grund |
|---|---|---|
| M37 „Restauration erforderlich" | „Restauration erforderlich" | *korrigiert* — der Seed hatte zuvor „Restaurierung", eine unnötige Abweichung |
| E93 „Gütel" | „Gürtel" | **Tippfehler im Sheet**, stillschweigend korrigiert |
| K177 „Porträit" | „Porträt" | **Tippfehler im Sheet**, stillschweigend korrigiert |
| E61 „Waffen- U.Rock" | „Waffen-/Uniformrock" | Abkürzung ausgeschrieben |
| E101 „Umhänget.", E104 „Waffent.", E105 „Patronent." | „Umhängetasche", „Waffentasche", „Patronentasche" | Abkürzungen ausgeschrieben |
| **alle „Sonstiges"/„Sonstige"-Einträge** (43 Stück in 21 Katalogen) | **nicht geseedet** | Grundsatzentscheidung Kap. 2.4: Auswahllisten sind pflegbar, ein fehlender Wert wird angelegt. Ausgenommen die drei Restkategorien in `katalog_zuordnung` und `katalog_detailtyp`. |
| E81 „Zubehör \| Freitext" (Abzeichenträger) | „Zubehör" als regulärer Wert | war im Sheet ein Präzisierungs-, kein Auffangfeld; Präzisierungen gehören nach `exponat.anmerkung` |
| C197 „Daten/-träger" | „Daten/Datenträger" | Schreibweise vereinheitlicht |
| B33 „Sonstige" (Standort) | „Sonstiger Standort" | im Dropdown eindeutiger |
| G30–G35 „Leihgabe", „Restauration" | in `katalog_verfuegbarkeit` | fachlich Vorgangszustände, nicht Räume (Kap. 2.2) |
| G172 „Monarchie" | „1848–1918 (Monarchie)" | Foto- und Grundmasken-Epoche zusammengeführt |
| G175 „ab 1945" | Oberepoche „1945–2005" | **Einzige inhaltliche Unschärfe:** Für ein Foto, das nur „ab 1945" datiert ist, wählt der Erfasser die Oberepoche 1945–2005. Streng genommen schließt das „ab 2006" aus. In der Praxis unkritisch, weil Mehrfachnennung erlaubt ist — bei Bedarf beide Oberepochen wählen. |
| E199 „EDV ???" | Diskette, CD/DVD, Festplatte, USB-Stick | offene Frage des Sheets, per freigegebenem Default aufgelöst |
| D47–D50 „2023 / 2024 / 2025 / Freitext" | **kein Katalog** | `bewertungsjahr` ist SMALLINT. Eine Jahresliste müsste jährlich gepflegt werden und würde jede Bewertung vor 2023 verhindern. Bewusste Auslassung. |

Alle drei Korrekturen (M37, achter Papier-Detailtyp C201, Codepräfix `dtr_`) sind eingearbeitet und gegen MariaDB 12.1 verifiziert.

---

## 14. Fachliche Entscheidungen und verbliebene Empfehlungen

### 14.1 Entschieden (12.08.2026)

Diese Punkte sind mit dem Auftraggeber geklärt und im Schema umgesetzt. Sie stehen hier, weil sie dem Museumsleiter erklärbar bleiben müssen.

| # | Frage | Entscheidung |
|---|---|---|
| 1 | **Braucht ein Exponat einen Namen?** Im Erfassungsblatt steht beim Objekt nur die Nummer — eine Trefferliste aus 2.000 reinen Nummern wäre unbenutzbar. | **Ja.** Kurzes Bezeichnungsfeld, z. B. „Dienstmantel Oberstleutnant 1970". Verpflichtend erst beim Abschließen, nicht beim Zwischenspeichern. |
| 2 | **Sind „Monarchie" bei Fotos und „1848–1918" beim Objekt dasselbe?** | **Ja, zusammengeführt.** Eine Epochenliste für alle Objektarten, zweistufig. Erspart doppelte Pflege und erlaubt die Suche „alles aus der Monarchie" über den ganzen Bestand. |
| 3 | **Sind „Leihgabe" und „Restauration" Räume?** Ein Stück beim Restaurator hat weiterhin seinen Platz im Depot. | **Nein, getrennt geführt.** Der Lagerplatz bleibt, daneben steht der Zustand: im Bestand / verliehen / in Restauration. Nach der Rückkehr genügt eine Umstellung. |
| 4 | **Wie sollen die Objektnummern aussehen?** | **`EXP-2026-0001`** — Kürzel, Jahr, laufende Nummer. Wird beim ersten Speichern vergeben und ist sofort die endgültige, am Objekt anzubringende Nummer. |
| 6 | **Der Aktenplan der Bundesgendarmerie fehlt.** | **Wird nacherfasst.** Bis dahin ein Dummy-Eintrag `0 – Nicht zugeordnet`; die Aktennummer lässt sich schon als Text erfassen. Beim Nacherfassen werden die betroffenen Exponate umgehängt (Kap. 16.6, Paket A9). |
| 9 | **Muss jedes fertige Exponat ein Foto haben?** | **Nein, aber sichtbar machen.** Ein noch nicht fotografiertes Objekt lässt sich abschließen und erscheint in der Prüfliste unter „kein Titelbild". |
| 11 | **Soll „Rang" ein Textfeld bleiben?** Das Blatt sagt bei der Uniform „Rang: Freitext", beim Dienstgradabzeichen „Rang: Freitext **oder Auswahl**". | **Nur noch die Auswahl.** Ränge kommen aus der Dienstgradliste; fehlt einer, wird er dort angelegt. Sonst wäre „Rang" das letzte Feld, in dem dieselbe Angabe an zwei Stellen landet und die Hälfte davon nicht auswertbar ist. |
| 12 | **„Sonstiges" fällt weg.** Im Blatt steht an rund 40 Stellen „Sonstiges: Freitext" — vermutlich, weil beim Notieren nicht bekannt war, dass die Auswahllisten jederzeit erweitert werden können. | **Bestätigt.** Fehlt ein Wert, wird er in der Liste angelegt. Ein Mangel wie „Insektenfraß", den drei Kollegen ins Textfeld tippen, taucht in keiner Auswertung auf; als Listeneintrag sieht der Restaurator alle betroffenen Stücke auf Knopfdruck. Es bleiben: die Gruppe „Sonstiges" als echte Kategorie sowie die Felder *Besonderheit* und *Anmerkung*. |

> **Voraussetzung, die aus Entscheidung 12 folgt:** Die Listenpflege muss von Anfang an in der Oberfläche verfügbar sein. Sie ist bewusst auf Administratoren beschränkt; Erfasser melden fehlende Werte einem Admin. Das ist als Arbeitspaket A7–A9 der ersten Ausbaustufe eingeplant (Kap. 16.6).

### 14.2 Empfehlungen ohne Rückfragebedarf

Diese vier Punkte hat der Entwurf nach Best Practice entschieden. Sie sind umgesetzt und brauchen keine Antwort — es sei denn, das Museum sieht es anders.

**A · Auswahllisten nicht alphabetisch, sondern nach Häufigkeit.**
Im Blatt steht bei der Ausrüstung die Frage „Vorschlag: alphabetisch ??". Jede Liste hat eine frei einstellbare Reihenfolge; was am häufigsten gebraucht wird, steht oben. Das spart bei jeder Erfassung Scrollen und lässt sich jederzeit ändern.

**B · Ein Foto darf mehrere Motive haben.**
„Darstellung" ist eine Mehrfachauswahl — ein Bild kann gleichzeitig „Feierlichkeit" und „Fuhrpark" sein. Falls immer nur ein Hauptmotiv gewünscht ist, wäre eine Einfachauswahl übersichtlicher; bitte kurz rückmelden.

**C · Katalogpflege ist eine Admin-Aufgabe.**
Der ursprüngliche Entwurf sah die Pflege durch alle Erfasser vor. Die Umsetzung folgt bewusst der strengeren Rollenregel aus A7: Nur Admins dürfen Werte anlegen, ändern, stilllegen oder zusammenführen. Damit das Fehlen eines Werts die Erfassung nicht blockiert, muss mindestens eine fachlich verantwortliche Person im Museum die Admin-Rolle besitzen. Gegen Doppelungen wie „Depot" und „Depot 1" wirkt zusätzlich die Zusammenführen-Funktion.

**D · Objektnummern korrigieren nur als Admin.**
Die Nummer wird beim Anlegen vergeben und sollte stehen bleiben — sie klebt am Objekt. Falls doch korrigiert wird: Die Bilder bleiben richtig zugeordnet, ihre Ablage hängt technisch nicht an der Nummer (Kap. 9).

## 15. Abgleich mit dem Prototyp-Schema

Der Prototyp (`src/database/schema.sql`) wurde vor der fachlichen Analyse gebaut und wird vollständig ersetzt. Zur Kontrolle, dass nichts unbemerkt verloren geht:

| Prototyp-Tabelle | Status | Anmerkung |
|---|---|---|
| `exponat` | **ersetzt** | ENUM-Spalten (`objekt_typ`, `epoche`, `zustand`) → Kataloge; `standort`/`raum`/`raum_detail` als Freitext → Standortkaskade; `wert*`-Spalten → `exponat_wert_historie`; neu: `bezeichnung`, `verfuegbarkeit_id`, `version`, `created_by`/`updated_by`, `deleted_at` |
| `kategorie` | **entfällt** | Die freie Kategorie neben dem Objekttyp war eine zweite, unspezifizierte Klassifikation. Ersetzt durch `katalog_zuordnung` + `katalog_detailtyp`. |
| `aktenplan` | **Struktur übernommen, Inhalt nicht** | PK `aktenzahl` beibehalten, Bezug wandert von `exponat` nach `exponat_akte` — dort verortet ihn das Sheet (E169). Die 9 Einträge des Prototyps sind Seed und stehen nicht im Excel-Sheet; der echte Aktenplan kommt vom Museum (Entscheidung 6, Kap. 14.1). |
| `exponat_media` | **geht auf in** `exponat_beilage` | Der `titelbild_key`-Trick des Prototyps wurde übernommen. Neu: `relativer_pfad`, `pruefsumme`, `urheber`, `aufnahmedatum`, `bildunterschrift`, Soft-Delete. |
| `user` | **umbenannt** in `benutzer` | Deutsche Fachbegriffe laut Vorgabe; zusätzlich `anzeigename`, `aktiv`, Soft-Delete. Wird von `exponat.created_by`/`updated_by` referenziert. |
| `exponat_uniform` | **ersetzt** | `mannschaft BOOLEAN` war die falsche Modellierung — laut Sheet ist Mannschaft/Dienstführung/Offizier eine Mehrfachnennung → `exponat_verwendungsgruppe`. `art` als Freitext → `katalog_uniformart`; `rang` als Freitext → `exponat_dienstgrad` (Auswahl statt Tippen). Dienstgradabzeichen bekommt eine eigene Tabelle. |
| `exponat_bewaffnung` | **ersetzt** | `art VARCHAR` → `katalog_waffenart` |
| `exponat_ausruestung` | **ersetzt** | Die sechs Boolean-Spalten (`tasche`, `beleuchtung`, …) waren eine feste Feldliste, die sich ohne `ALTER TABLE` nicht erweitern lässt → `katalog_ausruestungsart` + m:n. Die Taschen-Unterauswahl aus dem Sheet fehlte im Prototyp vollständig. |
| `exponat_fahrzeug` | **entfällt** | Sheet D136 kennt nur Freitext. Modell und Anmerkung liegen an `exponat`, der Detailtyp braucht keine eigene Tabelle. |
| `exponat_inventar` | **ersetzt** | `art VARCHAR` → `katalog_inventarart`; `modell` entfällt (Sheet-Spalte N ist bei Inventar leer) |
| `exponat_abzeichen` | **ersetzt** durch `exponat_abzeichen` (neu) | `art`/`material` als Freitext → Kataloge; `etui`/`urkunde` beibehalten |
| `exponat_sonstiges` | **entfällt** | wie Fahrzeug: `beschreibung` geht in `exponat.anmerkung` auf |

**Im Prototyp gar nicht vorhanden, laut Sheet aber gefordert** — die eigentliche Lücke:

Zustandsanmerkungen (m:n), Verwendungsgruppe (m:n), Epoche als Mehrfachnennung, strukturierte Herkunft (Name/Jahr/Akte), Versicherung, Besonderheit, Wert-Historie, Verfügbarkeit, sämtliche Detailtypen von Papier/Daten (Buch, Chronik, Akten, Fotos, Karten/Pläne, Zeitung, Datenträger), Dienstgradabzeichen mit Träger/Paar/Seite, Kopfbedeckung, Uniformzubehör, Abzeichenmaterial, Optimistische Sperre, Soft-Delete, Änderungshistorie, Volltextsuche.

---

## 16. Umstellungsplan: Anwendung, Umschaltung, Rückfallebene

> **Es findet keine Datenmigration statt.** Vom Auftraggeber bestätigt: Es gibt weder Altdaten noch bestehende Erfassungen zu übernehmen. Die 200 Exponate in der laufenden Datenbank sind synthetische Demodaten (`INV-0001`, „Dienstuniform Sommer 1985" …) aus `src/database/seed.sql` und werden ersatzlos verworfen.
>
> **Das Einzige, was aus dem Excel-Sheet übernommen wird, sind die Auswahllisten** — und das ist bereits erledigt: [`src/database/v2/02_seed.sql`](../../database/v2/02_seed.sql) befüllt alle 26 Katalogtabellen mit den Sheet-Werten (180 Einträge) und ergänzt den später festgelegten Standort `st_frastanz` als 181. Eintrag. Der Abgleich ist maschinell geführt: 157 Auswahlwerte aus 28 Listen, keine Liste fehlt, alle Wortlaut-Abweichungen einzeln begründet (Kap. 13.1).
>
> Der Dokumentname `Data_Migration.md` ist damit historisch. Was tatsächlich ansteht, ist eine **Neuimplementierung der Exponat-Funktionalität** — und die ist der eigentliche Aufwand des Vorhabens.

### 16.1 Was übernommen wird und was nicht

| Gegenstand | Behandlung |
|---|---|
| **Auswahllisten aus dem Excel-Sheet** | Übernommen — vollständig in `02_seed.sql`, siehe Mapping Kap. 13. Einziger Datenbestand, der ins neue System wandert. |
| Exponate, Medien, Kategorien der Prototyp-Datenbank | Ersatzlos verworfen. Reine Demodaten. |
| Benutzerkonten | Ein Bootstrap-Konto `admin` wird mit persönlicher, bestätigter E-Mail-Adresse angelegt. Weitere Konten entstehen ohne Passwort und werden über eine Einladung eingerichtet. Beim produktiven Upgrade blieb der vorhandene Admin-Passwort-Hash erhalten. |
| Aktenplan | Die 9 vorhandenen Einträge (`1000 Allgemeines` … `1800 Historische Dokumente`) sind ebenfalls Seed und **stehen nicht im Excel-Sheet**. Entschieden: Der echte Aktenplan wird **nacherfasst**; `02_seed.sql` trägt bis dahin den Dummy `0 – Nicht zugeordnet`. Akten sind damit sofort erfassbar, die Aktennummer als Text. |
| `uploads/` | Aktuell leer (0 Medien). Nichts zu übertragen. |

Damit entfallen: Transformationsskripte, Feldmapping alt → neu, Datenabnahme, API-Kompatibilitätslayer und jede parallele Betriebsphase. `museum_v2` startet leer und wird ausschließlich über den Seed befüllt.

### 16.2 Betroffener Anwendungscode

Die Umstellung ist kein Schemawechsel mit ein paar Feldumbenennungen. Der Feldschnitt ändert sich fundamental: ENUMs werden zu Katalogen, Freitextspalten zu Fremdschlüsseln mit Freitext-Partner, Einzelfelder zu m:n-Beziehungen, ein Wertfeld zu einer Historie.

| Bereich | Umfang | Was zu tun ist |
|---|---|---|
| `src/api/v1/exponate/` (`index.php`, `lib.php`, `listing.php`, `mutations.php`, `print.php`, `print_list.php`) | 6 Dateien | Vollständige Neufassung. Listing braucht die neuen Filter (Zuordnung, Detailtyp, Standortkaskade, Epoche als m:n), Mutations die zentrale Schreibschnittstelle inkl. Detailtabellen-Allowlist und optimistischer Sperre. |
| `src/api/v1/kategorien/` | 1 Endpunkt | Entfällt. Ersetzt durch die Katalog-Endpunkte aus Kap. 11.2 — deutlich mehr Endpunkte als bisher. |
| `src/api/v1/aktenplan/`, `users/`, `auth/`, `admin/` | 4 Endpunkte | Bleiben strukturell, brauchen aber die Umbenennung `user` → `benutzer` und die neuen Systemfelder. |
| `src/api/src/` (`pdo.php`, `auth.php`, `csrf.php`, `storage*.php`, `validation.php`) | 0 Dateien mit Modellbezug | Bleiben weitgehend unverändert — der Infrastrukturteil ist sauber getrennt. `storage/` braucht die neue Pfadkonvention aus Kap. 9. |
| `src/client/src/app/` | 13 Dateien | `types.ts`, `schemas.ts`, `exponatForm.ts`, `ExponatFormFields.tsx`, alle Create/Edit/Detail/Print-Seiten, Filter, Ergebnisliste, Export. Der Wizard aus Kap. 11 ist eine Neuentwicklung, keine Anpassung. |
| Tests | `exponatForm.test.ts`, `exponatConstants.test.ts`, `referenceDataUtils.test.ts` | Neu zu schreiben. Die übrigen Tests (Admin, User, Netzwerk) sind nicht betroffen. |
| `docker-compose.yml` | 1 Datei | `MARIADB_DATABASE` und die Init-Mounts (`schema.sql`, `seed.sql`) auf die neuen Skripte umstellen. |

**Realistische Einschätzung:** Das ist eine Neuimplementierung der Exponat-Funktionalität bei erhaltenem Rahmen (Auth, Storage, Admin, Deployment). Wer die Umstellung als Refactoring plant, plant zu knapp.

### 16.3 Vorgehen

Weil nichts zu übernehmen ist, gibt es keinen Parallelbetrieb und keine Übergangsschicht. Das neue Schema wird neben dem alten aufgebaut, die Anwendung darauf umgestellt, das Altschema am Ende verworfen.

| Phase | Inhalt | Abschlusskriterium |
|---|---|---|
| **0 · Vorbereitung** | Feature-Branch. `museum_v2` per DDL und Seed neben `museum` aufsetzen. | 52 Tabellen, 4 Views, 27 Kataloge befüllt |
| **1 · Backend** | Neue Endpunkte gegen `museum_v2`, alte bleiben bis zum Schluss lauffähig. Zentrale Schreibschnittstelle, Detailtyp-Allowlist, Nummernkreis, Abschluss-Validator. | Integrationstests aus Kap. 17.2 grün, `v_exponat_konsistenz` leer |
| **2 · Frontend** | Wizard, Listenansicht, Detailansicht, Druck gegen die neuen Endpunkte. | Beispielerfassung aus Kap. 11.3 in der Oberfläche durchführbar |
| **3 · Abnahme** | Der Museumsleiter erfasst 20 echte Exponate über alle acht Zuordnungen. | Kein Prüfzweig aus Kap. 17 rot, keine offene Rückfrage aus Kap. 14.2 |
| **4 · Umschaltung** | `.env` auf `museum_v2`, Deployment, alte Endpunkte und Frontend-Seiten entfernen. | Anwendung produktiv |
| **5 · Aufräumen** | `museum` und `src/database/schema.sql` + `seed.sql` löschen. | Nur noch ein Schema im Repository |

Phase 3 ist der eigentliche Prüfstein: Erst die echte Erfassung zeigt, ob die Katalogwerte aus dem Sheet für die Praxis reichen oder ob Werte fehlen. Solche Lücken werden über die Katalogverwaltung ergänzt, nicht über eine Schemaänderung.

### 16.4 Umschaltung

```bash
# 1  Neue Datenbank aufsetzen
docker exec -i museum-archiv-mariadb-1 mariadb -uroot -p"$PW" \
  < src/database/v2/01_ddl.sql
docker exec -i museum-archiv-mariadb-1 mariadb -uroot -p"$PW" \
  < src/database/v2/02_seed.sql

# 2  Abnahmetests aus Kap. 17 gegen museum_v2

# 3  Umschalten: MUSEUM_DB_NAME=museum_v2 in .env
docker compose up -d --force-recreate backend
```

Empfehlung: **Nicht** `museum_v2` in `museum` umbenennen, sondern die Konfiguration auf `museum_v2` zeigen lassen. Das erspart den riskantesten Schritt und macht die Rückkehr zum alten Stand zu einer geänderten Zeile in `.env`, solange das Altschema noch existiert.

**`docker-compose.yml` muss zwingend angepasst werden.** Die Init-Mounts zeigen auf das Altschema:

```yaml
volumes:
  - ./src/database/schema.sql:/docker-entrypoint-initdb.d/01-schema.sql:ro
  - ./src/database/seed.sql:/docker-entrypoint-initdb.d/02-seed.sql:ro
```

Bleiben sie stehen, befüllt ein frisch angelegtes Volume — etwa nach `docker compose down -v` oder auf einem neuen Entwicklerrechner — die Datenbank wieder mit dem alten Modell und den Demodaten. Sie sind auf die neuen Skripte umzustellen, und `MARIADB_DATABASE` auf `museum_v2`.

### 16.5 Sicherung und Rückkehr zum alten Stand

Ein Backup zu Migrationszwecken entfällt — es gibt nichts zu retten. Die Sicherungen dienen nur der Arbeitsfähigkeit während der Umstellung:

| Auslöser | Maßnahme | Dauer |
|---|---|---|
| Fehler im neuen Frontend/Backend nach dem Deployment | `MUSEUM_DB_NAME` zurück auf `museum`, vorheriges `dist/` per FTP zurückspielen | Minuten |
| Schemafehler nach Beginn der echten Erfassung | Vorwärtsmigration unter `src/database/v2/migrations/`, kein Rückbau des DDL. Ab hier existieren echte Erfassungsdaten — DDL und Seed dürfen **nicht mehr** erneut ausgeführt werden, denn beide Skripte beginnen mit `DROP TABLE`. | je nach Fehler |
| Datenverlust nach Produktivstart | Regulärer nächtlicher Dump. Beilagen sind nicht betroffen: Ihre Pfade hängen an `exponat.id`, und der Reparaturjob aus Kap. 9 stellt die Zuordnung über die Prüfsumme wieder her. | Stunde |

**Der entscheidende Zeitpunkt** ist der erste echte Erfassungsdatensatz. Bis dahin ist jeder Neuaufbau folgenlos wiederholbar. Ab dann gilt: nur noch Vorwärtsmigrationen, und ein funktionierendes tägliches Backup ist Voraussetzung für den Produktivbetrieb — nicht Kür. Das Altschema `museum` kann gelöscht werden, sobald die Anwendung eine Woche stabil läuft.

---

### 16.6 Arbeitspakete

Die Phasen aus 16.3 sind die Grobgliederung. Hier die umsetzbare Ebene: 27 Arbeitspakete mit Abhängigkeiten und je einer prüfbaren Fertigstellungsbedingung. Die Schätzungen sind Personentage für eine Person, die den Stack kennt; sie sind Größenordnungen, keine Zusagen.

**Legende:** `→` = setzt voraus. Fett = kritischer Pfad.

#### Ausbaustufe 1 — Fundament (ohne Oberfläche nicht erfassbar)

| # | Paket | → | PT | Fertig, wenn |
|---|---|---|---|---|
| **A1** | **Schema aufsetzen**: `01_ddl.sql` + `02_seed.sql` gegen `museum_v2`, `docker-compose.yml` auf die neuen Skripte und `MARIADB_DATABASE=museum_v2` umstellen | — | 0,5 | Ein frischer Docker-Start führt `03_verify.sql` erfolgreich aus: 52 Tabellen, 4 Views, 181 Katalogwerte |
| **A2** | **Datenzugriffsschicht**: PDO-Wrapper prüfen, Repository-Basis, Transaktionshelfer | A1 | 1 | Integrationstest liest und schreibt gegen `museum_v2` |
| **A3** | **Detailtyp-Allowlist** `Detailtypen.php` mit allen 18 Codes, davon 3 ohne Tabelle | A2 | 0,5 | Build schlägt fehl, wenn Allowlist und `katalog_detailtyp` auseinanderlaufen (Kap. 12.4) |
| **A4** | **Nummernkreis-Service**: `SELECT … FOR UPDATE`, Selbstanlage des Jahreskreises | A2 | 0,5 | 4 parallele Anfragen erzeugen 4 verschiedene Nummern; Test mit gesetztem 1. Januar |
| **A5** | **Auth/Benutzer** auf `benutzer` umstellen (`user` → `benutzer`, `anzeigename`, `aktiv`, Soft-Delete) | A2 | 1 | Login, Rollenprüfung und Benutzerverwaltung grün |
| **A6** | **Katalog-API** — generischer Leseendpunkt plus die kaskadierenden aus Kap. 11.2 | A2 | 1,5 | Alle Endpunkte liefern nur `aktiv=1 AND deleted_at IS NULL`, sortiert |
| **A7** | **Katalogverwaltung API** (schreibend): anlegen, umbenennen, sortieren, stilllegen | A6 | 1,5 | Rollenprüfung greift; Stilllegen bricht keine bestehende Referenz |
| **A8** | **Zusammenführen-Funktion**: Wert A auf B mappen, alle Referenzen umhängen, A stilllegen | A7 | 1,5 | Test: Dublette mit 5 Referenzen wird zusammengeführt, `v_exponat_konsistenz` bleibt leer |
| **A9** | **Katalogverwaltung UI** — Liste, Anlegen, Sortieren, Stilllegen, Zusammenführen | A7, A8 | 3 | Der Museumsleiter legt ohne Hilfe einen neuen Standort samt Räumen an |

> **A7 bis A9 sind der Preis für den Verzicht auf „Sonstiges"** (Kap. 2.4). Ohne sie blockiert jeder fehlende Katalogwert die Erfassung. Sie gehören deshalb in Ausbaustufe 1 und nicht in die Nacharbeit — das ist die wichtigste Aussage dieses Plans.

#### Ausbaustufe 2 — Erfassen

| # | Paket | → | PT | Fertig, wenn |
|---|---|---|---|---|
| **B1** | **Zentrale Schreibschnittstelle** `ExponatService`: einziger Pfad zu `exponat` und den Detailtabellen, inkl. Detailtyp-Wechsel (alte Detailzeile löschen, neue anlegen) | A3, A4 | 2,5 | Kein Controller greift direkt auf eine Detailtabelle zu; Prüfzweige 5–7 bleiben leer |
| **B2** | **Optimistische Sperre** durchgängig: `version` lesen, mitschicken, HTTP 409 bei Konflikt | B1 | 0,5 | Zwei Clients, veraltete Version → 409 mit aktueller Fassung |
| **B3** | **Abschluss-Validator**: dieselben Regeln wie `v_exponat_unvollstaendig`, HTTP 422 mit Feldliste | B1 | 2 | Für alle 18 Detailtypen je ein Fall „unvollständig → 422" und „vollständig → 200" |
| **B4** | **Änderungshistorie** schreiben (`exponat_aenderung`, JSON-Diff) | B1 | 0,5 | Jede Mutation erzeugt genau einen Eintrag mit korrektem `benutzer_id` |
| **B5** | **Wizard Schritt 1–3** (Zuordnung/Detailtyp, Detaildaten, Grunddaten) mit abhängigen Dropdowns | A6, B1 | 5 | Beispielerfassung aus Kap. 11.3 in der Oberfläche in 11 Interaktionen |
| **B6** | **Detailmasken** für die 11 Detailtabellen plus die 3 tabellenlosen Typen | B5 | 4 | Jede Maske zeigt genau die Felder ihres Detailtyps |
| **B7** | **Serienerfassung** `POST /exponate/{id}/duplizieren` plus Vorbelegung aus dem letzten Datensatz | B1, B5 | 1 | Zwölf gleichartige Tellerkappen in unter zwei Minuten |

#### Ausbaustufe 3 — Beilagen

| # | Paket | → | PT | Fertig, wenn |
|---|---|---|---|---|
| **C1** | **Storage-Schicht** auf die id-basierte Pfadkonvention umstellen (Kap. 9), Prüfsumme beim Upload | A2 | 2 | Objektnummer ändern löst nachweislich **keine** Dateioperation aus |
| **C2** | **Upload-/Download-API** inkl. `Content-Disposition` aus der aktuellen Objektnummer | C1 | 1,5 | Nutzer sieht nie eine UUID |
| **C3** | **Beilagen-UI**: Dropzone, Sortieren, Titelbild setzen, Beschriftung | C2, B5 | 2 | Zweites Titelbild wird abgewiesen, soft gelöschtes blockiert nicht |
| **C4** | **Aufräum- und Reparaturjob** `beilagen:pruefen` (Kap. 9) | C1 | 1,5 | Alle vier Befundarten aus der Tabelle in Kap. 9 werden erkannt |

#### Ausbaustufe 4 — Suchen, Auswerten, Betrieb

| # | Paket | → | PT | Fertig, wenn |
|---|---|---|---|---|
| **D1** | **Listenansicht und Filter** (Zuordnung, Detailtyp, Standortkaskade, Epoche, Zustand, Status) | A6, B1 | 3 | Filter laufen über die Indizes aus Kap. 10.1, kein Full Table Scan |
| **D2** | **Volltextsuche** mit `LIKE`-Fallback für Komposita (Kap. 10.2) | D1 | 1 | „Mantel" findet „Dienstmantel" |
| **D3** | **Wert-Historie und Versicherungsreport** über `v_exponat_aktueller_wert` | B1 | 1,5 | Summe je Standort stimmt gegen manuelle Kontrollrechnung |
| **D4** | **Druck- und Exportansichten** neu gegen das neue Modell | D1 | 2 | Einzelblatt und Liste enthalten alle Grunddaten |
| **D5** | **Prüflisten-UI** auf `v_exponat_unvollstaendig` und `v_exponat_konsistenz` | B3 | 1 | Beide Views sind für den Museumsleiter lesbar aufbereitet |
| **D6** | **Nachtlauf**: Konsistenzreport, Backup-Dump, Aufräumjob | C4, D5 | 1 | Ein Lauf erzeugt Report und wiederherstellbaren Dump |
| **D7** | **Altlasten entfernen**: alte Endpunkte, alte Frontend-Seiten, `src/database/*.sql`, Datenbank `museum` | alle | 1 | Nur noch ein Schema im Repository, Tests grün |

**Summe: rund 45 Personentage**, ohne Abnahmeschleifen, Einarbeitung und Deployment-Reibung. Für ein realistisches Kalenderbild sollte man bei einer Person mit Teilzeitverfügbarkeit eher mit drei bis vier Monaten rechnen.

#### Kritischer Pfad

```
A1 → A2 → A3 → B1 → B3 → B5 → B6 → D1 → D7
```

Alles andere lässt sich parallel oder nachgelagert führen. **A9 (Katalogverwaltung UI)** ist zwar nicht auf dem kritischen Pfad, muss aber **vor der ersten echten Erfassung** fertig sein — sonst fehlt der Ersatz für die gestrichenen „Sonstiges"-Ventile.

#### Was zuerst falsch laufen wird

Drei Stellen, an denen Erfahrung sagt, dass es klemmt:

1. **B6 wird unterschätzt.** Elf Detailmasken plus drei tabellenlose Typen sind repetitiv, aber jede hat ihre Eigenheit (gefilterte Uniformarten, Paar/Seite-Logik, Taschen-Unterart). Ein generischer Formulargenerator aus `katalog_detailtyp` klingt verlockend und wird erfahrungsgemäß teurer als 14 handgeschriebene Masken.
2. **A8 (Zusammenführen) wird verschoben** und fehlt dann genau, wenn die ersten Dubletten da sind. Das ist absehbar, weil vier Personen dieselben Werte unabhängig anlegen werden.
3. **C1 wird als „nur Pfade ändern" eingeplant.** Tatsächlich hängen daran Upload, Download, Export, Druck und der WebDAV-Sync.

### 16.7 Umsetzungsstand

**Beginn:** 12. August 2026

| Paket | Status | Umsetzung und Nachweis |
|---|---|---|
| **A1 Schema aufsetzen** | **abgeschlossen** | `docker-compose.yml` verwendet für neue Datenvolumes `museum_v2` sowie `v2/01_ddl.sql`, `v2/02_seed.sql` und anschließend `v2/03_verify.sql`. `.env.example` zeigt ebenfalls auf `museum_v2`. Ein isolierter Neuaufbau mit MariaDB 12.1.2 ergab 52 Tabellen, 4 Views, 181 Katalogwerte, 16 Dienstgrad-Zuordnungen und einen Aktenplan-Platzhalter; der Anwendungsbenutzer konnte anschließend auf das Schema zugreifen. |
| **A2 Datenzugriffsschicht** | **abgeschlossen** | `museum_database_config()` löst Datei- und Umgebungswerte einmalig auf, `museum_create_pdo()` erzeugt strikt konfigurierte Verbindungen und `museum_transaction()` kapselt Commit/Rollback. `MuseumRepository` stellt Verbindung und Transaktionsgrenze für konkrete Repositories bereit. Der Integrationstest liest 18 Detailtypen, schreibt einen Aktenplan-Prüfsatz und weist dessen automatischen Rollback nach. |
| **A3 Detailtyp-Allowlist** | **abgeschlossen** | `Detailtypen.php` enthält alle 18 Codes; drei davon lösen bewusst zu `NULL` auf. Unbekannte Codes schlagen ohne Rückfall auf den Datenbankwert fehl. Der Integrationstest vergleicht die Allowlist mit allen aktiven Katalogzeilen und prüft für die 11 Zieltabelle jeweils Existenz, `exponat_id` und den FK auf `exponat`. |
| **A4 Nummernkreis-Service** | **abgeschlossen** | `NummernkreisService` liest das Jahr ausschließlich über `YEAR(CURDATE())`, legt den Jahreskreis per `INSERT IGNORE` an und sperrt ihn bis zum Commit mit `SELECT ... FOR UPDATE`. Vorübergehende InnoDB-Sperrfehler werden nur wiederholt, wenn der Service selbst die gesamte Transaktion besitzt; fremde Transaktionen bleiben atomar. Vier parallele Testprozesse am simulierten 1. Januar 2099 erhalten eindeutig `EXP-2099-0001` bis `EXP-2099-0004`; der Testkreis wird anschließend entfernt. Backend und Datenbank laufen mit `Europe/Vienna`. |
| **A5 Auth/Benutzer** | **abgeschlossen** | Authentifizierung, Passwortwechsel und Administration verwenden `benutzer`; `email` ist eindeutig und verpflichtend. Neue Konten haben zunächst keinen Passwort-Hash und richten sich über eine siebentägige Einladung ein. Bestätigung und Passwort-Reset verwenden zweckgebundene, einmalige, ausschließlich gehasht gespeicherte Tokens; `auth_version` beendet Sitzungen nach einem Reset. Die Adminoberfläche kann Einladung/Bestätigung per Mail oder als persönlich zu übergebenden Link sowie einen Reset ausschließlich per Mail anstoßen. E-Mail-Änderungen setzen die Bestätigung zurück, Soft-Delete anonymisiert die Adresse. Inaktive oder gelöschte Konten können sich weder anmelden noch eine bestehende Sitzung weiterverwenden. Selbst-Downgrade, Selbst-Deaktivierung und Selbst-Löschung bleiben gesperrt. `api/bin/create-admin.php` bootstrapt das erste Admin-Konto mit Passwort und bestätigter E-Mail aus geschützten Umgebungsvariablen. Repository-, Token-, HTTP- und UI-Tests decken die Abläufe ab. |
| **A6 Katalog-API** | **abgeschlossen** | `KatalogRepository` erlaubt ausschließlich fest definierte Ressourcen und liefert nur aktive, nicht gelöschte Werte sortiert aus. `/api/v1/kataloge` unterstützt flache Kataloge, Zuordnung → Detailtyp, Standort → Raum → Ablage, Verwendungsgruppe → Dienstgrad, Uniformart je Detailtyp und hierarchische Epochen. `detail_tabelle` wird nie ausgeliefert. |
| **A7 Katalogverwaltung API** | **abgeschlossen** | POST/PATCH/DELETE unter `/api/v1/kataloge/{ressource}` sind doppelt durch `museum_require_role(['admin'])` und den Service geschützt. Eine feste Ressourcenliste erlaubt Anlegen, Umbenennen, Sortieren, Reaktivieren und Stilllegen; Codes bleiben nach Anlage unveränderlich. Standort → Raum → Ablage wird nur unter einem aktiven, nicht gelöschten Elternwert angelegt oder reaktiviert; dasselbe gilt für Unterepochen und Uniformarten. Stilllegen setzt nur `aktiv=0`, bestehende Referenzen bleiben erhalten. Strukturkritische `detailtypen` sind wegen der Code-Allowlist nicht generisch schreibbar. |
| **A8 Zusammenführen** | **abgeschlossen** | `POST /api/v1/kataloge/{ressource}/{id}/zusammenfuehren` hängt anhand einer fest codierten Referenzmatrix alle skalaren und m:n-Referenzen in einer Transaktion auf `ziel_id` um und legt die Quelle still. m:n-Dubletten werden per `INSERT IGNORE` kollisionsfrei verdichtet. Räume, Ablagen, Uniformarten und Epochen dürfen nur innerhalb desselben Elternwerts verschmolzen werden. Der Test verschiebt fünf Exponate, prüft eine m:n-Kollision und hinterlässt `v_exponat_konsistenz` leer. |
| **A9 Katalogverwaltung UI** | **abgeschlossen** | Die nur für Admins sichtbare Route `/kataloge` verwaltet alle 24 schreibbaren Ressourcen. Sie zeigt aktive und stillgelegte Werte, unterstützt Anlegen, Umbenennen, Sortieren, Stilllegen, Reaktivieren und Zusammenführen. Hierarchische Neuanlagen bieten ausschließlich aktive Elternwerte an; damit lassen sich insbesondere Standort, Raum und Ablage nacheinander pflegen. Zusammenführungsziele werden clientseitig auf aktive Werte derselben Hierarchieebene begrenzt und serverseitig erneut geprüft. Zwei Frontendtests prüfen Ressourcen-Vollständigkeit und Zielfilter; der Produktionsbuild und der erweiterte PHP-Integrationstest sind grün. |
| **B1 Zentrale Schreibschnittstelle** | **abgeschlossen** | `ExponatService` kapselt transaktionales Anlegen, Aktualisieren und Soft-Delete gegen v2, leitet `zuordnung_id` ausschließlich aus dem aktiven Detailtyp ab, vergibt die Objektnummer über `NummernkreisService` und ersetzt Detailzeilen sowie die sechs m:n-Feldlisten über feste Tabellen- und Spalten-Allowlists. Der HTTP-Controller delegiert POST/PATCH/PUT/DELETE bei `museum_v2` an diesen Service; der noch betriebsfähige Prototyp-Pfad bleibt bis D7 ausschließlich für `museum` erhalten. Der Integrationstest wechselt Abzeichen → Druckwerk → tabellenlosen Fahrzeugtyp, prüft Soft-Delete und weist nach, dass die Prüfzweige 5–7 leer bleiben. Ein reproduzierbarer HTTP-Integrationstest startet einen temporären Server und prüft Login, CSRF, POST, PATCH, 409 und DELETE; Testdaten und Nummernkreis werden auch bei Fehlern bereinigt. |
| **B2 Optimistische Sperre** | **abgeschlossen** | PATCH/PUT verlangen die zuletzt gelesene positive `version`, sperren den Datensatz und erhöhen die Version atomar. DELETE verlangt dieselbe Fassung als `If-Match: "{version}"` und erhöht sie beim Soft-Delete ebenfalls. Eine veraltete Fassung liefert HTTP 409 `version_conflict` einschließlich der aktuellen Serverfassung. Der Integrationstest prüft den Konflikt direkt; ein isolierter HTTP-Test bestätigte Version 1 → 2, den 409-Konflikt mit `current.version=2` und DELETE 204 mit Version 3. Testkonto und Testdaten wurden danach entfernt. |
| **B3 Abschluss-Validator** | **abgeschlossen** | Der Service prüft jeden zu speichernden Status `abgeschlossen` gegen `v_exponat_unvollstaendig` und blockiert ausschließlich deren fachlich zwingende `fehlende_felder`; die nicht blockierenden `hinweise` bleiben unberührt. Bei Lücken rollt die gesamte Änderung zurück und der Controller liefert HTTP 422 `incomplete_exhibit` mit Feldliste. Die datengetriebene Integration prüft für alle 18 Detailtypen je einen unvollständigen Fall einschließlich Rollback und einen vollständigen Fall; zusätzlich vergleicht sie die nicht blockierenden Hinweise exakt mit `kein Titelbild, keine Bewertung`. |
| **B4 Änderungshistorie** | **abgeschlossen** | Jede erfolgreiche Anlage, Änderung, jeder Abschluss und jedes Soft-Delete schreibt innerhalb derselben Transaktion genau eine Zeile nach `exponat_aenderung`. Der Eintrag enthält die handelnde `benutzer_id`, die fachliche Aktion und einen JSON-Diff; technische Zeitstempel und Versionszähler werden aus dem Diff ausgeblendet. Abgewiesene Abschlüsse und Versionskonflikte erzeugen keinen Eintrag; der Servicetest prüft dies jeweils mit einem expliziten `COUNT(*)` vor und nach dem Fehler. Vier erfolgreiche Mutationen werden einschließlich Benutzer und gültigem JSON geprüft, die 18×2-Matrix zusätzlich mit `anlage,abschluss` für jeden erfolgreichen Abschluss. |
| **B5 Erfassungs-Wizard Schritt 1–3** | **abgeschlossen** | Die v2-Oberfläche führt durch Zuordnung/Detailtyp, Detaildaten und Grunddaten. Bei genau einem Detailtyp wird dieser automatisch gewählt; danach legt der Client sofort einen nummerierten Entwurf an. Der Referenzpfad Dienstgradabzeichen unterstützt Träger/Paar/Seite, die abhängige Auswahl Verwendungsgruppe → Dienstgrad, verschachtelte Epochen und Standort → Raum → Ablage sowie Herkunft, Zustand, Verfügbarkeit, Versicherung und eine neue Bewertung. Standort, Herkunft und Epochen werden sitzungsbezogen für die nächste Erfassung vorbelegt. `VITE_DATA_MODEL=museum_v2` schaltet `/exponate/neu` auf den Wizard; `/exponate/neu-v2` bleibt während der Migration direkt aufrufbar. Ein Frontend-Komponententest spielt das vollständige Beispiel aus Kap. 11.3 bis zum Abschluss-Payload durch. Die übrigen Detailmasken gehören ausdrücklich zu B6. |
| **B6 Detailmasken** | **abgeschlossen** | Für alle 18 Detailtyp-Codes existiert eine explizite Fachmaske; die drei Uniformarten und die beiden Druck-/Bildmedientypen teilen nur dort Komponenten, wo sie dasselbe Schema besitzen. Abgedeckt sind alle 11 Detailtabellen sowie Fahrzeug, Sonstiges und Sonstiges (Papier/Daten) ohne Detailtabelle. Uniformarten werden nach Detailtyp gefiltert, Dienstgrade aus den gewählten Verwendungsgruppen geladen, Taschenarten nur bei einer Ausrüstungsart mit Unterart angezeigt und Akten gegen den Aktenplan gewählt. Optionale Boolean-Felder sind dreistufig; abschlussrelevante Paar- und Farbe/SW-Entscheidungen werden vor dem Weitergehen verlangt. Eine 18-fache Payload-Matrix prüft, dass keine typfremden Felder gesendet werden; weitere 20 UI-Tests rendern jeden Maskenzweig und die beiden bedingten Felder Material/Taschenart. Die bestehende 18×2-Backendmatrix bestätigt weiterhin jeden unvollständigen und vollständigen Abschlussfall. |
| **B7 Serienerfassung** | **abgeschlossen** | `POST /api/v1/exponate/{id}/duplizieren` sperrt ein vorhandenes, nicht gelöschtes Exponat und erzeugt transaktional einen neuen Entwurf mit frischer Objektnummer. Kopiert werden ausschließlich Detailtyp, Standortkaskade samt Fach, Herkunftsdaten und Epochen; Bezeichnung, Fachdetailwerte, Bewertung und weitere objektspezifische Angaben bleiben leer. Die technisch benötigte Detailzeile wird mit NULL-Werten angelegt. Nach einem erfolgreichen Abschluss bietet der Wizard „Weiteres gleichartiges Exponat erfassen“ an, übernimmt die Server-Vorbelegung und beginnt erneut bei den Fachdetails. Der HTTP-Test prüft Route, CSRF und leere Detailfelder. Ein eigener Integrationstest erzeugt zwölf eindeutige Tellerkappen-Entwürfe in deutlich unter zwei Minuten und prüft Vorbelegung sowie je genau einen Anlage-Historieneintrag. |
| **C1 Storage-Schicht** | **abgeschlossen** | `MuseumStorage` unterstützt lokales Dateisystem und WebDAV für atomisches Verschieben, Prüfsummen und rekursive Dateilisten. Der Pfad folgt `beilagen/<id div 1000>/<exponat_id>/<uuid>.<ext>` und hängt ausschließlich an der internen ID. Uploads schreiben zunächst `.tmp`, protokollieren jede Dateioperation vorab und promoten erst nach dem DB-Insert. Lokale Verzeichnisse und das Operationsjournal werden für gemischte CLI-/Webserver-Ausführung schreibbar gehalten; der Integrationstest prüft diese Rechte zusätzlich zur objektnummernunabhängigen Ablage. `04_beilagen.sql` ergänzt bei bestehenden v2-Datenbanken idempotent den persistierten Fehlstatus. |
| **C2 Upload-/Download-API** | **abgeschlossen** | GET/POST/PATCH/DELETE und die Sortierroute unter `/api/v1/exponate/{id}/beilagen` verwenden `exponat_beilage`. Bilder und PDFs werden per MIME-Allowlist geprüft, SHA-256-Dubletten erkannt und Löschungen nur soft ausgeführt. Antworten enthalten weder UUID noch Storage-Pfad oder Prüfsumme. Der Downloadname entsteht aus der jeweils aktuellen Objektnummer und Beschriftung; der reproduzierbare HTTP-Test prüft Login, CSRF, Upload, Dublette, Downloadnamen und UUID-Schutz. |
| **C3 Beilagen-UI** | **abgeschlossen** | `/exponate/{id}/beilagen` bietet Drag-and-drop/Dateiauswahl, Bildvorschau, PDF-Kennzeichnung, Download, Beschriftung, Urheber, Aufnahmedatum, Sortierung, Titelbild und Soft-Delete. Der Wizard verlinkt den Bereich nach erfolgreichem Speichern. Datenbank und API weisen ein zweites aktives Titelbild ab; nach Soft-Delete kann sofort ein neues gesetzt werden. Ein Komponententest verdrahtet sämtliche Aktionen. |
| **C4 Reparaturjob** | **abgeschlossen** | `php api/bin/beilagen-pruefen.php` berichtet standardmäßig ohne Mutation; `--apply` markiert fehlende Dateien, stellt verwaiste Dateien per Prüfsumme wieder her oder verschiebt sie nach `uploads/.verwaist/`, meldet Prüfsummenabweichungen, löscht `.tmp` nach 24 Stunden und physische Dateien soft-gelöschter Zeilen nach 30 Tagen. Der Integrationstest erzeugt alle vier Planbefunde und prüft die wiederholte Ausführung ohne erneute Orphan-/Temp-Aktion. |
| **D1 Listenansicht und Filter** | **abgeschlossen** | Bei `museum_v2` verwendet GET ein separates `ExponatListeRepository` und filtert Zuordnung, Detailtyp, die validierte Standortkaskade, Epoche, Zustand und Erfassungsstatus; Soft-Deletes sind grundsätzlich ausgeschlossen. Pagination und acht Sortierfelder besitzen eine feste Allowlist. Die v2-Oberfläche lädt alle Filterwerte aus den Katalogendpunkten, setzt abhängige Kinderfilter beim Parentwechsel zurück und schreibt den Zustand in die URL. Der Integrationstest prüft Funktion und tatsächliche EXPLAIN-Pläne ohne `type=ALL`; der echte HTTP-Test deckt Listenresponse, Einzelanzeige und Hierarchiefehler ab. |
| **D2 Volltextsuche** | **abgeschlossen** | Die v2-Liste akzeptiert `q` und durchsucht die vier Grundtextfelder zunächst mit `ft_exponat_suche`. Unter 20 Volltexttreffern wird ein escaped `LIKE`-Fallback zugeschaltet, sodass `Mantel` auch `Dienstmantel` findet; sämtliche D1-Filter bleiben kombinierbar. Die Oberfläche hält den Suchtext in der URL, die API weist die aktive Strategie als `searchMode` aus. Der Integrationstest prüft alle vier Spalten, Soft-Delete, Filterkombination, Literalbehandlung von `%` sowie den tatsächlichen FULLTEXT-EXPLAIN-Plan. |
| **D3 Wert-Historie und Versicherungsreport** | **abgeschlossen** | `WertRepository` liest die Historie je Exponat und markiert über `v_exponat_aktueller_wert` genau eine Bewertung als aktuell; `GET/POST /api/v1/exponate/{id}/werte` ergänzt Bewertungen, überschreibt aber nie eine bestehende. Schätzwerte verlangen anders als die Beilagenliste schon zum Lesen eine Anmeldung. `GET /api/v1/berichte/versicherung` summiert je Standort ausschließlich die jüngste Bewertung, weist versicherte Summe und Bewertungsjahre getrennt aus und nennt die Zahl der noch unbewerteten Exponate, damit eine zu niedrige Summe nicht als Tatsache durchgeht. Die Oberfläche bietet `/exponate/{id}/werte` und `/berichte/versicherung`. Der Integrationstest rechnet die Summe zweier Standorte gegen eine von Hand gebildete Kontrollsumme (460,25 und 1.200,00 EUR), prüft den Tie-Breaker bei zwei Bewertungen desselben Jahres, den Ausschluss soft gelöschter Exponate und fünf Validierungsfälle. |
| **D4 Druck- und Exportansichten** | **abgeschlossen** | `ExponatAnsichtRepository` liefert eine vollständig aufgelöste Lesesicht — im Druck steht nie eine ID. `print_v2.php` rendert Einzelblatt und Liste serverseitig und ergänzt `GET /api/v1/exponate/export` als CSV mit Semikolon und BOM; Liste und Export übernehmen dieselben Filter wie die Bildschirmliste (D1). Das Einzelblatt trägt sämtliche Grunddaten, der CSV-Export zusätzlich Verfügbarkeit, Herkunftsart/-name/-jahr/-akte und Versicherungsstatus; die Druckliste bleibt bewusst eine zehnspaltige Übersicht und verweist im Fuß auf Einzelblatt und CSV — eine Papierliste mit allen 20 Feldern ist unlesbar. Der Export läuft seitenweise bis zum Ende, statt bei einer festen Obergrenze abzubrechen, und eine gekürzte Druckliste sagt das im Kopf. Werte, die mit `=`, `+`, `-` oder `@` beginnen, werden für Excel entschärft (CSV-Injection). Der Integrationstest weist alle Grunddaten auf dem Blatt nach, prüft die CSV-Spalten, den Formelschutz und dass die Zeilenzahl des Exports der Datenbank entspricht. |
| **D5 Prüflisten-UI** | **abgeschlossen** | `PruefRepository` zerlegt die Textspalten beider Prüf-Views in Listen; `GET /api/v1/berichte/unvollstaendig` und `/konsistenz` liefern sie samt Gruppierung je Prüfzweig. `totalItems` und die Gruppierung stammen aus der vollständigen View, nicht aus der ausgelieferten Seite; eine gekappte Liste weist sich über `abgeschnitten` aus und sagt es in der Oberfläche. Eine Prüfliste, die stillschweigend bei Zeile 500 endet, meldet sonst Vollständigkeit, die es nicht gibt. Die Route `/berichte/pruefungen` trennt blockierende `fehlende_felder` von empfohlenen `hinweisen` und übersetzt die zwölf technischen Prüfzweignamen in einen Satz, der sagt, was zu tun ist. Der Integrationstest erzeugt einen Standortwiderspruch, findet ihn wieder, weist nach, dass ein Entwurf mit denselben Lücken **nicht** erscheint, und dass der Befund nach der Korrektur verschwindet. |
| **D6 Nachtlauf** | **abgeschlossen** | `php api/bin/nachtlauf.php` erzeugt in einem Lauf Konsistenzreport, verifizierten Dump und den Beilagen-Aufräumjob; Standard ist Dry-run, `--apply` führt Dateioperationen aus, `--ziel`/`MUSEUM_NACHTLAUF_ZIEL` und `--aufbewahrung` steuern Ablage und Rotation. Die Rotation löscht ausschließlich eigene Dateien (`nachtlauf-*.json`, `<datenbank>-*.sql`, `*.sql.sha256`) — zeigt `--ziel` auf ein gemeinsames Backupverzeichnis, bleibt alles Fremde unangetastet. Dabei wurden zwei Fehler behoben: `museum_backup_generate_sql()` überging Views vollständig — ein Restore hätte eine Datenbank ohne die vier Prüf-Views ergeben, in der der Abschluss-Validator ins Leere läuft; jetzt werden Views ohne `DEFINER` und in Abhängigkeitsreihenfolge geschrieben. Und die CLI-Jobs leiteten ihre Projektwurzel auf `src/` ab und prüften damit ein Uploads-Verzeichnis, das es nicht gibt (`museum_project_root()`). Der Dump wurde real in eine Wegwerf-Datenbank importiert: 52 Tabellen, 4 Views, 18 Detailtypen, `v_exponat_unvollstaendig` abfragbar. |
| **D7 Altlasten entfernt** | **abgeschlossen** | Entfernt sind der Endpunkt `kategorien`, die v1-Dateien `lib.php`, `listing.php`, `mutations.php` (bis auf die v2-Funktionen), `media.php`, `print.php`, `print_list.php`, die Tabelle `exponat_media` samt Oberfläche, die alten Seiten Liste/Detail/Anlegen/Bearbeiten/Druck, `src/database/schema.sql` und `seed.sql` sowie die Weiche `VITE_DATA_MODEL`. `index.php` spricht nur noch v2. Voraussetzung dafür waren zwei neue Lesewege: `GET /exponate/{id}/ansicht` (aufgelöst, für die neue Detailseite) und `GET /exponate/{id}/formular` (Rohform, für die Bearbeitungsmaske). Der Wizard trägt jetzt Erfassung **und** Bearbeitung, einschließlich der Herkunftsdetails `herkunft_name`, `herkunft_jahr` und `herkunft_akte`; eine vorhandene Bewertung wird dabei bewusst nicht vorbelegt, damit Speichern die Historie nicht verdoppelt. Der Rundlauf-Test schreibt ein gelesenes Formular unverändert zurück und weist nach, dass kein Feld verloren geht und keine zweite Bewertung entsteht. **Nachgetragen:** Beim Ersetzen der alten Detailseite waren zwei Aktionen unter den Tisch gefallen — der Link zur Besucherseite und der Knopf für das QR-Etikett. Die Besucherseite selbst (`/exponat?code=…` mit Vorlesefunktion, Titelbild aus den Beilagen und QR-Dialog) war durchgehend funktionsfähig, nur vom Erfassungsbereich aus nicht mehr erreichbar. Beide Einstiege sitzen jetzt in der Kopfzeile der v2-Detailansicht; ein Test prüft Link-Ziel, Dateiname des Etiketts und die Fehlermeldung bei fehlgeschlagener Erzeugung. **Offen und bewusst nicht ausgeführt:** das Löschen der Datenbank `museum` — siehe Hinweis unter der Tabelle. |

> **Phase 4 und 5 sind vollzogen.** Die lokale `.env` steht auf `MUSEUM_DB_NAME=museum_v2`, das Backend antwortet auf `GET /api/v1/exponate` mit HTTP 200. Die Alt-Datenbank `museum` existiert nicht mehr: Sie ging beim Zurücksetzen des Docker-Datenbankvolumes mit unter. Da sie ausschließlich die synthetischen Demo-Exponate enthielt und der v1-Code seit D7 entfernt ist, entfällt damit auch die Rückfallebene aus Kap. 16.5 — ein Rückweg auf das Prototyp-Schema ist ab jetzt nicht mehr möglich und wäre ohne den zugehörigen Anwendungscode ohnehin wirkungslos.
>
> **Die Datenbank wird nicht mehr im Skript festgelegt.** `01_ddl.sql`, `02_seed.sql` und `03_verify.sql` enthielten `USE museum_v2;`, das DDL zusätzlich ein `CREATE DATABASE museum_v2` und das Verifikationsskript zweimal `table_schema = 'museum_v2'`. Damit ignorierten die Skripte den beim Aufruf angegebenen Datenbanknamen — beim Provider, wo die Datenbank typischerweise `db123456_…` heißt, wäre das entweder ins Leere gelaufen oder in die falsche Datenbank. Alle drei Festschreibungen sind entfernt; die Verifikation prüft jetzt `DATABASE()`. Nachgewiesen mit einer vollständigen Installation in einer abweichend benannten Datenbank (52 Tabellen, 4 Views, 181 Katalogwerte, Verifikation OK) und einer Docker-Erstinitialisierung auf frischem Volume.
>
> **`01_ddl.sql` warnt vor Datenverlust.** Enthält die Zieldatenbank bereits Exponate, gibt das Skript deren Anzahl aus, weist auf die zurückbleibenden Beilagen-Dateien hin und nennt den Sicherungsbefehl — läuft dann aber weiter. Bewusst nur eine Warnung: In der Testphase sind Datensätze Wegwerfware, und ein Skript, das man erst überreden muss, hilft niemandem. Ab dem ersten echten Datensatz gilt weiterhin Kap. 16.5: nur noch Vorwärtsmigrationen.

`03_verify.sql` ist bewusst Teil der Docker-Initialisierung. Das Skript bricht mit `SQLSTATE 45000` ab, sobald Struktur, Seed-Mengen oder die beiden Prüfviews vom erwarteten leeren Ausgangszustand abweichen. Die 181 Katalogwerte zählen die 25 fachlichen Katalogtabellen einschließlich des ergänzten Standorts Frastanz; die 16 Zeilen der technischen m:n-Tabelle `katalog_dienstgrad_gruppe` werden separat geprüft.

Die bestehende lokale `.env` darf während A2 bis D6 weiterhin `MUSEUM_DB_NAME=museum` setzen und damit den Compose-Standard überschreiben. So bleibt die alte Anwendung im Zwischenstand funktionsfähig. Neue Umgebungen starten über `.env.example` bereits mit `museum_v2`; die endgültige Umschaltung der bestehenden Umgebung erfolgt erst in Phase 4. Ein Löschen des laufenden Docker-Volumes ist für die Verifikation nicht erforderlich und wurde beim Implementierungsbeginn nicht durchgeführt.

Der A2-Test liegt unter `src/api/tests/integration/database.php` und besitzt eine harte Zielsperre: Er läuft ausschließlich mit `MUSEUM_DB_NAME=museum_v2`. Sein Schreibtest verwendet eine zufällige, hohe Aktenzahl, löst innerhalb von `museum_transaction()` gezielt eine Testexception aus und prüft anschließend, dass weder eine offene Transaktion noch ein Datensatz zurückbleibt. Auf einer bereits vor A1 erzeugten lokalen Datenbank muss der bestehende Anwendungsbenutzer einmalig Rechte auf `museum_v2` erhalten; bei einem frischen v2-Volume erledigt das MariaDB-Image diese Vergabe automatisch.

---

## 17. Testplan und Abnahmekriterien

Weil bewusst mehrere Invarianten nicht als Constraint erzwungen werden, verschiebt sich die Beweislast auf Tests. Ohne diese Tests ist der Entwurf nicht freigabereif.

### 17.1 Datenbankebene — Negativtests

Jeder Prüfzweig aus Kap. 8.2 braucht einen Test, der den Verstoß **erzeugt** und nachweist, dass die View ihn findet. Zusätzlich ein Positivtest mit einem sauberen Datensatz, der in **keiner** der beiden Views auftaucht.

| Test | Erwartung |
|---|---|
| Zweites aktives Titelbild einfügen | `ERROR 1062` auf `uq_beilage_titelbild` |
| Titelbild soft löschen, neues setzen | erfolgreich — der alte Eintrag blockiert nicht |
| `seite` setzen bei `ist_paar = 1` | `chk_dga_seite` schlägt fehl |
| Negativer Betrag in der Wert-Historie | `chk_wert_betrag` schlägt fehl |
| Ungültiges JSON in `exponat_aenderung` | `json_valid()`-CHECK schlägt fehl |
| `UPDATE` mit veralteter `version` | 0 betroffene Zeilen |
| Zwei Bewertungen im selben Jahr | `v_exponat_aktueller_wert` liefert genau eine, die spätere |
| Je ein Verstoß pro Prüfzweig 1–12 | erscheint in `v_exponat_konsistenz` mit passendem `pruefung`-Wert |
| Detailzeile für einen Detailtyp mit `detail_tabelle IS NULL` | Prüfzweig 6 meldet „erwartet keine" |
| Sauberer Datensatz | erscheint in keiner Prüf-View |
| Entwurf mit Lücken | erscheint **nicht** in `v_exponat_unvollstaendig` |
| Abgeschlossener Datensatz mit Lücken | erscheint mit korrekter Feldliste |

**Stand 12.08.2026:** Alle Zeilen dieser Tabelle wurden gegen MariaDB 12.1 ausgeführt und bestanden. Sie gehören als SQL-Fixture in die Testsuite, damit sie bei jedem Release wiederholt werden.

### 17.2 Backend — Integrationstests

- Nummernvergabe unter Last: 4 parallele Anfragen erzeugen 4 verschiedene, lückenlose Nummern.
- Jahreswechsel: Systemzeit auf den 1. Januar setzen → `objekt-2027` legt sich selbst an.
- Allowlist: Ein Detailtyp ohne Allowlist-Eintrag lässt den Build fehlschlagen (Kap. 12.4).
- Katalogpflege: Ein neu angelegter Wert erscheint sofort im Dropdown; Zusammenführen hängt alle Referenzen um und lässt `v_exponat_konsistenz` leer.
- Abschluss-Validator: Für jeden der 18 Detailtypen je ein Fall „unvollständig → 422" und „vollständig → 200".
- Optimistische Sperre: Zwei Clients, veraltete Version → HTTP 409 mit aktueller Fassung.
- Detailtyp-Wechsel: Alte Detailzeile wird gelöscht, neue angelegt — nie beide (Prüfzweig 7).

### 17.3 Dateiablage

- Upload-Abbruch vor dem DB-Insert → Temporärdatei bleibt, Aufräumjob entfernt sie.
- Objektnummer korrigieren → **keine** Dateioperation, `relativer_pfad` unverändert.
- Datei außerhalb der Anwendung löschen → Reparaturjob meldet sie, löscht den DB-Eintrag nicht.
- Datei außerhalb verschieben → Reparaturjob findet sie über die Prüfsumme wieder.
- WebDAV-Sync mit unvollständigem lokalem Stand → keine Löschung am Ziel.

### 17.4 Abnahme durch die Fachseite

- 20 echte Exponate über alle acht Zuordnungen, erfasst vom Museumsleiter selbst.
- Mindestens ein Objekt je Sonderfall: Zuordnung „Sonstiges" (ohne Detailtabelle), Mehrfach-Epoche, Dienstgradabzeichen ohne Paar, Foto mit mehreren Darstellungen, Exponat mit nur bekanntem Standort.
- **Der Härtetest für den Verzicht auf „Sonstiges":** Der Museumsleiter stößt beim Erfassen auf einen Wert, der in keiner Liste steht — und legt ihn selbst an, ohne Hilfe und ohne die Erfassung zu verlieren. Gelingt das nicht, ist Arbeitspaket A9 nicht fertig.
- Nach der Abnahme: `v_exponat_konsistenz` leer, `v_exponat_unvollstaendig` nur mit bewussten Hinweisen.

---

## 18. Optionale Erweiterungen (über den Auftrag hinaus)

Ausdrücklich **nicht** Teil dieses Entwurfs — sie stehen nicht im Sheet und sind hier nur als Ausblick vermerkt, falls das Museum später wächst.

| Thema | Was es bräuchte | Nutzen |
|---|---|---|
| **Provenienz-Kette** | `exponat_provenienz` (1:n statt der heutigen 1:1-Herkunft): Vorbesitzer, Zeitraum, Beleg | Lückenlose Herkunftsgeschichte, für Museen zunehmend Standard |
| **Leihverträge** | `leihvorgang` mit Entleiher, Zeitraum, Versicherungswert, Rückgabedatum | Heute deckt `katalog_verfuegbarkeit` nur den Zustand „verliehen" ab, nicht an wen und bis wann |
| **Ausstellungshistorie** | `ausstellung` + m:n zu `exponat` | Nachweis, welches Stück wann gezeigt wurde |
| **Restaurierungsprotokolle** | `restaurierung` mit Datum, Ausführender, Maßnahme, Kosten, Vorher-/Nachher-Bildern | Ergänzt die heutige Zustandsanmerkung um den Verlauf |
| **Deakzession** | `abgang` mit Grund, Datum, Genehmigung | Heute nur `deleted_at` — für ausgeschiedene Stücke fachlich zu wenig |
| **Standortverlauf** | `exponat_standort_historie` | Wo lag ein Stück wann; heute nur der aktuelle Platz |

Alle sechs lassen sich additiv ergänzen — neue Tabellen mit FK auf `exponat`, kein Eingriff in das bestehende Schema.
