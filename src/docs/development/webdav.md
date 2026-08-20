# WebDAV-Speicher wieder in Betrieb nehmen

Stand: 15. August 2026 · Datenmodell v2 · **Produktiv seit 15.08.2026.**
Alle acht Phasen sind umgesetzt und abgenommen, Phase 5 (Umschalten) zuletzt.
Am Server bestätigt: `config/storage.profile.php` steht auf `'remote'`,
`cloud.txt` existiert dort nicht mehr. Das Dokument bleibt als
Umsetzungsprotokoll und Abnahmereferenz erhalten.

Ziel: Die Beilagen (Bilder und PDF) liegen im World4You-WebDAV-Speicher statt
im Webspace, und hochgeladene Bilder werden vor der Ablage auf eine sinnvolle
Größe gebracht, damit die 10 GiB möglichst lange reichen.

---

## 1 · Der Speicher ist geprüft

Am 14.08.2026 direkt gegen den Zugang getestet. Die Cloud ist Nextcloud-basiert
(`/remote.php/dav/files/<benutzer>/`).

| Prüfung | Ergebnis |
|---|---|
| `PROPFIND` Quota (RFC 4331) | unterstützt — 10.737.099.055 Bytes frei (**10,0 GiB**), 319.185 belegt |
| `MKCOL` / `PUT` / `HEAD` / `MOVE` / `GET` / `DELETE` | 201 / 201 / 200 / 201 / 200 / 204, zweites DELETE 404 |
| `PROPFIND` mit `Depth: 1` | 207 |
| `PROPFIND` mit `Depth: infinity` | **412 — „Depth infinity not supported“** |
| Übertragung 800 KiB | GET ≈ 0,68 s, PUT ≈ 1,07 s (vom Arbeitsplatz) |
| Rekursive Auflistung über 3 Ebenen | 4 Anfragen, **1,9 s** |

Der komplette Upload-Ablauf der Anwendung (PUT auf `.tmp` → MOVE auf den
Endnamen) läuft damit gegen World4You. Alle Statuscodes decken sich mit dem,
was `src/api/src/storage/webdav.php` erwartet.

**Gegencheck am 14.08.2026 nach dem Phase-3-Deployment:** Die erste
Live-Antwort enthielt `mode: remote` und einen WebDAV-Status 401. Damit war die
Ablage bereits vor Phase 5 unbeabsichtigt auf den Fernspeicher geschaltet:
Auf der Bestandsinstallation fehlte `storage.profile.php`, sodass der
Kompatibilitaetsrueckfall dem produktiven DB-Profil `remote` folgte. In diesem
Zustand waeren Uploads gescheitert und Vollbackups haetten lokale Beilagen
ausgelassen.

**Behoben und produktiv verifiziert am 14.08.2026:** Die vom Build erzeugte
`config/storage.profile.php` mit `return 'local';` wurde einmalig gezielt
hochgeladen. Der geschuetzte Live-Endpunkt antwortete danach mit HTTP 200,
`ok: true` und `mode: local`; GD, EXIF und WebP meldeten weiterhin `ready`.
Uploads und Vollbackups verwenden damit bis zur bewussten Phase-5-Umschaltung
wieder die lokale Ablage. Die Deployment-Doku weist diese Ausnahme fuer
Bestandsinstallationen nun ausdruecklich aus.

Der 401 ist erst nach diesem Rueckschalten wieder ein reiner Phase-5-Befund:
Vor der bewussten Remote-Umschaltung sind die Zugangsdaten beziehungsweise
deren Gueltigkeit neu zu pruefen. Die unten gemessenen PHP-Grenzen und
Bildfunktionen stammen aus derselben Live-Antwort und sind davon unabhaengig
gueltig.

Die letzte Zeile ist die wichtigste Zahl im ganzen Dokument: **rund 0,5 s je
Verzeichnis.** Ein Bestand mit 200 Exponaten braucht über 200 Anfragen allein
zum Auflisten — deshalb hat jede Auflistung eine Frist, und deshalb ist der
Lesecache in Phase 4 keine Kür.

Die Zugangsdaten stehen in `src/config/webdav.remote.php`. `cloud.txt` ist
inzwischen in `.gitignore` aufgenommen und vom Webspace geloescht. Die
Zugangsdaten standen frueher in Git und wurden vor dem Produktivstart rotiert.
Der exakte Abgleich vom 20.08.2026 fand das aktuelle WebDAV-Passwort weder als
Klartext noch URL- oder Base64-kodiert in der lokal erreichbaren Git-Historie.

---

## 2 · Stand der Umsetzung (14.08.2026)

### `listFiles()` steigt rekursiv ab

Ein einzelnes `PROPFIND` mit `Depth: infinity` lehnt Nextcloud grundsätzlich
ab. Die Methode steigt jetzt Verzeichnis für Verzeichnis mit `Depth: 1` ab und
nimmt eine Frist entgegen, ab der sie zurückgibt, was sie hat. Gegen die echte
Cloud verifiziert: findet die Testdateien unter
`beilagen/000/000001/<uuid>.jpg` — genau in der Form, die `BeilagenPruefer`
mit `relativer_pfad + dateiname` vergleicht. Eine abgelaufene Frist bricht
sofort ab, ein unbekanntes Verzeichnis liefert eine leere Liste statt eines
Fehlers.

### Aufräumen ohne Cronjob

Der Vertrag beim Provider erlaubt keinen Cronjob, ohne SSH gibt es auch keine
Kommandozeile. Damit fehlte die einzige Instanz, die jemals eine Datei aus dem
Speicher entfernt: Das Löschen in der Oberfläche setzt nur `deleted_at`, und
die Wartungsanzeige war ausdrücklich ein reiner Bericht. Ohne Gegenmaßnahme
wäre der Verbrauch monoton gestiegen — jedes gelöschte Bild hätte für immer
Platz belegt.

Neu ist deshalb `POST /api/v1/admin/wartung-ausfuehren` mit einem Knopf im
Wartungspanel. Er führt genau das aus, was der Nachtlauf im Aufräumteil tat:

- abgelaufene Beilagen endgültig löschen (30 Tage nach dem Löschen)
- Zwischendateien abgebrochener Uploads entfernen (älter als 24 h)
- Dateien ohne Eintrag über die Prüfsumme zuordnen oder in Quarantäne stellen
- Einträge ohne Datei als fehlend markieren

Absicherungen: nur Admin, CSRF-pflichtig, nur POST (der lesende Pfad bleibt
GET), Bestätigungsdialog, und ein Zeitbudget unter `max_execution_time`
(höchstens 60 s). Läuft die Zeit aus, meldet die Antwort `abgebrochen: true`.

Dasselbe Budget gilt inzwischen auch für den **lesenden** Bericht: Gegen einen
Fernspeicher kostet jedes Verzeichnis eine eigene Anfrage, und schon das
Öffnen des Wartungspanels konnte sonst in die Laufzeitgrenze laufen — dann
erschien auch der Aufräumknopf nicht. Der Bericht weist jetzt aus, wenn er
nicht zu Ende kam, und der Knopf bleibt gerade dann erreichbar, wenn die
Prüfung unvollständig war oder der Speicher nicht antwortete. Ist
`max_execution_time` so knapp, dass kein sinnvoller Abstand bleibt (< 20 s),
lehnt der Lauf mit `runtime_too_short` ab, statt ins offene Messer zu laufen.

### Liegengebliebene Uploads werden nicht mehr gelöscht

Beim Prüfen fiel ein Datenverlust auf, der älter ist als dieser Plan: Scheitert
der abschließende MOVE eines Uploads, bleibt die **fertige** Datei unter
`<endname>.tmp` liegen, während der Eintrag schon auf den Endnamen zeigt und
als `datei_fehlt` markiert wird. Der Prüfer behandelte jede `.tmp` ausschließlich
als Uploadrest und löschte sie nach 24 Stunden — die Zuordnung über die
Prüfsumme war für sie unerreichbar. Nachgestellt und bestätigt: Der Befund
lautete `alte_tempdatei → loeschen`, obwohl die Prüfsumme exakt zum vermissten
Eintrag passte. Der neue Aufräumknopf machte diesen Verlust erstmals mit einem
Klick aus der Oberfläche auslösbar.

Jetzt prüft der Lauf vor der 24-Stunden-Regel, ob eine `.tmp` zu einem
vermissten Eintrag gehört: Der **Name** sagt, wohin sie gehört, die
**Prüfsumme** sagt, ob sie vollständig ist. Nur wenn beides stimmt und am
Zielort nichts liegt, wird sie befördert (`upload_unvollendet`) und der Eintrag
entmarkiert. Eine mittendrin abgebrochene Übertragung hat denselben Namen, aber
nicht denselben Inhalt — sie fällt weiter unter die Löschregel. Beide Fälle
sind als Integrationstest festgehalten.

Beim Batching war eine Falle zu umgehen: Der Sollbestand aus der Datenbank
wird **vollständig** aufgebaut, bevor der erste Speicherzugriff erfolgt, und
die Suche nach verwaisten Dateien läuft nur nach einem vollständigen
Durchgang. Andernfalls hätte ein Abbruch zur Unzeit gültige Beilagen in die
Quarantäne verschoben, weil ihre Datenbankzeilen noch nicht gelesen waren.

**Verifiziert:** PHP-Lint sauber, Integrationstest grün, 121 Frontend-Tests
grün, und end-to-end gegen die laufende API — GET auf den Schreibpfad 405,
POST ohne Anmeldung 401, POST ohne CSRF-Token 403, POST auf den lesenden Pfad
405. Eine drei Tage alte Zwischendatei wurde im Bericht als „loeschen“
gemeldet und blieb liegen, im Lauf als „geloescht“ gemeldet und war weg; der
Vorgang steht im Journal.

### Phase 0 begonnen: die Läufe setzen fort

Der frühere Blocker ist im ersten Phase-0-Schnitt beseitigt: Schreibende Läufe
sichern ihren Zustand atomar in `uploads/.wartung-cursor.json`. Die
Datenbankphase merkt sich die letzte vollständig bearbeitete Beilagen-ID. Die
Storagephase hält sowohl die offene Verzeichniswarteschlange als auch bereits
gelistete, aber noch nicht bearbeitete Dateien fest. Der nächste Klick setzt
dort fort; nach einem vollständigen Zyklus wird die Cursor-Datei entfernt.
Ein Verlust der Datei ist unkritisch und startet den sicheren Zyklus von vorn.

Erschwerend: Der teuerste Schritt je Zeile ist `checksum()`, bei WebDAV ein
vollständiger Download. Bei 100 Beilagen à 0,7 s ist ein 60-Sekunden-Budget
bereits ausgeschöpft.

Umgesetzt:

- [x] `listFiles()` gibt statt einer stillschweigend gekürzten Liste explizit
  `{files, complete, cursor}` zurück.
- [x] Der Lauf merkt sich den Fortschritt — letzte geprüfte Beilagen-ID und
  offenes Verzeichnis — und setzt dort auf.
- [x] Gleichzeitige schreibende Läufe werden über eine Lockdatei abgewiesen;
  der Admin-Endpunkt antwortet dann mit `maintenance_in_progress` (409).
- [x] Cursor und Lock sind technische Dateien und werden nicht ins lokale
  Vollbackup aufgenommen.
- [x] Unabhängig davon: im Regellauf `PROPFIND`-Größenvergleich statt Volldownload
  (Befund 4 unten), das senkt die Kosten je Zeile um ein Vielfaches.

**Cursor-Ablage.** Wie geplant liegt der Zustand neben dem Journal unter
`uploads/.wartung-cursor.json`; geschrieben wird über eine temporäre Datei und
atomisches Umbenennen. `uploads/.wartung-cursor.lock` verhindert parallele
Läufe. Beides sind keine Fachdaten und beide Dateien bleiben aus dem Backup.
`uploads/` muss deshalb auch im Cloud-Betrieb schreibbar bleiben.

**Bisherige Abnahme:** Ein Integrationstest erzwingt mit drei Beilagen und
verzögerten Prüfsummen ein zu kleines Ein-Sekunden-Budget. Der erste Lauf endet
mit einer mittleren ID, der zweite beendet den Zyklus, und jede Datei wurde
genau einmal geprüft. Zusätzlich geprüft: paralleler Lock, atomare Datei,
explizit unvollständige lokale Auflistung mit Fortsetzung und Backup-Ausschluss.
Die reale WebDAV-Warteschlange ist implementiert, der gezielte Abbruchtest
gegen World4You bleibt vor Abschluss von Phase 0 offen.

**Nachschärfung nach Review:** Der Test erzwingt jetzt zusätzlich einen
unvollständigen `listFiles()`-Batch und verteilt dessen `pending_files` über
drei vollständige `pruefen()`-Aufrufe. Der große Traversalzustand wird nur
einmal je Listen-Batch gespeichert; pro behandelter Datei wird separat nur
`{batch_id, pending_index}` atomar fortgeschrieben. Ein unbudgetierter
CLI-Vollauf verwirft nach dem Lock einen alten Web-Cursor und prüft garantiert
wieder ab der ersten Datenbankzeile. Auch dieser Fall sowie das genau einmalige
Fortschalten jeder offenen Datei sind lokal getestet.

**Race beim Befördern.** Zwischen `exists($ziel)` und dem `move()` können zwei
gleichzeitige Läufe (zwei Admins, oder Oberfläche und Kommandozeile) dieselbe
`.tmp` finden. Geprüft: Überschrieben wird dabei **nichts** — WebDAV wehrt den
zweiten Versuch über `Overwrite: F` mit 412 ab, und lokal findet `rename()` die
Quelle nicht mehr, weil der erste Lauf sie bereits verschoben hat. Auch die
Meldung nach einem solchen unklaren Ergebnis ist jetzt korrekt behandelt:

- [x] Schlägt der MOVE fehl, Quelle und Ziel erneut prüfen. Ist das Ziel
      vorhanden und die Quelle verschwunden, ist die atomare Beförderung
      erfolgreich und nicht als Verlust zu melden. Dieselbe Prüfung deckt den
      Fall ab, dass ein MOVE gelang und nur die Antwort verlorenging (Befund 5).
- [x] Race-Test: Ziel zwischen Prüfung und MOVE entstehen lassen; erwartet wird
      weder ein Überschreiben noch ein gemeldeter Verlust.

`WebDavStorage::move()` wiederholt nun transiente cURL-, 408-, 429- und
5xx-Fehler. Nach einem unklaren Ergebnis wird zuerst der Zustand abgeglichen:
Ziel vorhanden und Quelle verschwunden gilt als bereits erfolgreich
abgeschlossene atomare Beförderung; sind Ziel und Quelle gleichzeitig
vorhanden, bleibt es eine echte Kollision. `Overwrite: F` verhindert weiterhin
jedes Überschreiben. Der deterministische HTTP-Test deckt Wiederholung nach
503, verlorene Erfolgsantwort ohne zweiten MOVE und eine 412-Kollision ab. Der
absichtlich provozierte Fehler gegen World4You bleibt als betriebliche Abnahme
vor der Umschaltung offen.

Der Nachtlauf bleibt als Werkzeug für die lokale Docker-Umgebung bestehen. Sein
Backup-Teil ist durch die Sicherungen im Adminbereich abgedeckt.

---

## 3 · Befunde und aktueller Status

| Nr. | Befund | Ort | Folge |
|---|---|---|---|
| 1 | **Erledigt in Phase 1:** eigenes Speicherprofil | `storage.php` | `MUSEUM_STORAGE_PROFILE` und `storage.profile.php` schalten die Ablage unabhaengig von der Datenbank; alte Installationen behalten den bisherigen Rueckfall. |
| 2 | **Erledigt in Phase 2:** serverseitige Bildverarbeitung | `bildkompression.php`, `beilagen.php` | Abmessungen, Zielgröße, EXIF, Alpha sowie Pixel- und Speichergrenzen werden vor der Ablage behandelt. |
| 3 | **Erledigt in Phase 4:** ETag und lokaler Lesecache | `beilagen.php`, `MedienCache.php` | Conditional GET liefert 304; erneute 200-Antworten kommen nach dem ersten Abruf aus dem begrenzten lokalen Cache. |
| 4 | **Erledigt in Phase 6:** Metadaten-Regellauf mit Prüfsummen-Stichprobe | `BeilagenPruefer.php`, `webdav.php` | Existenz und Größe kommen aus PROPFIND; nur die rotierende Stichprobe beziehungsweise `--vollpruefung` lädt Inhalte. |
| 5 | **Erledigt vor Phase 5:** `move()` sicher wiederholen | `webdav.php` | Transiente Fehler werden wiederholt; ein bereits ausgeführter MOVE und eine echte Zielkollision werden anhand von Quelle und Ziel unterschieden. |
| 9 | **Erledigt in Phase 6:** cURL-Timeout folgt der Restfrist | `BeilagenPruefer.php`, `webdav.php` | Metadaten-, Existenz-, Listen- und Prüfsummenzugriffe erhalten die absolute Wartungsfrist; cURL verwendet höchstens die verbleibenden Millisekunden. |
| 6 | **Erledigt vor Phase 5:** Vollbackup enthält im Remote-Betrieb keine Dateien | `admin/index.php`, `backup.php`, `helpContent.tsx` | Die Hilfe unterscheidet jetzt ausdrücklich: lokale Ablage enthält Beilagen im ZIP, WebDAV-Beilagen werden getrennt als versionierter Speicher-Snapshot gesichert. |
| 7 | **Erledigt in Phase 2:** GD kann WebP | `docker/backend/Dockerfile` | Container mit `libwebp-dev` und `--with-webp` gebaut und getestet. |
| 8 | **Erledigt in Phase 2:** Konfiguration und Doku bereinigt | `src/docs/api/api.md`, `ROADMAP.md` | Nur die tatsächlich implementierten `MUSEUM_IMAGE_*`-Variablen sind dokumentiert. |

---

## 4 · Speicherverbrauch

| Ablage je Bild | Bilder in 10 GiB |
|---|---|
| heute, unkomprimiertes Handyfoto (~6 MB) | ~1.700 |
| lange Kante 2400 px, Zielgröße 800 KiB | ~12.500 |
| lange Kante 1800 px, Zielgröße 500 KiB | ~20.000 |

Der Vorschlag zielt auf **2400 px / 800 KiB**. Weil es keinen Altbestand gibt,
gilt die Einstellung ab dem ersten Upload für alles — es entsteht nie ein
gemischter Bestand. Genau deshalb sollte die Kompression **vor** der ersten
echten Erfassung stehen.

---

## 5 · Phasenplan

### Phase 1 · Speicherprofil vom Datenbankprofil trennen

**Umgesetzt am 14.08.2026.** Datenbank und Beilagenablage lassen sich jetzt
getrennt schalten. Neue Konfigurationen verwenden die folgende Reihenfolge;
der abschliessende Rueckfall erhaelt das Verhalten bestehender Installationen:

- [x] Eigene Profilfunktion in `storage.php`, Reihenfolge:
      `MUSEUM_STORAGE_PROFILE` → `config/storage.profile.php` → Rückfall auf
      das bisherige Verhalten (hält bestehende Installationen lauffähig).
- [x] `storage.profile.example.php` versionieren, echte Datei in `.gitignore`.
- [x] Buildschritt und `docker-compose.yml` nachziehen, Default `local`.

Der Provider-Build setzt weiterhin nur die Datenbank automatisch auf
`remote`, die Medienablage aber explizit auf `local`. So kann die
Produktivdatenbank bereits laufen, waehrend WebDAV getestet oder bei einer
Stoerung wieder abgeschaltet wird. Erst Phase 5 stellt
`config/storage.profile.php` bewusst auf `remote`.

**Abnahme:** Ein isolierter Integrationstest prueft ENV-vor-Datei, die
Unabhaengigkeit vom DB-ENV, den Legacy-Rueckfall, unbekannte Werte mit sicherem
`local`-Ergebnis sowie die tatsaechliche Auswahl von `LocalStorage` und
`WebDavStorage`. Der Produktionsbuild wird zusaetzlich darauf geprueft, dass
`db.profile.php = remote` und `storage.profile.php = local` entstehen.
PHP-Lint ueber den gesamten Quellbaum, Sicherung (50 Tabellen/4 Views),
Beilagen, Wartungs-Cursor, Produktionsbuild und 123 Frontend-Tests sind gruen.
Eine Review-Nachschärfung behandelt auch eine vorhandene, aber unbrauchbare
`storage.profile.php` sicher als `local`, statt danach unbemerkt auf ein
moeglicherweise entferntes DB-Profil zurueckzufallen. Der bewusst manuelle
Umschaltpunkt fuer Phase 5 bleibt unveraendert.

### Phase 2 · Bildkompression beim Upload

**Umgesetzt am 14.08.2026.** `bildkompression.php` verarbeitet Bilder jetzt
vor der Ablage und liefert den tatsaechlichen Pfad, MIME-Typ, die Bytegroesse,
Abmessungen und den Aenderungsstatus zurueck. Der Upload berechnet Endung,
Pruefsumme, Dublette und Datenbankwerte erst aus diesem Ergebnis. Das eigene
Tempfile liegt sowohl bei lokalem Verschieben als auch bei WebDAV-Kopieren in
einem `finally`-geschuetzten Abschnitt; Decode-/Encode-/Storage-Fehler lassen
keine Kompressionsdatei in `/tmp` zurueck.

Die Schutzschicht liest Abmessungen vor GD, lehnt mehr als 40 Millionen Pixel
ab und vergleicht eine konservative Arbeitsspeicherschaetzung mit dem noch
freien `memory_limit`. Fuer Hosting-Sonderfaelle ist das Budget mit
`MUSEUM_IMAGE_MEMORY_BUDGET_BYTES` enger einstellbar. EXIF-Orientierung wird
vor dem Skalieren angewandt. JPEG und undurchsichtige PNG werden JPEG,
transparente PNG bleiben PNG, WebP bleibt inklusive Alpha WebP, GIF und PDF
bleiben bytegleich. Ohne GD beziehungsweise EXIF lehnt die API bei aktiver
Kompression betroffene Uploads sichtbar ab; fehlendes WebP wird gemaess dem
festgelegten Rueckfall unveraendert durchgereicht. `webdav-health` weist alle
drei Faehigkeiten auch im lokalen Modus aus.

**Verifiziert:** PHP-Lint fuer alle geaenderten Dateien; neuer isolierter Test
fuer Querformat, EXIF-Drehung, Alpha-PNG, PNG-zu-JPEG, transparentes WebP,
animiertes GIF, PDF, defekte Daten sowie Pixel- und Speichergrenze; bestehender
Beilagen-Integrationstest; echter Multipart-HTTP-Upload mit Abgleich von
Endung, MIME, Abmessungen, Dateigroesse und SHA-256. Der Backend-Container
wurde mit `libwebp-dev`/`--with-webp` neu gebaut, alle genannten Tests sind
gruen.

**Nachpruefung:** Die bestaetigten Abnahme-Findings hielten stand. Beim
zusaetzlichen Randfall-Audit wurden zwei Luecken geschlossen: Die
Pixelobergrenze greift jetzt auch fuer unveraenderte GIFs und bei gesetztem
Kompressions-Notschalter; `MUSEUM_MAX_UPLOAD_BYTES=0` deaktiviert die
Originalgroessengrenze nun tatsaechlich, statt wegen PHPs falsy-String
unbemerkt auf 25 MiB zurueckzufallen. Beide Faelle sind als Regressionstest
festgehalten.

Eine zweite Review-Runde hat vier kleinere Phase-2-Luecken geschlossen: Die
JPEG-Qualitaetsschleife wird jetzt mit einem detailreichen Bild und erzwungen
kleinem Ziel gegen eine reine Startqualitaets-Kodierung getestet;
Bildverarbeitungsfehler erscheinen in der Beilagenoberflaeche auf Deutsch;
die Dockerdiagnose weist fehlendes WebP weiterhin aus, setzt den Gesamtstatus
aber nicht mehr auf Fehler, weil der festgelegte Rueckfall WebP unveraendert
durchreicht; und der Tempfile-`finally` beginnt nun direkt nach erfolgreicher
Kompression, sodass auch unerwartete DB-, UUID- und Journal-Exceptions
aufraeumen.

Neue Datei `src/api/src/bildkompression.php`:

```php
/**
 * @return array{path: string, mime: string, bytes: int, width: int,
 *               height: int, changed: bool}
 */
function museum_bild_verkleinern(string $quelle, string $mime): array
```

| Fall | Behandlung |
|---|---|
| JPEG, PNG ohne Transparenz | auf lange Kante begrenzen, als JPEG neu kodieren |
| PNG **mit** Transparenz | nur skalieren, als PNG bleiben |
| WebP | nur wenn `function_exists('imagewebp')`, sonst unverändert |
| GIF | unverändert — GD zerstört Animationen |
| PDF | nicht komprimieren (kein Ghostscript), nur Größengrenze |

Schutzregeln, ohne die die Funktion im Betrieb umfällt:

- **Speicherabschätzung vor dem Dekodieren.** GD hält das Bild unkomprimiert:
  Breite × Höhe × 4 Bytes, ein 24-MP-Foto sind ~96 MB. Der Container hat
  256 MB, Shared Hosting oft 128 MB. Also `getimagesize()` zuerst, Bedarf
  rechnen, und bei Überschreitung sauber ablehnen statt mit einem Fatal Error
  mitten im Upload zu sterben. Die Rechnung muss **Quell- und Zielbild
  gleichzeitig** ansetzen, dazu einen Aufschlag für Rotation und
  GD-Verwaltung — Breite × Höhe × 4 allein ist zu optimistisch.
- **Pixelobergrenze** gegen manipulierte Bilder mit absurden Abmessungen
  (Dekompressionsbombe), unabhängig von der Dateigröße.
- **Die Maximalabmessung gilt immer** — auch wenn die Datei schon unter der
  Zielgröße liegt. Ein 6000-px-Bild mit 700 KiB muss verkleinert werden.
- **`finally` für die Temporärdatei.** `LocalStorage::putFile()` verschiebt
  die Quelle, `WebDavStorage::putFile()` kopiert sie nur — im Cloud-Betrieb
  bleibt die komprimierte Datei sonst liegen und füllt `/tmp` des Webspace.
- **Definiertes Verhalten bei Decode-/Encode-Fehlern:** verständliche Meldung,
  kein halb geschriebenes Ergebnis, kein Datensatz ohne Datei.
- EXIF-Orientierung vor dem Skalieren auswerten, sonst liegen
  Hochformataufnahmen nach dem Re-Encode quer.

| Variable | Default | Bedeutung |
|---|---|---|
| `MUSEUM_IMAGE_MAX_EDGE_PX` | `2400` | längere Bildkante |
| `MUSEUM_IMAGE_TARGET_BYTES` | `819200` | angestrebte Dateigröße (800 KiB) |
| `MUSEUM_IMAGE_JPEG_QUALITY_START` / `_MIN` | `82` / `60` | Qualitätsfenster |

**Die Zielgröße ist weich, keine Garantie.** Ein sehr detailreiches Motiv kann
bei Qualität 60 darüber bleiben. Das ist bewusst so: Eine harte Grenze hieße,
entweder unter jede vertretbare Qualität zu gehen oder den Upload abzulehnen —
beides ist für ein Archiv schlechter als eine Datei, die etwas größer ausfällt.
Die Kompression weist die erreichte Größe aus, und die Abnahme prüft „deutlich
verkleinert“, nicht eine feste Obergrenze. Die **Maximalabmessung** dagegen
gilt hart.
| `MUSEUM_IMAGE_COMPRESSION` | `1` | Notschalter |
| `MUSEUM_MAX_UPLOAD_BYTES` | `26214400` | bleibt; gilt für die Originaldatei |

**Reihenfolge im Upload-Endpunkt ändern** (`beilagen.php:107-152`): Größe,
Prüfsumme, Endung und MIME müssen **nach** der Kompression bestimmt werden,
sonst passen die Werte in `exponat_beilage` nicht zur abgelegten Datei und der
Konsistenzlauf meldet ab dem ersten Upload `pruefsummenabweichung`.

- [x] `docker/backend/Dockerfile`: `libwebp-dev` und `--with-webp`.
- [x] Tests: Querformat, EXIF-Drehung, PNG mit Alpha, animiertes GIF, bereits
      kleines aber großformatiges Bild, PDF, beschädigte Datei, Bild jenseits
      der Speichergrenze.
- [x] `src/docs/api/api.md` und ROADMAP von den toten Variablen bereinigen.

**Kein stilles Durchreichen bei fehlendem GD.** Wenn Speichersparen ein
Betriebsziel ist, darf ein Webspace ohne GD nicht unbemerkt unkomprimierte
Dateien annehmen. GD, EXIF und WebP gehören in den Health-Check — nicht über
ein öffentlich erreichbares `phpinfo()`, sondern als Feld in
`admin/webdav-health` oder einem eigenen `admin/umgebung`.

**Die clientseitige Vorverkleinerung entfällt.** Sie macht die Prüfsumme
browserabhängig: Chrome und Firefox erzeugen aus demselben Foto verschiedene
Bytes, und die Duplikaterkennung (`beilagen.php:125`) greift nicht mehr.

### Phase 3 · PHP-Grenzen des Providers klären

**Abgeschlossen am 14.08.2026.** Der geschuetzte Endpunkt `admin/webdav-health`
liefert jetzt die Roh- und Bytewerte von `upload_max_filesize`,
`post_max_size` und `memory_limit`, die Laufzeitgrenze sowie die effektive
Uploadgrenze aus PHP- und Anwendungskonfiguration. Damit lassen sich die
Providerwerte ohne SSH und ohne oeffentliches `phpinfo()` feststellen.

- [x] Die ausgegebenen Werte nach dem World4You-Deployment abrufen und hier
      festhalten.
- [x] `UPLOAD_ERR_INI_SIZE` und `UPLOAD_ERR_FORM_SIZE` als
      `request_too_large` (413) mit wirksamer Grenze melden.
- [x] Den Sonderfall behandeln, dass PHP bei ueberschrittenem `post_max_size`
      `_POST` und `_FILES` vollstaendig leert: `CONTENT_LENGTH` fuehrt dann zu
      413 statt zum irrefuehrenden `missing_file`.
- [x] Teilupload, fehlendes Tempverzeichnis, Schreibfehler und Ablehnung durch
      eine PHP-Erweiterung mit eigenen, deutsch uebersetzten Fehlern melden.

**Lokale Abnahme:** Parser fuer PHP-Groessen, effektive Mindestgrenze,
POST-Grenzfall und alle relevanten `UPLOAD_ERR_*`-Zweige sind isoliert
getestet. Der HTTP-Durchstich prueft, dass der nur fuer Admins erreichbare
Health-Endpunkt die PHP-Limits tatsaechlich ausliefert. Ein zweiter temporaerer
PHP-Server mit `post_max_size=1M` und `upload_max_filesize=512K` weist zudem
beide 413-Zweige mit echten Multipart-Uploads von 2 MiB beziehungsweise
700 KiB end-to-end nach. Diagnose und Durchsetzung lesen den
`MUSEUM_MAX_UPLOAD_BYTES`-Default aus derselben zentralen Funktion. Offen
blieb danach nur die Messung der konkreten Providerwerte.

**Produktive Messung:** Die authentifizierte Live-Abfrage gegen
`meuse24.info/archiv` ergab:

| Grenze | Providerwert | Bytes |
|---|---:|---:|
| `upload_max_filesize` | 60M | 62.914.560 |
| `post_max_size` | 128M | 134.217.728 |
| `memory_limit` | 256M | 268.435.456 |
| `max_execution_time` | 120 s | — |
| `MUSEUM_MAX_UPLOAD_BYTES` | 25 MiB | 26.214.400 |
| effektive Uploadgrenze | 25 MiB | 26.214.400 |

Damit liegt keine PHP-Grenze unter dem Anwendungslimit; ein Upload bis 25 MiB
kommt bei PHP an und wird von der Anwendung kontrolliert behandelt. GD, EXIF
und WebP sind beim Provider vorhanden, die Bildverarbeitung meldet `ready`.
Beim ersten Aufruf war der Gesamt-Healthstatus wegen des separaten
WebDAV-401 noch 503. Nach dem gezielten Upload des lokalen Speicherprofils ist
der Live-Healthstatus HTTP 200 mit `ok: true` und `mode: local`.

### Phase 4 · Auslieferung entlasten

**Umgesetzt am 14.08.2026.** Die empfohlene Strategie ist verbindlich:
`Cache-Control: private, no-cache` mit starkem SHA-256-ETag und einem
serverseitigen Lesecache. Der Browser validiert jeden Abruf, waehrend der
Webserver bei unveraendertem Inhalt mit 304 antwortet und bei einem erneuten
200 die Bytes aus dem lokalen Cache liefert.

- [x] **Cache-first statt Durchreichen.** Die Datei wird in eine temporäre
      Datei beziehungsweise den Lesecache geladen und **erst danach**
      ausgeliefert. Direktes Streamen per `CURLOPT_WRITEFUNCTION` verbietet
      sich: Sobald das erste Byte beim Client ist, lässt sich der HTTP-Status
      nicht mehr korrigieren, ein später WebDAV-Fehler nicht mehr melden und
      ein Fehlerkörper der Gegenstelle würde als Bild ausgeliefert. Der heutige
      Puffer in `php://temp` wartet zwar auf den vollständigen Download und ist
      auch nicht zwingend im RAM — er kostet aber jedes Mal die volle
      Übertragung.
- [x] Lesecache unter `uploads/.cache/`, begrenzt durch
      `MUSEUM_MEDIA_CACHE_BYTES` (Vorschlag 512 MB, `0` = aus), älteste
      Einträge zuerst. Reine Kopie: gehört in `.gitignore`, nicht ins Backup.
- [x] Caching-Strategie **eindeutig festlegen** — die beiden Wege schließen
      einander aus:
      - `private, no-cache` + ETag: Der Browser fragt jedes Mal nach und
        bekommt ein 304. Die Anfrage kostet Latenz, aber keine Bytes, und eine
        gelöschte Beilage verschwindet sofort.
      - `private, max-age=…, immutable`: Der Browser fragt gar nicht erst
        nach — dann gibt es auch **kein** 304, und die Abnahme muss „kein
        erneuter WebDAV-Zugriff“ lauten. Eine gelöschte Beilage bleibt für die
        Dauer der Frist sichtbar.
      Empfehlung: `no-cache` mit ETag, dazu der serverseitige Lesecache. Das
      hält die Anzeige aktuell und spart trotzdem jede Übertragung.
- [x] ETags korrekt quoten und `If-None-Match` vollständig auswerten: Listen
      mehrerer Tags, schwache Tags (`W/"…"`) und `*`.

Der Storage-Vertrag kann Dateien jetzt vollstaendig in ein lokales Ziel
kopieren. WebDAV wiederholt fehlgeschlagene GETs wie die uebrigen lesenden
Operationen; erst ein kompletter erfolgreicher Download wird atomar im Cache
sichtbar. Ein Cacheeintrag ist ueber die gespeicherte SHA-256-Pruefsumme
adressiert und wird vor jeder Auslieferung validiert. Beschaedigte Kopien
werden verworfen und neu geladen. Das Defaultbudget betraegt 512 MiB;
`MUSEUM_MEDIA_CACHE_BYTES=0` deaktiviert nur die dauerhafte Kopie, nicht das
sichere vollstaendige Zwischenspeichern vor dem ersten Response-Byte. Die
aeltesten Eintraege werden unter Lock zuerst entfernt. `.cache/` ist rein
technisch und aus Vollbackups ausgeschlossen.

**Abnahme:** Der isolierte Integrationstest prueft Miss, Hit ohne zweiten
Storage-Zugriff, Reparatur einer beschaedigten Cachekopie, LRU-Verdraengung,
den deaktivierten Cache sowie starke, schwache, listenfoermige und Wildcard-
ETags. Im HTTP-Durchstich wird nach dem ersten Download die Storage-Quelldatei
absichtlich entfernt: Ein zweiter unbedingter Abruf liefert weiter 200 aus dem
Cache; `If-None-Match` als Liste mit schwachem Treffer und als `*` liefert 304
mit leerem Body. Sicherungs- und Wartungstests belegen den Cache-Ausschluss.

**Nachschärfung nach Review:** Endgültig entfernte Beilagen löschen zugleich
ihre über die Prüfsumme adressierte Cachekopie; fehlt die Storage-Datei
bereits, wird der Cache trotzdem bereinigt. Vor einer 200-Auslieferung wird die
lokale Datei geöffnet. Ein danach auftretender Lesefehler beendet den durch
`Content-Length` prüfbaren Binärtransfer, ohne einen JSON-Fehlerkörper an die
Bilddaten anzuhängen. Die vollständige SHA-256-Validierung bei jedem
Cachetreffer bleibt bewusst erhalten: Sie verhindert die Auslieferung einer
lokal beschädigten Kopie.

**Rechte-Fallback:** Der Cache bleibt eine reine Optimierung. Kann PHP
`uploads/.cache/` wegen Besitzer oder Rechten nicht verwenden, lädt die
Auslieferung vollständig in eine System-Tempdatei und bleibt verfügbar. Neu
angelegte Cachewurzel- und Präfixverzeichnisse werden trotz umask zusätzlich
auf `0775` gesetzt, damit Web- und CLI-Prozesse derselben Gruppe sie gemeinsam
verwenden können. Der Integrationstest erzwingt einen strukturell
unbenutzbaren Cache und läuft zusätzlich als `www-data`.

### Phase 5 · Umschalten

**Blocker — vor diesem Schritt zwingend erledigt:**

1. **Bestand inventarisieren und fachlich freigeben.** Nicht auf die ROADMAP
   stützen: Sie spricht von „Produktivbetrieb seit 2025“, meint damit aber den
   Stand vor dem Datenmodell v2. Maßgeblich ist die Zählung gegen die
   **Produktivdatenbank** und den Cloudordner. Stand der lokalen
   Entwicklungsdatenbank am 14.08.2026: 6 Exponate (5 aktiv), **0 Beilagen**,
   1 Benutzer, alle Datensätze vom 13.08.2026; in der Cloud zwei
   JPG-Testdateien ohne zugehörigen Datenbankeintrag. Ergibt die Zählung beim
   Provider etwas anderes, gilt der Bestand als produktiv und die Löschschritte
   entfallen.
2. **Zugangsdaten rotiert**, `cloud.txt` gelöscht.
3. **Sicherung steht** (Phase 6) — nicht danach.
4. **MOVE-Fehlerfall behandelt** (siehe unten).
5. **Wartungsläufe setzen fort** (Abschnitt 2). Solange jeder Klick wieder von
   vorn beginnt, ist der Aufräumlauf nur bei kleinem Bestand verlässlich — und
   er ist die einzige Instanz, die im Cloud-Betrieb je Speicher freigibt.

Dann:

- [x] Reste in der Cloud entfernen: `museum/exponate/` (Struktur von vor v2)
      und `museum/beilagen/`. Die Anwendung legt die Ordner beim ersten Upload
      selbst an.
- [x] `config/storage.profile.php` auf `'remote'`.
- [x] Hilfetext korrigieren: Die Vollsicherung enthält im Cloud-Betrieb **nur**
      die Datenbank (`helpContent.tsx`).
- [x] Durchstich: hochladen, anzeigen, herunterladen, löschen, Titelbild,
      Duplikat.

**Der MOVE-Fehlerfall braucht eigene Behandlung.** Scheitert schon das PUT,
entsteht kein Datensatz. Scheitert der abschließende MOVE, bleibt absichtlich
ein Eintrag mit `datei_fehlt = 1` zurück (`beilagen.php:174`) — das ist der
häufigere und wichtigere Fall, und ein Test mit falschen Zugangsdaten deckt ihn
nicht ab. Zu klären:

- [x] Eigener Fehlertest, der gezielt den MOVE scheitern lässt — gegen den
      echten Speicher, nicht nur lokal.
- [x] Wiederholung für `move()` ergänzen (Befund 5). Dabei den Fall bedenken,
      dass der erste MOVE gelang und nur die Antwort verlorenging: Ein blinder
      zweiter Versuch mit `Overwrite: F` meldete dann fälschlich einen Fehler.
      Vor der Wiederholung Quelle und Ziel abgleichen.

Wie ein solcher Eintrag wieder gesund wird, ist inzwischen geklärt: Der
Aufräumlauf erkennt die liegengebliebene `.tmp` am Namen, bestätigt sie über
die Prüfsumme und holt die Beförderung nach (Abschnitt 2). Der Upload selbst
sollte den MOVE trotzdem wiederholen, statt den Fehler bis zum nächsten
Wartungslauf stehen zu lassen.

**Provider-Abnahme am 15.08.2026:** Nach bestätigtem Testbetrieb ohne
Echtdaten wurden unter der WebDAV-Wurzel `museum` genau eine alte JPG-Datei
aus `exponate/1/` und zwei Test-JPGs aus `beilagen/000/000001/` entfernt;
beide Präfixe waren in der anschließenden vollständigen Auflistung leer. Das
Produktivprofil meldete danach `mode: remote`, HTTP 207 und 454 ms. Ein
isolierter Durchstich unter einem zufälligen `deployment-test/<id>` belegte
PUT, erfolgreichen MOVE, Download mit identischer SHA-256-Prüfsumme und den
echten Fehlerfall beim Provider: MOVE auf ein vorhandenes Ziel mit
`Overwrite: F` lieferte HTTP 412, Quelle und Ziel blieben erhalten. Sämtliche
Testdateien wurden im `finally` entfernt und die abschließende Auflistung war
leer.

Der Anwendungs-Durchstich ist ebenfalls abgeschlossen: Das Testexponat
`EXP-2026-0003` erhielt ein PNG mit 30.528 Bytes. Upload, Vorschau,
Titelbildauswahl und Download funktionierten im Remote-Profil; die Datei lag
unter dem erwarteten Beilagenpfad und stimmte in Größe und SHA-256 mit dem
Upload überein. Ein zweiter Upload derselben Datei wurde als Duplikat
abgewiesen. Dabei gefundene Frontend-Kosmetik ist behoben: Nach der Auswahl
wird der Dateieingang zurückgesetzt, sodass dieselbe lokale Datei ohne
Seiten-Neuladen erneut gewählt und anschließend fachlich als Duplikat erkannt
werden kann. Die aktualisierte Anwendung wurde am 15.08.2026 per SSH
eingespielt; `config/` und `uploads/` blieben dabei unangetastet. Auf dem
Provider waren danach 48 PHP-Dateien lint-sauber, das Profil weiterhin
`remote` und die Vollprüfung ohne Befund.

### Phase 6 · Sicherung, Überwachung, Betrieb

**Vor Phase 5, nicht danach.**

**Begonnen am 14.08.2026.** Der erste Betriebsschnitt liefert unter
`admin/speicher` die Belegung und bindet sie zusammen mit `webdav-health` in
das Wartungspanel ein. Im Remote-Modus werden `quota-used-bytes` und
`quota-available-bytes` gemaess RFC 4331 direkt per `PROPFIND Depth: 0`
gelesen. Fehlen die Werte, sind sie ungueltig oder ist WebDAV nicht
erreichbar, faellt die Anzeige auf `SUM(exponat_beilage.dateigroesse)` und
standardmaessig 10 GiB Kapazitaet zurueck. Dieser Wert ist sichtbar als
Schaetzung gekennzeichnet, weil er verwaiste Dateien, temporaere Uploads und
Quarantaene nicht kennen kann. Die Warnschwelle liegt in beiden Faellen bei
80 Prozent.

Der zweite Betriebsschnitt entkoppelt die Konsistenzkontrolle vom
Dateivolumen: Der Regellauf liest je aktiver Beilage per `PROPFIND Depth: 0`
Existenz, Bytegrösse und Änderungszeit und vergleicht die Bytegrösse mit der
Datenbank. Nur eine taeglich rotierende Stichprobe von standardmaessig bis zu
zehn vorhandenen Beilagen wird vollstaendig fuer SHA-256 uebertragen. Die Groesse
laesst sich mit `MUSEUM_STORAGE_CHECKSUM_SAMPLE_SIZE` anpassen. Der
CLI-Schalter `beilagen-pruefen.php --vollpruefung` prueft dagegen jede
vorhandene aktive Beilage vollstaendig. Bericht, Nachtlauf und Wartungspanel
weisen aus, wie viele Metadaten- und Inhaltspruefungen der jeweilige Aufruf
tatsaechlich geschafft hat.

Auch das Zeitbudget wirkt jetzt innerhalb einer laufenden WebDAV-Anfrage:
Metadaten-, Existenz-, Listen- und Prüfsummenzugriffe erhalten die absolute
Restfrist, und cURL begrenzt Verbindungs- und Gesamtzeit auf die verbleibenden
Millisekunden. Ein Integrationstest laesst einen PROPFIND absichtlich 1,5 s
haengen und weist den Abbruch bei 150 ms Restzeit nach. Der temporaere
Pruefsummenpuffer wird dabei auch bei Exceptions per `finally` geschlossen.
Erschoepft ein bereits begonnener Zugriff die Frist, wandelt der Prüfer den
Timeout in `abgebrochen: true` um; die betroffene Zeile beziehungsweise
Pending-Datei wird nicht vorgerueckt und beim Folgeaufruf wiederholt. Das gilt
fuer den lesenden Bericht ebenso wie fuer den schreibenden Lauf. Ein echter
Speicherfehler vor Fristablauf bleibt dagegen ein Fehler. Bei der
Groessenpruefung bedeutet `dateigroesse IS NULL` ausdrücklich „unbekannt“ und
nicht null Bytes. Der taegliche Stichprobenschluessel wird einmal je Kandidat
berechnet und danach sortiert.

Die Belegungsanzeige verwendet im lokalen Modus bewusst ebenfalls
`SUM(exponat_beilage.dateigroesse)` gegen
`MUSEUM_STORAGE_CAPACITY_BYTES`. `disk_total_space()` beschreibt auf Shared
Hosting typischerweise die Hostplatte statt des Archiv- oder Webspace-Limits
und würde die 80-Prozent-Warnung damit wertlos machen. Die Anzeige bleibt als
Schätzung gekennzeichnet; Bytewerte mit 1024er-Basis tragen durchgängig die
korrekten Einheiten KiB, MiB und GiB.

- [x] Richtige Sicherungsstrategie statt einfachem Spiegel. Ein wöchentliches
      `rclone sync` überträgt Löschungen und Beschädigungen ins Backup und ist
      damit keine Sicherung. Verlangt sind:
      - versionierte Sicherung oder Snapshots (etwa `rclone --backup-dir` mit
        Datumsordner)
      - festgelegte Aufbewahrungsfrist
      - protokollierter Lauf, dessen Ergebnis jemand sieht
      - **mindestens ein getesteter Restore** aus Datenbankdump *und* passendem
        Dateistand, bevor echte Daten entstehen. Ein Restore mit null Beilagen
        beweist nichts: Für die Probe gehören mindestens ein Bild und ein PDF
        mit zugehörigen Datenbankzeilen angelegt, gesichert, in ein **leeres**
      Ziel zurückgespielt und anschließend über die Prüfsumme verglichen.

  **Umgesetzt:** `speicher-snapshot.php` erzeugt vollständige, voneinander
  unabhängige Stände unter `museum-snapshot-<zeitstempel>`. Datenbankdump und
  Liste der aktiven Beilagen stammen aus demselben konsistenten DB-Lesestand;
  jede referenzierte Datei wird vollständig kopiert und gegen Datenbankgröße
  sowie SHA-256 geprüft. Erst danach wird der Snapshot atomar veröffentlicht.
  Das Manifest protokolliert Tabellen, Views, Größen und Prüfsummen. Standard
  sind 90 Tage Aufbewahrung; entfernt werden ausschließlich eigene, korrekt
  benannte Snapshotordner mit Manifest. `snapshot-bereitstellen.php` akzeptiert
  nur ein leeres Ziel und prüft alle Dateien erneut. Der Integrationstest hat
  `database.sql` tatsächlich in eine leere MariaDB importiert und ein PNG sowie
  ein PDF anhand der wiederhergestellten Datenbankprüfsummen verifiziert.
  Jeder gestartete Lauf schreibt vor der eigentlichen Arbeit ein eigenes
  `snapshot-lauf-*.json` und aktualisiert es atomar mit `ok` oder `error`;
  dadurch bleiben auch verworfene Versuche sichtbar. Erfolgs- und Fehlerlogs
  unterliegen derselben sicheren 90-Tage-Rotation. Einen gar nicht gestarteten
  Termin kann nur die noch festzulegende externe Erinnerung erkennen.
- [x] Konsistenzlauf für den Fernspeicher: im Regellauf Vorhandensein und
      Größe über `PROPFIND` vergleichen. Das erkennt fehlende Dateien, aber
      **keine stillen Inhaltsänderungen bei gleicher Länge** — deshalb
      zusätzlich eine Stichprobe voller Prüfsummen je Lauf und ein
      expliziter vollständiger Prüflauf. Implementiert sind Stichprobe und
      `--vollpruefung`.
- [x] Betrieblichen Zeitplan fuer den vollstaendigen Prüflauf zusammen mit
      der Sicherungsplanung aktivieren. Der erste manuelle Lauf ist
      protokolliert und geprüft.
      **Zeitplan und Runner sind vorbereitet:** Samstag 20:00 Uhr wird ein
      versionierter Snapshot erzeugt; am ersten Samstag des Monats folgt
      zusätzlich `--vollpruefung`. Der wöchentlich geplante `-Mode auto`
      wählt beide Varianten überschneidungsfrei.
      `run-storage-maintenance.ps1` schreibt für jeden gestarteten Ablauf
      atomar `backups/betrieb/speicherbetrieb-*.json`
      und liefert bei einem fehlgeschlagenen Schritt Exit-Code 1 sowie bei
      vollständig geprüften, aber auffälligen Beilagen Exit-Code 2. `-PlanOnly`
      zeigt die exakten Docker-Kommandos ohne externen Zugriff. Der erste
      echte Remote-Lauf erfolgte am 15.08.2026 direkt auf dem Provider über
      SSH, weil World4You externe MySQL-Verbindungen standardmäßig abweist.
      Der Runner verlangt PowerShell 7 (`#requires -Version 7.0`) und hält
      während des gesamten Ablaufs eine exklusive lokale Lockdatei. Ein
      paralleler geplanter oder manueller Start endet kontrolliert mit Exit 1,
      statt eine zweite Lastspitze auf dem WebDAV zu erzeugen.
      Nach der ersten Produktivprobe leert der Runner zudem alle von
      `docker-compose.yml` geerbten `MUSEUM_DB_HOST/PORT/NAME/USER/PASS`
      explizit. Diese Variablen haben in `pdo.php` Vorrang vor
      `db.remote.php`; ohne die Leerung hätte der angebliche Remote-Snapshot
      unbemerkt die lokale Entwicklungsdatenbank gesichert. Der externe
      Zugriff auf die Providerdatenbank wird mit `Connection refused`
      abgewiesen. Die funktionsfähige providerseitige Alternative ist SSH:
      `php83` greift dort mit derselben Serverkonfiguration auf die Datenbank
      zu, ohne sie nach außen zu öffnen.

      **Erster echter Sicherungslauf:** Der erste Versuch brach sicher mit
      `snapshot_beilage_fehlt_2` ab, weil ein alter Test-Datensatz noch auf
      eine zuvor entfernte Testdatei zeigte. Nach dem fachlichen Löschen genau
      dieses Testanhangs wurde
      `museum-snapshot-20260815-013632` erfolgreich außerhalb des Document
      Roots unter `backups/museum-archiv/` veröffentlicht. Er enthält den
      konsistenten Dump (50 Tabellen, 4 Views) und eine PNG-Beilage. Der
      Snapshot wurde per SCP nach
      `backups/world4you/museum-snapshot-20260815-013632/` geladen; Manifest,
      Dump und Beilage wurden lokal vollständig gegen Größe und SHA-256
      geprüft. Die anschließende serverseitige `--vollpruefung` prüfte eine
      Datei per Metadaten und SHA-256 und meldete null Befunde. Offen ist nur
      noch die Aktivierung des wöchentlichen beziehungsweise monatlichen
      Zeitplans und seiner Benachrichtigung.

      **Automatisierbarer Providerweg:**
      `run-world4you-maintenance.ps1` führt denselben Ablauf über den
      freigeschalteten SSH-Key direkt auf World4You aus. Er teilt sich Lock,
      Exit-Code-Semantik und atomare Betriebsprotokolle mit dem Docker-Runner,
      lädt Snapshot und Providerprotokoll per SCP nach `backups/world4you/`
      und prüft jede heruntergeladene Datei gegen Größe und SHA-256 aus dem
      Manifest. Der echte Monatslauf vom 15.08.2026 endete mit `status: ok`:
      Snapshot `museum-snapshot-20260815-014309`, zwei lokal verifizierte
      Dateien (Dump plus PNG), Vollprüfung einer Beilage und null Befunde.
      Damit ist der technische Aufgabenbefehl fertig; die Aufgabe selbst wird
      über die Windows-Aufgabenplanung unter dem Benutzer `guent` mit
      unbeaufsichtigtem Passwort-Logon ausgeführt. Der wöchentliche Trigger
      ist Samstag 20:00 Uhr, verpasste Starts werden nachgeholt und parallele
      Instanzen von Windows wie vom Runner verhindert. Der unmittelbare
      Probestart über die registrierte Aufgabe endete am 15.08.2026 mit
      Windows-Ergebnis 0 und Betriebsstatus `ok`; der Modus `weekly` führte
      Snapshot, Download und lokale Manifestprüfung vollständig aus. Der
      nächste reguläre Termin war damit der 15.08.2026 um 20:00 Uhr.
- [x] Belegungsanzeige im Admin-Bereich (`_path=speicher`) aus den echten
      Quota-Werten, ausgewiesen in **GiB**. Für den Fall fehlender oder
      widersprüchlicher RFC-4331-Werte einen definierten Rückfall auf
      `SUM(dateigroesse)` festlegen und als solchen kennzeichnen. Warnung ab
      80 % von 10 GiB.
- [x] `webdav-health` ins Wartungspanel aufnehmen.
- [x] `uploads/` bleibt schreibbar — dort liegen Journal und Lesecache. Die
      Integrationstests führen Cache und Beilagenprüfung auch als `www-data`
      aus und prüfen das Gruppenschreibrecht der Cachewurzel.
- [x] Direkter HTTP-Zugriff auf `uploads/` ist im Docker-Apache mit
      `Require all denied` gesperrt. Ein Integrationstest legt dort eine
      Klartextprobe ab und weist über den echten VHost HTTP 403 nach; Beilagen
      bleiben ausschließlich über die authentifizierte API erreichbar.
- [x] **Die Quarantäne braucht eine Aufräumregel.** Verwaiste Dateien landen
      unter `.verwaist/<datum>/` und werden danach von niemandem mehr
      angefasst: Der Prüfer listet nur `beilagen/` auf, findet den Ordner also
      gar nicht wieder. Im Webspace fiel das kaum auf, in einem 10-GiB-Budget
      ist es ein stiller Dauerverbraucher. Festzulegen sind eine
      Aufbewahrungsfrist (Vorschlag 90 Tage), das Löschen durch den
      Aufräumlauf und eine Anzeige, wie viel dort liegt — gelöscht werden darf
      nur, was vorher jemand gesehen hat.

  **Umgesetzt:** Der Wartungsbericht zählt Dateien und Bytes unter
  `.verwaist/` und weist separat aus, was nach standardmäßig 90 Tagen
  abgelaufen ist (`MUSEUM_QUARANTINE_RETENTION_DAYS`). Das Datum stammt aus
  dem beim Verschieben erzeugten Pfad `.verwaist/JJJJMMTT/`; fremde oder
  ungültige Pfade werden niemals automatisch gelöscht. Der Bericht erzeugt
  für die sortierte Menge der abgelaufenen Dateien ein Bestätigungstoken. Der
  Aufräum-POST löscht nur, wenn genau dieses zuvor angezeigte Set noch
  unverändert vorliegt; bei fehlendem oder veraltetem Token bleibt alles
  erhalten und wird erneut zur Bestätigung gemeldet. Frische Dateien bleiben
  unabhängig vom Token unangetastet. Anzahl, Bytes, Frist und freigegebene
  Bytes erscheinen im Wartungspanel, jede Löschung im Beilagenjournal.
  CLI und Nachtlauf erhalten bewusst kein Bestätigungstoken: Sie melden
  abgelaufene Quarantänedateien, löschen sie aber nicht unbeaufsichtigt.
  Auch der bestehende Wartungs-POST bleibt ohne Body gültig. Nur zum
  bestätigten Löschen darf er optional `quarantaene_token` als JSON erhalten;
  vorhandenes ungültiges JSON wird weiterhin mit 400 abgewiesen.

- [x] **Quarantäne-Auflistung fortsetzbar machen.** Der aktuelle Bericht
      steigt für die Bestands- und Byteanzeige rekursiv durch `.verwaist/`.
      Bei WebDAV kostet jedes Datumsverzeichnis einen eigenen `PROPFIND`; ein
      über 90 Tage gewachsener Bestand kann damit den Rest des Web-Zeitbudgets
      verbrauchen. Vor einem größeren Bestand braucht dieser Teil einen
      eigenen Fortsetzungspunkt oder einen verlässlich gepflegten Index.

  **Umgesetzt:** Ein atomar geschriebenes technisches Inventar sammelt die
  von `listFiles()` gelieferten Batches und setzt mit dessen WebDAV-Cursor im
  nächsten GET oder POST fort. Der schreibende Hauptcursor wechselt nach
  Datenbank- und Beilagenphase ausdrücklich auf `quarantine`, sodass diese
  teuren Schritte nicht wiederholt werden. Erst ein vollständiges Inventar
  erzeugt ein Lösch-Token; bis dahin zeigt das Panel den Teilstand und der
  Lauf meldet `abgebrochen: true`. Vollständige Inventare werden
  standardmäßig einen Tag wiederverwendet
  (`MUSEUM_QUARANTINE_SCAN_TTL_SECONDS`), jede anwendungsseitige Mutation
  invalidiert sie sofort über eine atomare Generation. Vor dem ersten
  Löschen wird die gesamte bestätigte Zielmenge noch einmal per Metadaten
  abgeglichen. Bei Änderung, fehlender Datei oder Fristablauf wird nichts
  gelöscht und die Inventarisierung beginnt sicher neu. Inventar, Generation,
  Lock und Tempdateien sind technische Dateien und vom Vollbackup
  ausgeschlossen.

---

## 6 · Reihenfolge und Aufwand

| Phase | Inhalt | Aufwand |
|---|---|---|
| 0 | Fortsetzbare Wartungsläufe (Cursor) | 4–6 h |
| 1 | Speicherprofil trennen | 2–3 h |
| 2 | Bildkompression | 1,5 Tage |
| 3 | PHP-Grenzen klären | 1 h |
| 4 | Cache und Auslieferung | 6–8 h |
| 6 | Sicherung und Restore-Test | 4–6 h |
| 5 | Umschalten inkl. MOVE-Fehlerfall | 4 h |

Phase 6 steht bewusst vor Phase 5: Sobald umgeschaltet ist, entstehen Daten,
die das Vollbackup nicht mehr enthält.

---

## 7 · Risiken

| Risiko | Gegenmaßnahme |
|---|---|
| Cloud nicht erreichbar | `webdav-health` im Panel, Lesecache, Rückschalter aus Phase 1 |
| Provider drosselt | Wiederholungen bei PUT/DELETE vorhanden, für MOVE nachzurüsten |
| Laufzeitgrenze | Kompression senkt die Menge; Aufräumlauf und einzelne lesende WebDAV-Anfragen folgen derselben Restfrist |
| Kompression zu aggressiv | Qualitätsuntergrenze 60, Notschalter, Stichprobe mit echten Fotos vor dem Start |
| Original geht verloren | bewusste Entscheidung — wer Originale braucht, bewahrt sie außerhalb auf |
| GD fehlt beim Provider | Health-Check schlägt an, statt still unkomprimiert abzulegen |

---

## 8 · Abnahme

| Prüfung | Erwartung |
|---|---|
| `webdav-health` | `ok: true`, `mode: remote`, GD/EXIF/WebP ausgewiesen |
| 8-MB-Handyfoto | deutlich verkleinert (Richtwert 800 KiB), scharf, Hochformat bleibt hochkant; eine Überschreitung wird ausgewiesen, nicht verschwiegen |
| 6000-px-Bild mit 700 KiB | wird trotzdem auf 2400 px verkleinert |
| PNG mit Transparenz | bleibt PNG, Transparenz erhalten |
| PDF | unverändert, Größe wie die Quelle |
| dasselbe Bild zweimal | zweiter Versuch `duplicate_attachment` (409) |
| Beilage über die API abrufen | **200** — die Auslieferung läuft über die API |
| Datei direkt unter `uploads/` aufrufen | **403** — die Sperre greift |
| Detailseite zweimal aufrufen | zweiter Aufruf ohne WebDAV-Zugriff (Cache-Treffer oder 304, je nach Strategie aus Phase 4) |
| Beilage löschen, dann aufräumen | Datei verschwindet aus dem Speicher — beim Aufräumlauf frühestens 30 Tage nach dem Löschen |
| Upload mit erzwungenem MOVE-Fehler | Eintrag mit `datei_fehlt = 1`, verständliche Meldung — und der nächste Aufräumlauf holt die Beförderung nach, statt die Datei zu löschen |
| Abgebrochene Übertragung (halbe `.tmp`) | wird **nicht** befördert, sondern nach 24 h entfernt |
| Wartungslauf bei großem Bestand | zweiter Klick setzt fort, statt dieselbe erste Portion zu wiederholen |
| Aufräumlauf | 200, `abgebrochen: false`, Vorgänge im Journal |
| Vollbackup im Cloud-Betrieb | ZIP mit Datenbank, ohne Dateien — und der Hilfetext sagt das auch |
| Restore-Probe | Datenbank und Dateistand lassen sich gemeinsam zurückspielen |
