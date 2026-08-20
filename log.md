# Schlanker Umsetzungsplan: Produktivlogging im Adminbereich

Status: lokal umgesetzt und verifiziert; produktive Aktivierung/SSH-Schritte ausstehend
Stand: 21. August 2026  
Umfang: Rechtefix, Logger, Fehler-Hooks, Admin-API und Adminanzeige umgesetzt

## 1. Entscheidung

Die erste Version wird bewusst klein gehalten:

1. bestehendes Dateilogging vor der Aktivierung datenschutzkonform und
   nebenlaeufigkeitssicher machen;
2. unbehandelte PHP-Fehler ebenfalls in dieses Log aufnehmen;
3. Logdatei ausserhalb des Webverzeichnisses produktiv aktivieren;
4. im Adminbereich Loggerstatus und hoechstens die letzten 100 bereinigten
   Ereignisse anzeigen.

Nicht umgesetzt werden vorerst:

- World4You-Access-Log-Parser;
- Cursor-Pagination und Zeitraumfilter;
- Fingerprinting und automatische Fehlergruppierung;
- Diagramme und HTTP-Statistiken;
- Stacktraces im Browser;
- Beilagenjournal im neuen Logbereich;
- Datenbanktabelle fuer technische Logs;
- Logdownload oder Logloeschung ueber die Anwendung.

Diese Punkte werden erst wieder bewertet, wenn die einfache Ansicht in der
Praxis nachweislich nicht ausreicht.

## 2. Bestaetigter Ist-Zustand

Die Produktivumgebung wurde am 21. August 2026 ausschliesslich lesend ueber SSH
geprueft.

| Quelle | Befund |
|---|---|
| Anwendungslogger | `api/src/log.php` ist produktiv vorhanden. |
| Aktivierung | `MUSEUM_LOG_FILE` ist nicht gesetzt; eine allgemeine Museum-Logdatei existiert nicht. |
| Aktuelles Format | Wuerde rohe IP, vollstaendige Request-URI samt Querystring und beliebigen Kontext speichern. |
| Rotation | Pruefung, Umbenennen und Append besitzen keinen gemeinsamen Lock. |
| PHP | `log_errors=On`, `display_errors=Off`; ein separates PHP-Error-Log war ueber SSH nicht auffindbar. |
| Providerlogs | World4You-Access-Logs sind ueber SSH lesbar, enthalten aber den gesamten Webspace und keine ausreichenden PHP-Fehlerdetails. |
| Beilagenjournal | `uploads/.beilagen-operations.jsonl` ist vorhanden und per HTTP gesperrt, hat produktiv aber Rechte `0666`. |
| Adminbereich | Wartung, Speicherzustand, Healthchecks und Sicherungen sind vorhanden; Logstatus und Ereignisanzeige fehlen. |

Wichtig: Der bestehende Anwendungslogger darf nicht einfach durch Setzen von
`MUSEUM_LOG_FILE` aktiviert werden. Sonst werden sofort mehr personenbezogene
und potenziell sensible Daten geschrieben als fuer den Zweck erforderlich.

## 3. Festgelegte Datenschutzregeln

Diese Punkte sind keine offenen Fragen mehr, sondern Voraussetzungen:

- keine IP-Adresse im Anwendungslog;
- nur normalisierte Route ohne Querystring;
- keine Passwoerter, Tokens, Cookies, Authorization-Header oder Request-Bodies;
- Kontext wird zentral rekursiv bereinigt;
- bekannte sensible Schluessel werden unabhaengig von Gross-/Kleinschreibung
  entfernt;
- Strings und verschachtelte Strukturen erhalten harte Groessen- und
  Tiefenlimits;
- Benutzer werden hoechstens ueber ihre interne numerische ID referenziert;
- keine Namen oder E-Mail-Adressen im Log;
- Stacktraces erscheinen nie in der Admin-API oder im Browser;
- Aufbewahrung des eigenen Logs: 30 Tage.

Stacktraces duerfen fuer die tiefe Diagnose in der geschuetzten Logdatei stehen,
sofern Argumente und sensible Werte nicht aufgenommen werden. Der Zugriff
erfolgt dann ausschliesslich per SSH.

## 4. Phase 0: Beilagenjournal separat absichern

Dieser kleine Sicherheitsfix ist vom Logging-Vorhaben unabhaengig und soll
zuerst umgesetzt werden.

Der aktuelle Code ergaenzt bei der Journaldatei nur Eigentums- und
Gruppenrechte. Vorhandene Rechte fuer andere Benutzer werden nicht entfernt.
Dadurch blieb die produktive Datei bei `0666`.

Umsetzung:

- nach erfolgreichem Schreiben bestmoeglich auf exakt `0660` setzen;
- bestehende produktive Datei einmalig per SSH auf `0660` setzen;
- weiterhin sicherstellen, dass Web- und CLI-Benutzer derselben Gruppe
  schreiben koennen;
- Fehler beim optionalen `chmod` nicht zum Fehlschlag einer bereits
  erfolgreichen Dateioperation machen;
- Integrationstest fuer neu angelegte und bereits zu offene Journaldatei.

## 5. Phase 1: Logger sicher aktivierbar machen

### 5.1 Minimales Ereignisformat

```json
{
  "version": 1,
  "ts": "2026-08-21T12:34:56Z",
  "level": "error",
  "event": "internal_server_error",
  "request_id": "...",
  "method": "POST",
  "route": "/api/v1/exponate",
  "status": 500,
  "actor_id": 12,
  "context": {}
}
```

Pflichtfelder sind `version`, `ts`, `level`, `event` und `request_id`.
Optionale Felder werden nur geschrieben, wenn ein sinnvoller Wert vorliegt.

Gegenueber dem heutigen Logger:

- Feld `ip` vollstaendig entfernen;
- `uri` durch normalisierte `route` ohne Querystring ersetzen;
- `context` vor dem Serialisieren zentral bereinigen;
- ungueltige Level und Ereignisnamen abweisen oder auf sichere Werte
  normalisieren;
- einzelne Zeilen und Kontextwerte hart begrenzen.

### 5.2 Konfiguration

Die Logdatei liegt ausserhalb des Webverzeichnisses, vorgeschlagen:

```text
/home/.sites/128/site639/logs/museum-archiv.jsonl
```

Aufloesung:

1. `MUSEUM_LOG_FILE`, falls in der Laufzeitumgebung gesetzt;
2. sonst eine nicht deployte produktive `config/log.php`;
3. sonst Logging deaktiviert.

`config/` wird vom vorhandenen Deployment nicht ueberschrieben. Das ist
robuster als eine manuelle Aenderung der deployten `.htaccess`.

Der Loggerstatus muss klar zwischen folgenden Zustaenden unterscheiden:

- deaktiviert;
- aktiv und beschreibbar;
- konfiguriert, aber nicht beschreibbar;
- lesbar, aber Schreiben zuletzt fehlgeschlagen.

### 5.3 Gemeinsamer Lock fuer Rotation und Append

Die Rotation ist kein Restrisiko, sondern ein verpflichtender Fix.

Vorgeschlagener Ablauf:

1. fest definierte Lockdatei neben dem Log oeffnen;
2. exklusiven Lock erwerben;
3. unter diesem Lock Groesse und Datum pruefen;
4. falls erforderlich rotieren;
5. genau eine vollstaendige JSON-Zeile anhaengen und flushen;
6. Lock freigeben.

Weitere Regeln:

- Rotation bei Tageswechsel oder mehr als 10 MiB;
- Archive nach 30 Tagen entfernen;
- nur Dateien entfernen, die exakt zum konfigurierten Lognamen und
  Archivschema passen;
- Logverzeichnis nach Moeglichkeit `0750`, Logdateien `0640`;
- Fehler im Logger duerfen niemals die eigentliche API-Antwort zerstoeren;
- bei Schreibfehler Rueckfall auf PHP `error_log()`;
- Rekursionsschutz, damit ein Loggerfehler keinen weiteren Loggerfehler
  erzeugt.

### 5.4 Unbehandelte PHP-Fehler

Ein gemeinsamer Bootstrap soll ergaenzen:

- `set_exception_handler()` fuer unbehandelte Exceptions;
- `register_shutdown_function()` fuer erfassbare Fatals wie `E_ERROR`,
  `E_CORE_ERROR`, `E_COMPILE_ERROR` und `E_PARSE`;
- optional `set_error_handler()` nur fuer relevante, nicht unterdrueckte
  Warnungen.

Die Anwendung protokolliert pro Fehler genau einen Eintrag. Bereits bewusst
abgefangene und protokollierte Exceptions duerfen nicht ein zweites Mal als
unbehandelt erscheinen.

## 6. Phase 2: Ein einfacher Admin-Endpunkt

Es wird genau ein neuer lesender Endpunkt vorgesehen:

```text
GET /api/v1/admin/index.php?_path=logs
```

Er liefert Loggerstatus und hoechstens die letzten 100 bereinigten Ereignisse:

```json
{
  "logging": {
    "enabled": true,
    "readable": true,
    "writable": true,
    "size_bytes": 12345,
    "last_event_at": "2026-08-21T12:34:56Z",
    "retention_days": 30
  },
  "events": []
}
```

Bewusste Begrenzungen der ersten Version:

- keine Requestparameter fuer Dateipfad, Zeitraum, Filter, Cursor oder Limit;
- fest maximal 100 Ereignisse;
- festes maximales Lesefenster, vorgeschlagen 256 KiB;
- aktuelle Datei und hoechstens das neueste passende Archiv lesen, damit die
  Anzeige direkt nach einer Tagesrotation nicht leer ist;
- beschaedigte oder unvollstaendige letzte Zeilen ueberspringen;
- keine vollstaendige Datei in den Arbeitsspeicher laden;
- keine Rohzeilen oder unbekannten Kontextfelder an den Browser senden.

Sicherheitsanforderungen:

- ausschliesslich Rolle `admin`;
- `Cache-Control: no-store`;
- bestehendes allgemeines Rate-Limit;
- kein Clientparameter beeinflusst einen Dateipfad;
- nur die serverseitig konfigurierte Logdatei und ihr neuestes Archiv;
- Pfade mit `realpath()` gegen das erlaubte Logverzeichnis pruefen;
- Symlinks ausserhalb des erlaubten Verzeichnisses abweisen;
- Byte-, Zeilen- und Laufzeitgrenzen auch bei kaputten Dateien einhalten;
- der erfolgreiche Aufruf der Logansicht erzeugt selbst keinen Info-Eintrag.

### 6.1 Felder fuer den Browser

Die API gibt pro Ereignis nur folgende Felder weiter:

- Zeitpunkt;
- Level;
- bekannter Ereignisname;
- Request-ID;
- Methode;
- normalisierte Route;
- HTTP-Status;
- kleine Allowlist unkritischer Kontextwerte, beispielsweise interne IDs oder
  Zaehler.

Exceptionmeldungen, Dateipfade, SQL-Texte und Stacktraces bleiben in der
Browserantwort grundsaetzlich verborgen.

## 7. Phase 3: Kleine Adminanzeige

Neuer Abschnitt `Betriebsprotokoll` im bestehenden Adminbereich.

### Statuskarte

- Logging aktiv/deaktiviert/fehlerhaft;
- Datei lesbar und beschreibbar;
- letzter Eintrag;
- Dateigroesse;
- Aufbewahrung 30 Tage;
- deutlicher Hinweis, dass tiefe Diagnose und Stacktraces nur per SSH
  verfuegbar sind.

### Ereignistabelle

Spalten:

- Zeitpunkt;
- Level als Status-Chip;
- verstaendlicher Ereignisname;
- Route und HTTP-Status;
- gekuerzte Request-ID mit Kopierfunktion.

Die Tabelle zeigt schlicht die letzten Ereignisse in absteigender Reihenfolge.
Es gibt in der ersten Version keine Suche, Filter, Gruppierung,
Detail-Overlays, Diagramme oder Downloads.

Ein leerer Zustand ist normal und wird als `Keine protokollierten Ereignisse`
angezeigt, nicht als Fehler.

## 8. Bewusst gestrichene Providerintegration

Die World4You-Access-Logs werden nicht in die Anwendung integriert.

Gruende:

- providerabhaengiger Pfad und Dateiname;
- eigenes Format und gzip-Archive;
- enthalten den gesamten Webspace;
- enthalten personenbezogene IP- und User-Agent-Daten;
- liefern keine ausreichenden PHP-Fehlerdetails;
- in der bisherigen Beobachtung kein HTTP 500;
- unverhaeltnismaessiger Parser- und Testaufwand fuer derzeit rund 200
  Exponate, wenige Benutzer und geringe Zugriffszahlen.

Sie bleiben ein dokumentierter Eskalationsweg fuer die SSH- oder
World4You-Diagnose. Ein Parser wird erst geplant, wenn ein konkreter
wiederkehrender Diagnosebedarf nachgewiesen ist.

Das Beilagenjournal bleibt ebenfalls im bestehenden Wartungskontext und wird
nicht Teil des neuen Betriebsprotokolls.

## 9. Schlanker Testplan

### Logger

- keine IP und kein Querystring im Ergebnis;
- sensible Kontextschluessel und uebergrosse Werte werden entfernt;
- gueltige JSONL-Zeile mit Request-ID;
- nicht beschreibbares Ziel faellt auf `error_log()` zurueck;
- zwei oder mehr parallele Schreiber verlieren keine Zeile;
- parallele Rotation erzeugt genau ein Archiv;
- 30-Tage-Aufbewahrung entfernt nur passende alte Archive;
- unbehandelte Exception und simulierbarer Fatal-Pfad erzeugen genau einen
  Eintrag;
- Journaldatei wird bestmoeglich auf `0660` gesetzt.

### Admin-API

- Admin erhaelt Status und maximal 100 Ereignisse;
- Erfasser erhaelt 403, nicht angemeldeter Benutzer 401;
- keine Dateipfade oder unbekannten Kontextfelder in der Antwort;
- festes Byte-Limit wird eingehalten;
- kaputte letzte JSONL-Zeile bricht die Antwort nicht ab;
- deaktivierter, fehlender und nicht lesbarer Logger werden unterschieden;
- Symlink- oder Pfadflucht ist ausgeschlossen.

### Frontend

- Status aktiv, deaktiviert und fehlerhaft;
- leere Liste als Normalzustand;
- maximal 100 Zeilen;
- Request-ID kann kopiert werden;
- keine Stacktraces, Dateipfade oder sensiblen Kontextwerte im DOM;
- Fehler der Log-API beeintraechtigen den restlichen Adminbereich nicht.

### Playwright

Ein einziges zusaetzliches Szenario genuegt:

1. Admin anmelden;
2. Betriebsprotokoll oeffnen;
3. Statuskarte und Ereignistabelle pruefen;
4. sicherstellen, dass kein Stacktrace oder geheimer Wert sichtbar ist;
5. API-Zugriff eines Erfasser-Kontos wird abgewiesen.

## 10. Rollout

1. Rechtefix fuer das Beilagenjournal separat implementieren und testen.
2. Loggerformat, Redaction, Locking, Rotation und globale Fehlerbehandlung
   lokal implementieren und testen.
3. Admin-Endpunkt und einfache Oberflaeche implementieren.
4. Code deployen, strukturierte Logdatei aber noch nicht aktivieren.
5. produktive Logkonfiguration ausserhalb des Webverzeichnisses anlegen.
6. bestehendes Beilagenjournal einmalig per SSH auf `0660` setzen.
7. Logger aktivieren und Schreibbarkeit per Adminstatus und SSH pruefen.
8. regulaer ab- und anmelden und das erwartete `auth_login`-Ereignis
   nachweisen.
9. pruefen, dass die Logdatei per HTTP nicht erreichbar ist.
10. nach Tageswechsel Rotation, Dateirechte und Adminanzeige erneut pruefen.

Ein Rueckfall ist einfach: produktive Logkonfiguration entfernen oder
deaktivieren. Die Anwendung muss dann weiterlaufen und der Adminbereich den
Status `deaktiviert` anzeigen.

## 11. Akzeptanzkriterien

- Aktivierung schreibt keine IP und keinen Querystring.
- Passwoerter, Tokens, Cookies, Request-Bodies und E-Mail-Adressen erscheinen
  weder in Datei noch Browser.
- Rotation und Append sind durch denselben Lock geschuetzt.
- Die Logdatei liegt ausserhalb des Webverzeichnisses und ist nicht global
  beschreibbar.
- Ein Datenbankausfall verhindert das Logging nicht.
- Unbehandelte Backendfehler werden strukturiert erfasst oder fallen
  nachweisbar auf das PHP-Serverlog zurueck.
- Nur Admins koennen Status und letzte Ereignisse abrufen.
- Die API akzeptiert keine Pfad-, Filter- oder Cursorparameter.
- Die Antwort enthaelt hoechstens 100 Ereignisse und keine Stacktraces.
- Fehlende oder kaputte Logs legen den Adminbereich nicht lahm.
- Provider-Access-Logs bleiben ausserhalb der Anwendung.
- Betrieb, Aufbewahrung und SSH-Eskalationsweg sind dokumentiert.

## 12. Spaeter nur bei nachgewiesenem Bedarf

Folgende Erweiterungen erhalten bewusst noch keinen Umsetzungstermin:

- Filter nach Level oder Ereignis;
- Zeitraumabfragen und Cursor-Pagination;
- Fehlerfingerprints und Gruppierung;
- Diagramme und Kennzahlen;
- Provider-Access-Log-Auswertung;
- Beilagenjournal im Betriebsprotokoll;
- Export oder Download;
- externe Fehlerdienste wie Sentry.

Ein Bedarf gilt als nachgewiesen, wenn die letzten 100 Ereignisse wiederholt
nicht fuer eine Diagnose ausreichen oder ein konkreter wiederkehrender
Betriebsfall mit der einfachen Ansicht nicht geloest werden kann.
