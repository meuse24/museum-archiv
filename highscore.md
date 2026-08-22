# Plan: Serverseitiger Highscore für das Dino-Pausengame

Stand: 22. August 2026

## 1. Ziel und Abgrenzung

Der Bestwert des Pausengames soll die Installation überdauern: Er darf weder durch
einen Neustart noch durch einen anderen Spieler, ein anderes Gerät oder einen
geleerten Browser-Cache verschwinden. Gespeichert wird er als Datei auf dem
Webserver - lokal im Docker-Stack und in der Produktion auf world4you über denselben
Codepfad.

Bewusst nicht Teil dieser Änderung:

- Keine Bestenliste und keine Namen. Gespeichert wird ein einzelner Zahlenwert und
  sein Zeitstempel; der Highscore bleibt damit personenbezugsfrei.
- Keine Anmeldung. Das Spiel ist öffentlich, der Endpunkt ist es ebenfalls.
- Keine Datenbanktabelle. Ein Zahlenwert rechtfertigt kein Schema und keine
  Migration; eine Datei ist wiederherstellbar, sichtbar und ohne DB-Zugriff prüfbar.

Diese Änderung revidiert ausdrücklich eine Produktentscheidung aus `game.md` §0:
Dort war festgelegt, dass der Highscore ausschließlich origin-lokal bleibt. Der
lokale Wert bleibt erhalten, bekommt aber einen serverseitigen Gegenspieler.

## 2. Datenmodell und Ablageort

Datei: `uploads/.pausengame-highscore.json`

```json
{ "version": 1, "high_score": 1234, "updated_at": "2026-08-22T14:00:00+00:00" }
```

Begründung des Ortes: `uploads/` wird vom Deployment ausdrücklich nicht übertragen,
überlebt also jedes Release. Es ist über die vorhandene `uploads/.htaccess` von außen
gesperrt und im Docker-Vhost ebenso (`Require all denied`). Der führende Punkt hält
die Betriebsdatei von den Beilagen getrennt, analog zu `.wartung-cursor.json`.

Schreibweise: `flock` über die gesamte Lese-Ändern-Schreib-Folge, Schreiben in eine
temporäre Datei mit anschließendem `rename`. Ein abgebrochener Schreibvorgang kann
damit keine halbe Datei hinterlassen. Fehlt oder bricht die Datei, gilt der Wert 0;
der Verlust ist nicht fachlich kritisch.

## 3. API

`/archiv/api/v1/pausengame/index.php`

| Methode | Eingabe | Antwort |
| --- | --- | --- |
| `GET` | - | `{ "high_score": int, "updated_at": string\|null }` |
| `POST` | `{ "score": int }` | derselbe Rumpf mit dem Stand nach der Meldung |

Regeln:

- Öffentlich, ohne Login und ohne CSRF-Token. Begründung: Es gibt keine Sitzung, die
  ein Angreifer missbrauchen könnte, und keine fremden Daten, die der Aufruf
  verändert. Der Schaden eines fremden POST beschränkt sich auf einen zu hohen
  Zahlenwert.
- `score` muss eine ganze Zahl von 0 bis 999999 sein - dieselbe Obergrenze, die der
  Client in `high_score_store.js` als `MAX_SCORE` führt. Alles andere ist `422`.
- Der Server übernimmt ausschließlich größere Werte. Ein kleinerer Wert ist kein
  Fehler; die Antwort nennt weiterhin den gültigen Bestwert.
- Rate-Limit über den vorhandenen `museum_apply_rate_limit('pausengame')`.
- Antwort mit `Cache-Control: private, no-cache` über den bestehenden ETag-Helfer.

## 4. Client

Das Spiel selbst spricht mit der API, nicht die React-Seite. So funktioniert der
gemeinsame Bestwert auch unter `/archiv/dino/index.html` ohne Museum-Rahmen, und die
Iframe-Grenze bleibt unverändert.

- Neuer `RemoteHighScoreStore` in `dino/src/persistence/`. Er löst die Endpunkt-URL
  relativ zum Dokument auf (`../api/v1/pausengame/index.php`) und kennt genau zwei
  Operationen: `load()` und `submit(score)`.
- `ScoreManager` hält weiterhin den lokalen Store und ergänzt ihn: Beim Start zeigt
  das Spiel das Maximum aus lokalem und entferntem Wert. Nach einem Lauf wird der
  neue Bestwert lokal gespeichert und - falls er den bekannten Serverwert übertrifft
  - gemeldet; die Antwort korrigiert die Anzeige.
- Jeder Fehler ist still: Zeitüberschreitung, fehlendes Backend, 404 oder ungültiges
  JSON dürfen das Spiel nie unterbrechen. Ohne erreichbaren Server verhält sich das
  Pausengame exakt wie bisher.
- Der Netzwerkzugriff wird im deterministischen Testmodus (`?testMode=1`) nicht
  ausgeführt, damit die Standalone-Suite unabhängig vom Backend bleibt.

## 4a. Anzeige

Unter dem Spiel steht der Wert benannt und datiert:
`Rekord aller Spieler: 4711 (22.08.2026) · Inspiriert vom Chromium-Dino-Spiel.`
Damit ist erkennbar, dass es sich um den besten je auf diesem Server gemeldeten Lauf
handelt und nicht um den eigenen. Der Snapshot des Protokolls führt dafür zusätzlich
`sharedHighScore` und `sharedHighScoreAt`; die Museumsseite fragt den Endpunkt nicht
selbst ab, damit es nur eine Quelle für diese Zahl gibt.

Zeigt der eigene Wert höher als der gemeinsame - etwa weil der Server gerade nicht
erreichbar ist -, fällt die Zeile auf `Highscore: N` zurück. Ohne Datum wird nichts
behauptet, was nicht belegt ist.

## 5. Zurücksetzen

„Highscore löschen" setzt weiterhin nur den lokalen Wert zurück. Der Serverrekord ist
über die öffentliche API bewusst nicht löschbar - genau das ist der Zweck dieser
Änderung. Der Bestätigungsdialog sagt das künftig ausdrücklich. Wer den Rekord
zurücksetzen will, löscht `uploads/.pausengame-highscore.json` auf dem Server.

## 6. Tests

- PHP-Integrationstest `pausengame_highscore.php`: Erstanlage, Übernahme eines
  höheren Werts, Ablehnung eines kleineren ohne Fehler, Zurückweisung von
  Nichtzahlen und Werten außerhalb des Bereichs, Bestand über mehrere Prozesse.
- Dino-Unit-Tests für `RemoteHighScoreStore`: Zusammenführung mit dem lokalen Wert,
  stiller Umgang mit Netzwerkfehlern und ungültigen Antworten.
- Standalone-E2E: Der Endpunkt wird gemockt; ein Szenario prüft ausdrücklich, dass
  das Spiel ohne erreichbaren Server startet und spielbar bleibt.
- Pausengame-E2E gegen den Compose-Stack: Ein gemeldeter Wert erscheint nach einem
  Neuladen mit leerem `localStorage` wieder.

## 7. Betrieb

- Lokal: keine Schritte nötig, `uploads/` existiert im Container.
- Produktion: keine Schritte nötig. Das Verzeichnis existiert, wird beim Deployment
  nicht angefasst und die Datei legt sich beim ersten Lauf selbst an.
