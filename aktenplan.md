# Umbauplan: Aktenzahl als optionale Grundangabe und Aktenplan-Verwaltung

Status: geplant, noch nicht umgesetzt  
Stand: 21. August 2026  
Umfang: Datenmodell, Exponat-Erfassung, Anzeige/Suche/Export, Admin-CRUD, CSV-Import, Tests, Hilfe und produktiver Rollout

## 1. Zielbild

Die fachliche Zuordnung wird korrigiert:

- Jedes Exponat kann unabhaengig von Zuordnung und Detailtyp optional genau
  einem Eintrag des Aktenplans zugeordnet werden.
- Die Aktenzahl ist eine Grundangabe des Exponats und steht im dritten Schritt
  des Erfassungsassistenten unter `Grunddaten`.
- Der Detailtyp `Akte` behaelt nur sein wirklich objekttypspezifisches Feld
  `Aktennummer`.
- Der Aktenplan wird ausschliesslich von Administratoren angelegt, bearbeitet,
  stillgelegt, reaktiviert, geloescht und per CSV importiert.
- Erfasser waehlen einen vorhandenen aktiven Aktenplan-Eintrag aus; sie koennen
  im Erfassungsformular keinen neuen Freitextwert erzeugen.
- Bereits zugeordnete, spaeter stillgelegte Eintraege bleiben an bestehenden
  Exponaten lesbar, stehen aber fuer neue Zuordnungen nicht mehr zur Auswahl.

Das gewuenschte neue Textfeld wird als **suchbares Auswahlfeld** umgesetzt:
Die Eingabe filtert nach Aktenzahl und Titel, gespeichert wird aber nur ein
gueltiger Aktenplan-Eintrag. Ein freies Textfeld ohne Fremdschluessel wuerde
die geplante zentrale Aktenplanpflege umgehen und Dubletten ermoeglichen.

## 2. Bestaetigter Ist-Zustand

| Bereich | Aktueller Zustand |
|---|---|
| Datenbank | `aktenplan.aktenzahl` ist der fachliche Primaerschluessel. `exponat_akte.aktenzahl` verweist darauf; `exponat` besitzt keine Aktenzahl. |
| Seed | Ein Dummy `0 – Nicht zugeordnet` ersetzt derzeit die eigentlich optionale Zuordnung. |
| Erfassung | Die Auswahl `Aktenplan` erscheint nur bei Detailtyp `dt_akte` im Schritt `Detaildaten`. |
| Grunddaten | Aktenzahl fehlt in Zustand, Payload, Formularantwort und UI. |
| API Aktenplan | `GET` und `POST` sind vorhanden. `POST` verlangt nur eine Anmeldung, nicht die Adminrolle. `PATCH`, `DELETE`, Reaktivierung und Import fehlen. |
| Referenzdaten | Angemeldete Benutzer koennen Eintraege anlegen; Bearbeiten, Stilllegen und Import fehlen. |
| Ausgabe | Aktenzahl wird nur als Detailfeld einer Akte aufgeloest. Andere Exponattypen koennen sie weder speichern noch anzeigen. |
| Produktion | Laut Auftraggeber liegen derzeit ausschliesslich Testdaten vor. Es muessen keine fachlich wertvollen Bestandsdaten uebernommen werden. |

## 3. Festgelegte Modellentscheidung

### 3.1 Aktenzahl am Exponat

`exponat` erhaelt:

```sql
aktenzahl INT UNSIGNED NULL,
KEY idx_exponat_aktenzahl (aktenzahl),
CONSTRAINT fk_exponat_aktenplan
  FOREIGN KEY (aktenzahl) REFERENCES aktenplan(aktenzahl)
  ON UPDATE CASCADE ON DELETE RESTRICT
```

Gruende fuer diese Variante:

- sie bildet die Aussage "jedes Exponat optional" unmittelbar ab;
- `NULL` ersetzt den kuenstlichen Dummywert `0`;
- die vorhandene fachliche Aktenzahl bleibt der Schluessel des Aktenplans;
- `ON UPDATE CASCADE` erlaubt einem Admin, eine falsch erfasste Aktenzahl zu
  korrigieren, ohne Verweise an Exponaten zu verlieren;
- `ON DELETE RESTRICT` verhindert stillen Datenverlust bei noch verwendeten
  Eintraegen.

### 3.2 Detailtyp Akte

- `exponat_akte.aktennummer` bleibt bestehen.
- `exponat_akte.aktenzahl` wird nach einer Uebergangsphase entfernt.
- Die Abschlussregel fuer den Detailtyp `Akte` bleibt fachlich erhalten:
  `exponat.aktenzahl` **oder** `exponat_akte.aktennummer` muss angegeben sein.
- Fuer alle anderen Detailtypen bleibt `exponat.aktenzahl` optional.

### 3.3 Loeschen und Stilllegen

CRUD bedeutet hier kontrolliertes Loeschen:

- `PATCH active=false` legt einen Eintrag still. Das ist der Normalfall.
- `PATCH active=true` reaktiviert ihn.
- `DELETE` setzt `deleted_at` und `aktiv=0`, aber nur wenn kein Exponat den
  Eintrag verwendet.
- Bei vorhandenen Verweisen antwortet die API mit `409 aktenplan_in_use` und
  nennt die Anzahl der Verwendungen. Die UI empfiehlt dann das Stilllegen.
- Es gibt kein physisches `DELETE FROM aktenplan` ueber die Webanwendung.

## 4. Datenbank und Vorwaertsmigration

### 4.1 Expand-Migration

Eine idempotente Migration unter `src/database/v2/migrations/` soll:

1. `exponat.aktenzahl` nullable samt Index und Fremdschluessel anlegen;
2. vorhandene echte Werte aus `exponat_akte.aktenzahl` nach `exponat` kopieren;
3. den Dummywert `0` dabei in `NULL` umwandeln;
4. die Pruef-View `v_exponat_unvollstaendig` waehrend der Uebergangsphase mit
   `COALESCE(exponat.aktenzahl, exponat_akte.aktenzahl)` kompatibel halten;
5. den Lauf in `schema_migration` journalisieren.

Obwohl die Produktivdaten verworfen werden duerfen, wird die Migration
datenerhaltend gebaut. Damit ist der Umbau wiederholbar testbar und spaetere
Installationen brauchen keinen Sonderweg.

### 4.2 Anwendung auf den neuen Stand bringen

- `ExponatService::GRUNDFELDER` um `aktenzahl` erweitern.
- Nullable Integer validieren; wenn gesetzt, muss ein nicht geloeschter
  Aktenplan-Eintrag existieren. Ein bereits am Exponat gespeicherter
  stillgelegter Eintrag darf beim Bearbeiten erhalten bleiben.
- Aktenzahl in Formularantwort, Aenderungshistorie und Serienerfassung
  aufnehmen.
- `aktenzahl` aus `DETAIL_SPALTEN['exponat_akte']` und aus allen
  detailtypspezifischen Payloads entfernen.
- Abschlusspruefung fuer `dt_akte` auf die neue Grundspalte umstellen.

### 4.3 Contract-Migration

Erst nachdem die neue Anwendung erfolgreich produktiv laeuft und ein Rollback
auf die alte Version nicht mehr erforderlich ist:

1. alten Fremdschluessel und Index von `exponat_akte.aktenzahl` entfernen;
2. `exponat_akte.aktenzahl` entfernen;
3. Pruef-View nur noch auf `exponat.aktenzahl` beziehen;
4. Dummy `aktenplan.aktenzahl = 0` entfernen, sofern unreferenziert;
5. DDL, Seed und Verifikation auf den Endzustand aktualisieren.

Die Trennung in Expand und Contract haelt einen Anwendungsrollback nach dem
ersten Deployment moeglich. Ein Neuaufbau ueber `01_ddl.sql` bildet sofort den
Endzustand ab, darf aber niemals gegen eine bestehende Produktivdatenbank
laufen.

### 4.4 Migrationsbetrieb

Der bisher auf E-Mail spezialisierte Migrationsrunner und der
World4You-Preflight muessen zu einem allgemeinen Schema-Runner erweitert oder
durch `migrate-schema.php` ersetzt werden. Build und Deployment muessen beide
Aktenplan-Migrationen paketieren und den tatsaechlichen Spalten-, Index-,
Fremdschluessel-, View- und Journalzustand pruefen.

## 5. API-Umbau

Die Logik wird aus `v1/aktenplan/index.php` in einen testbaren
`AktenplanService`/`AktenplanRepository` verschoben. Vorgesehene Routen:

| Methode und Route | Rolle | Zweck |
|---|---|---|
| `GET /api/v1/aktenplan` | angemeldet | Nur aktive Eintraege fuer Auswahlfelder, sortiert nach Aktenzahl. |
| `GET /api/v1/aktenplan/{aktenzahl}` | angemeldet | Einzelnen Eintrag aufloesen, auch fuer einen bereits zugeordneten stillgelegten Wert. |
| `GET /api/v1/aktenplan/verwaltung` | Admin | Alle nicht geloeschten Eintraege inklusive `active` und `usage_count`. |
| `POST /api/v1/aktenplan` | Admin | Eintrag anlegen. |
| `PATCH /api/v1/aktenplan/{aktenzahl}` | Admin | Aktenzahl, Titel, Bemerkung oder Aktivstatus aendern. |
| `DELETE /api/v1/aktenplan/{aktenzahl}` | Admin | Unbenutzten Eintrag soft-loeschen. |
| `POST /api/v1/aktenplan/import` | Admin | CSV validieren oder atomar importieren. |

Alle schreibenden Routen verlangen Adminrolle, CSRF-Schutz, das bestehende
Rate-Limit und strukturierte Betriebsprotokoll-Ereignisse. Geloggt werden nur
Aktenzahl, Aktion und Ergebniszaehler, niemals komplette CSV-Zeilen oder
Bemerkungstexte.

Validierung:

- Aktenzahl: ganze Zahl groesser als `0`, innerhalb `INT UNSIGNED`;
- Titel: getrimmt, Pflichtfeld, maximal 255 Zeichen;
- Bemerkung: optional, getrimmt, mit dokumentiertem Groessenlimit;
- doppelte Aktenzahl: `409 duplicate_aktenzahl`;
- konkurrierende Aenderung oder geaenderte Zielnummer: eindeutige
  Konfliktantwort statt Datenbankfehlertext;
- unbekannte Felder werden abgewiesen.

## 6. CSV-Import fuer Administratoren

### 6.1 Festes Format

UTF-8, optional mit BOM, Semikolon als Trennzeichen:

```csv
aktenzahl;titel;bemerkung;aktiv
12;Personalwesen;Allgemeine Personalakten;1
13;Ausbildung;;1
```

- `aktenzahl` und `titel` sind Pflichtspalten;
- `bemerkung` und `aktiv` sind optional;
- fehlendes `aktiv` bedeutet aktiv;
- keine implizite Loeschung von Eintraegen, die in der Datei fehlen;
- maximal 1 MiB und 5.000 Datenzeilen; die Grenzwerte werden zentral
  konfiguriert und sowohl im Browser als auch im Backend geprueft.

### 6.2 Ablauf

1. Admin waehlt eine CSV-Datei.
2. `mode=preview` parst und validiert serverseitig, schreibt aber nichts.
3. Die UI zeigt neue, zu aktualisierende, unveraenderte und fehlerhafte Zeilen
   sowie eine kleine Vorschau.
4. `Importieren` bleibt gesperrt, solange eine Zeile fehlerhaft ist.
5. Nach Bestaetigung wird dieselbe Datei mit `mode=apply` erneut gesendet.
6. Der Server verarbeitet den gesamten Import in einer Transaktion als
   Upsert: neue Aktenzahlen anlegen, vorhandene Titel/Bemerkungen/Aktivstatus
   aktualisieren, fehlende Zeilen unangetastet lassen.
7. Bei einem Fehler wird nichts geschrieben; die Antwort nennt Zeilennummer
   und bereinigten Fehlercode.

Die CSV wird mit `fgetcsv()` verarbeitet, nicht durch eigenes Aufteilen an
Semikolons. PHP-Uploadfehler, ungueltiges UTF-8, doppelte Aktenzahlen innerhalb
der Datei, uebergrosse Felder und ungueltige Zahlen erhalten eigene Tests.

## 7. Admin-Oberflaeche

Die bestehende Seite `Referenzdaten` wird zu einer echten, nur fuer Admins
erreichbaren Aktenplanverwaltung:

- kompakte Tabelle oder Kartenliste mit Aktenzahl, Titel, Bemerkung, Status und
  Anzahl zugeordneter Exponate;
- Suche nach Aktenzahl und Titel;
- `Neuer Eintrag` in einem Dialog;
- `Bearbeiten` fuer Aktenzahl, Titel und Bemerkung;
- `Stilllegen`/`Reaktivieren` mit klarer Statusanzeige;
- `Loeschen` mit Bestaetigung und erklaerter Sperre bei Verwendung;
- `CSV importieren` mit Dateiauswahl, Vorschau, Fehlerliste und Ergebnis;
- Download einer leeren CSV-Vorlage, damit Spaltennamen und Kodierung
  eindeutig sind;
- Query-Invalidierung fuer Aktenplanverwaltung, Wizard, Detailansicht,
  Filter und Berichte nach jeder Mutation.

Die Route `/referenzdaten` wird durch eine Admin-Route geschuetzt. Erfasser
sehen dort nicht nur einen Hinweis, sondern koennen die Seite gar nicht als
Pflegeoberflaeche verwenden. Im Admin-Kopf wird der Knopf eindeutig als
`Aktenplan verwalten` bezeichnet.

## 8. Grunddaten im Erfassungsassistenten

### 8.1 Formularzustand und Auswahl

- `GroundState` um `aktenzahl: string` erweitern.
- In Schritt 3 ein optionales, suchbares Feld `Aktenzahl` anzeigen.
- Trefferformat: `13 · Ausbildung`.
- Leerer Wert: `Keine Aktenzahl zugeordnet` und Speicherung als `NULL`.
- Suche nach Zahl und Titel; keine freie Speicherung eines nicht vorhandenen
  Wertes.
- Fuer Admins Link `Aktenplan verwalten`; nach Rueckkehr muss die Query ohne
  Neuladen der gesamten Anwendung aktualisierbar sein.
- Bei Bearbeitung einen zugeordneten stillgelegten Eintrag anzeigen und als
  `stillgelegt` markieren, aber nicht fuer neue Zuordnungen anbieten.

### 8.2 Payload und Bearbeiten

- `aktenzahl` als Grundfeld neben Standort, Herkunft und Zustand senden.
- `groundFromRecord()` und die Zod-/TypeScript-Schemas ergaenzen.
- Serienerfassung uebernimmt die Aktenzahl wie die anderen gewollt
  vorbelegten Grunddaten.
- Die Aktenplan-Auswahl aus `V2DetailFields` fuer `dt_akte` entfernen.
- `DetailFormState`, Payload-Konvertierung und Bezeichnungsvorschlag so
  anpassen, dass Aktenzahl nicht mehr aus `detail`, sondern aus `ground`
  gelesen wird.

## 9. Lesen, Suchen, Drucken und Exportieren

Die neue Grundangabe muss ueberall konsistent erscheinen:

- Formular-API: numerische `aktenzahl` fuer die Bearbeitung;
- aufgeloeste Detailansicht: `aktenzahl` plus Aktenplantitel im Bereich
  Grunddaten, nicht mehr unter Detailfelder;
- Exponatliste: Aktenzahl in der Zeile bzw. in den vorhandenen Metadaten;
- Filter: optionale exakte Auswahl nach Aktenzahl;
- Repository-Abfragen: Join auf `aktenplan`, inklusive Titel;
- Einzelblatt/Druckblatt: Grunddatenzeile `Aktenzahl`;
- Druckliste: nur aufnehmen, wenn das bestehende Spaltenlimit sinnvoll bleibt;
  andernfalls mindestens Filter und Einzelblatt abdecken;
- CSV-Export: eigene Spalten `Aktenzahl` und `Aktenplantitel`;
- Aenderungshistorie: Wechsel der Aktenzahl als Grunddatenaenderung;
- Besucherroute: unveraendert, keine Aktenzahl oeffentlich ausgeben.

Der Volltextindex muss nicht umgebaut werden. Fuer die fachlich eindeutige
Recherche wird ein indexgestuetzter exakter Aktenzahlfilter verwendet; der
Titel kann zusaetzlich in der Admin-Aktenplansuche durchsucht werden.

## 10. Tests

### Datenbank und Migration

- Expand-Migration auf altem Schema: echte Detail-Aktenzahl wird kopiert,
  Dummy `0` wird `NULL`.
- Migration ist wiederholbar und korrekt journalisiert.
- Fremdschluessel akzeptiert `NULL`, lehnt unbekannte Aktenzahlen ab und zieht
  eine korrigierte Aktenzahl per Cascade nach.
- Contract-Migration entfernt nur die alte Detailspalte.
- frischer Aufbau aus DDL/Seed/Verify entspricht demselben Endzustand.

### PHP-Integration und HTTP

- jedes Detailtyp-Exponat kann optional eine Aktenzahl speichern, laden und
  aendern;
- `dt_akte` funktioniert mit Grund-Aktenzahl oder freier Aktennummer;
- nicht vorhandene oder geloeschte Aktenzahl wird abgewiesen;
- Erfasser darf lesen, aber kein CRUD und keinen Import ausfuehren;
- Admin-CRUD inklusive Nummernkorrektur, Stilllegen, Reaktivieren,
  Verwendungskonflikt und CSRF;
- Importvorschau schreibt nichts; erfolgreicher Import ist atomar;
- fehlerhafte, doppelte, zu grosse und falsch kodierte CSV wird vollstaendig
  abgewiesen;
- Liste, Formularansicht, Detailansicht, Druck und CSV liefern dieselbe
  Aktenzahl.

### Vitest

- Grunddatenfeld wird fuer alle Detailtypen gerendert;
- Auswahl eines aktiven Eintrags und Leeren auf `NULL`;
- gespeicherter stillgelegter Wert bleibt beim Bearbeiten sichtbar;
- `dt_akte` zeigt nur noch `Aktennummer` in den Detaildaten;
- Adminliste und Dialoge fuer Create, Update, Stilllegen/Reaktivieren und
  Delete-Konflikt;
- Importvorschau, Bestaetigung, Fehleranzeige und Query-Invalidierung;
- aktualisierte Typen und Zod-Schemas.

### Playwright

1. Admin importiert eine kleine gueltige CSV und sieht die Vorschau.
2. Admin legt oder aktualisiert die Eintraege durch Bestaetigung an.
3. Erfasser erstellt ein beliebiges Exponat und waehlt in den Grunddaten eine
   importierte Aktenzahl.
4. Detailansicht und CSV-Export zeigen Zahl und Titel.
5. Ein verwendeter Eintrag kann stillgelegt, aber nicht geloescht werden.
6. Ein Erfasser kann die Aktenplanverwaltung weder ueber UI noch API aendern.

## 11. Dokumentation und Hilfe

Zu aktualisieren sind:

- Hilfe zur Erfassung: Aktenzahl als optionale Grundangabe fuer jedes Exponat;
- eigener Admin-Abschnitt zur Aktenplanverwaltung und zum CSV-Import;
- Beschreibung des Detailtyps `Akte`: freie Aktennummer bleibt Detailfeld;
- CSV-Export-Dokumentation;
- API-Dokumentation mit CRUD-, Import- und Fehlervertraegen;
- Datenmodell, Diagramm, DDL-/Seed-Kommentare und Migrationsanleitung;
- Deployment-Dokumentation samt Expand-/Contract-Reihenfolge und Rollback;
- Hilfestand und gegebenenfalls Inhaltsverzeichnis neu nummerieren.

## 12. Empfohlene Umsetzungsreihenfolge

1. Expand-Migration, Endzustand im DDL und Schema-Pruefung vorbereiten.
2. `AktenplanService` mit Admin-CRUD und Integrationstests bauen.
3. `exponat.aktenzahl` durch Service, Formular-API, Ansichts- und
   Listenrepositories fuehren.
4. Grunddatenfeld einbauen und Aktenzahl aus dem Detailtyp `Akte` entfernen.
5. Detailansicht, Filter, Druck und CSV anpassen.
6. Admin-Oberflaeche fuer CRUD umsetzen.
7. CSV-Preview und atomaren Import ergaenzen.
8. Hilfe, API-, Datenbank- und Deploymentdokumentation aktualisieren.
9. gesamte PHP-, Vitest-, Build- und Playwright-Suite ausfuehren.
10. Release im Wartungsfenster nach dem Rolloutplan installieren.
11. Contract-Migration erst in einem spaeteren, getrennt getesteten Release
    ausfuehren.

## 13. Produktiver Rollout

1. Wartungsfenster festlegen und Schreibzugriffe pausieren.
2. Vollstaendige Sicherung und Datenbanksnapshot erstellen und pruefen.
3. Vorher-Zahlen erfassen: Exponate, Aktenplan-Eintraege und bestehende
   Detail-Aktenzahlen.
4. Expand-Migration mit dem CLI-Runner anwenden und Schema-Status pruefen.
5. Anwendungsrelease deployen; alte Detailspalte vorerst behalten.
6. Als Admin einen Aktenplan-Eintrag anlegen, bearbeiten und eine kleine CSV
   zuerst als Vorschau, dann als Import pruefen.
7. Je ein Exponat eines Akten- und eines anderen Detailtyps mit optionaler
   Grund-Aktenzahl speichern und wieder bearbeiten.
8. Detailansicht, Filter, Druckblatt und CSV-Export pruefen.
9. Rollenpruefung mit Erfasser-Konto und Betriebsprotokoll kontrollieren.
10. Erst nach einer stabilen Betriebsphase Contract-Migration in einem
    eigenen Release anwenden.

Da aktuell nur Testdaten vorhanden sind, ist kein fachlicher Altbestand zu
bereinigen. Trotzdem wird vor dem Eingriff gesichert und nicht pauschal das
produktive DDL mit seinen `DROP TABLE`-Anweisungen ausgefuehrt.

## 14. Rollback

- Vor der Contract-Migration kann auf die vorherige Anwendungsversion
  zurueckgerollt werden, weil `exponat_akte.aktenzahl` noch vorhanden ist.
- Die additive Spalte `exponat.aktenzahl` und Migrationsjournal-Eintraege
  duerfen dabei stehen bleiben.
- Nach der Contract-Migration erfolgt ein Rollback ueber das gepruefte
  Datenbanksnapshot plus vorheriges Anwendungspaket, nicht durch improvisierte
  Rueckwaerts-SQL-Befehle.
- Ein fehlgeschlagener CSV-Import braucht keinen Rollback, weil er atomar ist.

## 15. Akzeptanzkriterien

- Jedes Exponat kann unabhaengig vom Detailtyp optional genau eine vorhandene
  Aktenzahl in den Grunddaten speichern.
- Kein Dummywert ist fuer "nicht zugeordnet" erforderlich; der Zustand ist
  `NULL`.
- Der Detailtyp `Akte` enthaelt keine eigene Aktenplan-Auswahl mehr.
- Neue freie Aktenzahlen koennen nicht am Admin-Aktenplan vorbei entstehen.
- Nur Administratoren koennen Aktenplan-Eintraege anlegen, aendern,
  stilllegen, reaktivieren, loeschen oder importieren.
- Verwendete Eintraege bleiben referenziell intakt und koennen nicht geloescht
  werden.
- CSV-Import besitzt Vorschau, harte Limits, vollstaendige Validierung und
  transaktionales Upsert ohne implizite Loeschungen.
- Formular, Detailansicht, Filter, Druck und CSV zeigen konsistente Werte.
- Die Besucherseite gibt keine Aktenzahl preis.
- DDL, Vorwaertsmigration, Verifikation, Buildpaket und Deployment-Preflight
  beschreiben und pruefen denselben Schemaendzustand.
- Hilfe und technische Dokumentation erklaeren Grunddatenfeld, Admin-CRUD,
  Importformat und sichere Loeschregeln.
- Alle relevanten PHP-, Vitest- und Playwright-Tests bestehen vor dem Release.

