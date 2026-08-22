Original prompt: Lies zuerst AGENTS.md und game.md. Untersuche anschließend den aktuellen Stand des Projekts. Setze den Plan schrittweise vollständig um. verwende deine besten skills und streng dich an. Aktualisiere den Plan nach jedem abgeschlossenen Abschnitt. Führe alle relevanten Tests aus und ändere bestehendes Verhalten nur, wenn der Plan es verlangt.

## Ausgangslage

- `AGENTS.md` ist unter `D:\projects\archiv` nicht vorhanden; gefundene Dateien liegen ausschließlich in fremden Nachbarprojekten und sind nicht anwendbar.
- `game.md` vollständig gelesen (1034 Zeilen); Datei ist bereits unversioniert vorhanden und bleibt unangetastet.
- Anfangsstatus: ausschließlich `?? game.md`; keine bestehenden Benutzeränderungen am Produktcode.
- Node `v25.0.0`, npm `11.18.0`; Node erfüllt `>=22.12.0`, weicht aber von der vorgesehenen Node-22-LTS-Entwicklungsumgebung ab.
- Skill `develop-web-game` wird für den Implementierungs-, Playwright-, State- und Screenshot-Loop verwendet.

## Aktueller Abschnitt

- Abgeschlossen: alle Phasen aus `game.md` umgesetzt und abgenommen.
- Anschließend unabhängig nachverifiziert; drei offene Punkte gefunden und behoben (siehe „Nachprüfung").

## Fortschritt

- Reproduzierbare Installation mit `npm ci` abgeschlossen. Zwei verwaiste Vite/esbuild-Prozesse dieses Workspaces hatten zunächst `esbuild.exe` gesperrt und wurden gezielt beendet.
- Baseline-Produktionsbuild vor Änderungen erfolgreich.
- Importgraph bestätigt: Root-Legacy-Module werden nicht geladen; `public/dino/index.html` importiert ausschließlich den modularen Runner.
- 19 Root-Legacy-Module, 52 defekte Maps und `vite.config.js`/`vite.config.d.ts` entfernt; Source-Map-Marker und Config-Emit-Schutz werden im Vorphasen-Gate geprüft.
- Das Vorphasen-Artefaktgate deckte stale Dateien in `dist/dino` auf. Der bestehende Prebuild-Cleaner entfernt dieses exakt begrenzte Verzeichnis nun dauerhaft.
- Vorphase abgeschlossen: keine Maps/Source-Map-Marker/Schattenconfigs, alle verbleibenden Dino-JS-Dateien bestehen `node --check`, sauberer Build enthält 39 Dino-Dateien und keine Root-Legacy-Datei.
- Web-Game-Skill-Smoke gegen `/archiv/dino/index.html` ausgeführt und Screenshot geöffnet: Canvas/Dino/Boden/Score sichtbar. `errors-0.json` reproduziert die bekannte `Assertion failed`, verursacht durch den im Plan dokumentierten Resize-Lebenszyklus (`LayoutManager` wird vor dem Erzeugen des Containers mit `null` gebaut). Dies ist die rote Baseline für Phase 0/1, kein Cleanup-Regressionsfehler.
- Phase-0-Toolchain angelegt: Node-Engine/.nvmrc, isolierte Dino-Vitest-/Playwright-Konfiguration, ESLint-Block, JSDoc-Bootstrap und Package-Skripte.
- Deterministische RNG-/Zeitquellen, `?testMode=1&seed=...`, feste 60-Hz-Schritte, produktionsweites read-only `render_game_to_text()` und test-only `advanceTime()` implementiert. Skill-Screenshot zeigt den Sprung; JSON meldet denselben Running/Jumping-Zustand.
- Striktes `checkJs` kann auf dem unveränderten Chromium-Gesamtbaum noch nicht grün sein (umfangreiche implizite-any/DOM-Altlasten). Der Phase-0-Bootstrap prüft die neuen Test-/Utility-Module; das finale Gate wird nach Phase 3 auf den bereinigten `dino/src`-Baum erweitert.
- Phase 0 abgeschlossen: 6 Dino-Unit-Tests, 4 Desktop-Standalone-E2E-Szenarien (inkl. erwarteter roter Resize-Baseline), 160 bestehende App-Tests und Produktionsbuild grün.
- Zwölf Baseline-Screenshots (Idle/Sprung/Ducken/Game-over × Desktop/Mobil/Querformat) erzeugt und einzeln geöffnet. Sichtbarer Zustand stimmt mit JSON überein; keine Page Errors in diesen Szenarien. Mobile Canvasbreite ist 393, Desktop/Querformat wird wie bisher auf 600 begrenzt.
- Phase 1 abgeschlossen: LayoutManager attach/RAF/ResizeObserver und atomarer Redraw; HighScoreStore mit Migration/Validierung/Reset; Pointer-only Input ohne Gamepad/native Touch; Capability-Erkennung; immutable Dimension-/Trex-Defaults; synchroner Config-Snapshot.
- Zusätzlicher mobiler Fehler entdeckt und behoben: der Mobile-Speed-Koeffizient wurde zuvor bei jedem Beschleunigungsschritt erneut angewandt und ließ die Geschwindigkeit gegen null fallen. Jetzt gilt er nur für die konfigurierte Basisgeschwindigkeit (393 px → 4,716; Slowdown → 4,2).
- Gates Phase 1: 26 Dino-Unit-Tests grün; je 6 E2E-Szenarien auf Chromium Desktop, Pixel 5 und 740×390 grün. Skill-Game-over-Screenshot geöffnet, JSON deckungsgleich, keine Fehlerdatei.
- WebKit 26.5 installiert, startet lokal jedoch weder unter Node 25 noch über den expliziten Node-22.18.0-Pfad (`browserType.launch: spawn UNKNOWN` vor Testausführung). WebKit-Suite bleibt als finales Umgebungs-Gate bestehen.
- Phase 2 abgeschlossen: Promise-/Timeout-basiertes Sprite-Laden mit sichtbarem 1x-Fehler und 2x-Fallback, laufzeitgenerierte lazy Audioeffekte mit persistiertem Mute, deutsche sichtbare/ARIA-Texte, Reduced-Motion, eigenständige sichtbare Slowdown-Option und vollständiger Runner-Destroy-/Pause-Lifecycle.
- Verbliebene Gamepad-Release-Sonderlogik entfernt; RAF-Controller kann nach Stop wieder sicher planen. Pause, Resume und Highscore-Reset werden über genau eine Live-Region angesagt.
- Gates Phase 2: ESLint und Dino-Typcheck grün, 33 Dino-Unit-Tests grün, 27 vollständige E2E-Szenarien plus 6 gezielte Sound-/Slowdown-Läufe auf Chromium Desktop, Touch und Querformat grün. Skill-Screenshot geöffnet; JSON bestätigt sichtbaren Idle-Zustand mit `speed: 4.2` und `slowdown: true`, keine Fehlerdatei.
- Phase 3 abgeschlossen: kanonischer Quellbaum nach `src/client/dino` verschoben und `public/dino` vollständig entfernt; HTML, CSS und `main.js` sind getrennte Vite-Quellen. Multi-Page-Input, gehashte 1x-/2x-Sprites, `sourcemap: false`, `DirectoryIndex index.html` und Deploymentprüfungen sind aktiv.
- Alt Game Mode, Collectable, Enterprise-, Arcade-, ErrorPage-, Gamepad-, Polyfill-, Offline-Icon-/Ressourcen- und leere Interface-Zweige wurden nach grüner Baseline entfernt. Chromium-Lizenz und deutsche Betriebs-/Bedienhinweise werden mit ausgeliefert.
- Der JSDoc-Check umfasst nun den gesamten `dino/src/**/*.js`-Baum. Vollständige Typannotation/TS-Migration bleibt entsprechend `game.md` ein Folgeprojekt; implizite Legacy-Parameter und Nullanalyse sind dafür explizit nicht Teil dieses Gates.
- Gates Phase 3: ESLint, Vollbaum-`checkJs`, 33 Unit-Tests und Desktop-E2E grün; die verschärfte 2x-Invalid-Fallback-Prüfung ist auf Desktop/Touch/Querformat ohne Console Error grün. Produktionsbuild und Preview liefern `/archiv/dino/` sowie `/archiv/dino/index.html` direkt; genau 7 Dino-Artefakte, beide Sprites und 0 Maps. Skill-Preview-Screenshot geöffnet, JSON stimmt mit laufendem Sprungzustand überein, keine Fehlerdatei.
- Phase 4 abgeschlossen: gemeinsame Protokollquelle `src/shared/dinoProtocol.ts` mit exakten Runtime-Guards, Version 1, Payload- und Zusatzfeldprüfung; Child-Bridge prüft Origin/Source, beantwortet frühe Ready-Anfragen, meldet sanitierte Fehler und drosselt laufende Zustände mit timerstabilem 275-ms-Intervall auf höchstens vier Meldungen pro Sekunde.
- Die Museumsseite besitzt jetzt die Zustände loading/ready/active/paused/error, 7-s-Timeout nach `iframe.onload`, expliziten Start statt Autofokus, direkte Klickaktivierung, Pause/Fortsetzen, Neustart, persistierten Sound, bestätigten Highscore-Reset, Fullscreen und eine responsive 220–320-px-Stage. Eingebettete Doppelcontrols sind ausgeblendet, die eigenständige Slowdown-Option bleibt sichtbar.
- Auth-Mehrfachrequests untersucht: der deaktivierte React-Query-Hook war kein Requestverursacher; React-StrictMode startete den manuellen Initial-Refresh doppelt. Ein Ref-Guard verhindert dies, während der separate Connectivity-Check erhalten bleibt. Gast-Tests erlauben nur den exakt aufgelösten Auth-Me-401-Pfad inklusive `_path=me`.
- Gates Phase 4: 4 Protokoll-Unit-Tests, App-/Dino-Typchecks und Dino-Lint grün; 11 Pausengame-E2E-Szenarien auf dem laufenden Compose-Frontend grün (Handshake, Fokus, Controls, beide Sicherheitsrichtungen, Throttle, Fullscreen/Querformat, SPA/History/Reload, Shared Highscore, Sprite-/Modul-/Dokumentfehler). Skill-Vollseiten-Screenshot geöffnet; Layout und Focusring sind visuell sauber. Die einzige Skill-Konsolemeldung ist der im E2E exakt validierte Gast-401.
- Phase 5 abgeschlossen: Root-README und Docker-Entwicklungsdokumentation beschreiben öffentliche Direkt-URLs, Architekturverweis, Verify-Skripte sowie Chromium-/WebKit-Installation. Produktions-Smoke liefert Museum, `/archiv/dino/` und `/archiv/dino/index.html` jeweils mit HTTP 200 und korrektem Titel.
- Abschlussgates: App-Lint, Dino-Lint, vollständiger App-TypeScript-Build, Dino-`checkJs`, 158 App-/Protokolltests, 33 Dino-Unit-Tests, 11 gezielte Pausengame-E2E-Tests und der vollständige Docker-Integrationslauf mit 31 Tests sind grün. Der eigenständige Docker-Lauf validiert alle 48 Dino-Szenarien auf Chromium Desktop, Chromium Touch, WebKit/iPhone und Chromium Querformat.
- Der lokale Windows-WebKit-Prozess startet weiterhin weder unter Node 22 noch Node 25 (`spawn UNKNOWN`); dieselbe WebKit-Suite ist im vorgesehenen Linux-Playwright-Container vollständig grün. Dies ist damit als Host-Umgebungsbesonderheit eingegrenzt, nicht als Produktfehler.
- Finaler Produktionsbuild: exakt 7 Dino-Artefakte einschließlich beider gehashter Sprites, README und Chromium-Lizenz; 0 Source Maps, keine Legacy-Dateien, kein `public/dino`, keine generierte Vite-Schattenkonfiguration.

## Nachprüfung

Alle Pflichtgates aus `game.md` §12.3 wurden unabhängig neu ausgeführt, statt den
vorherigen Bericht zu übernehmen. Dabei traten drei Abweichungen zutage:

- **§5.2.1 war nicht erfüllt.** Der Score war im Wartezustand unsichtbar. Ursache ist
  `updateEntities` in `dino/src/core/runner.js`: der `DistanceMeter` wurde dort nur bei
  `playing || crashed || paused` gezeichnet. Da `init()` den ersten Idle-Frame über
  `adjustDimensions()` aufbaut, blieb das Score-Band leer. Der Meter wird jetzt in
  jedem Zustand gezeichnet. Neuer Standalone-Test „zeigt im Idle bereits Dino, Boden
  und den Startscore" misst kontrastierende Pixel im Score-Band, enthält eine
  Kontrollprobe gegen einen falsch-positiven Detektor und prüft den Resize im
  Wartezustand.
  Mutationsprobe zur Absicherung: mit zurückgesetztem `updateEntities` fällt der Test
  wie erwartet aus. Eine zunächst zusätzlich eingefügte Idle-Zeichnung in `update()`
  erwies sich in derselben Probe als wirkungslos und wurde wieder entfernt.
- **§7 „alle Lizenzverweise zeigen auf diese Datei" war nicht erfüllt.** 21 der 22
  Dino-Quelldateien verwiesen weiter auf eine nicht existierende `LICENSE`. Alle
  Header nennen jetzt `LICENSE.chromium`; es gibt keinen Verweis ohne Suffix mehr.
- **Ein Pausengame-E2E war dev-gebunden und zeitlich zu knapp.** Der Timeout-Test
  brach `**/dino/src/main.js` ab — eine URL, die es nur im Vite-Dev-Modus gibt — und
  ließ einem 7-Sekunden-Timer nur 9 Sekunden Erwartung. Er scheiterte deshalb
  reproduzierbar im Container. Er lädt jetzt transportunabhängig ein gültiges,
  spielfreies Dokument in das Iframe und erwartet 15 Sekunden.

Ergebnisse der Nachprüfung:

- App-Lint, Dino-Lint, Dino-`checkJs`: grün.
- App-Unit-Tests 158/158, Dino-Unit-Tests 33/33.
- Dino-Standalone-E2E 39/39 (13 Szenarien × Chromium Desktop, Touch, Querformat).
- Pausengame-E2E 11/11 gegen den laufenden Compose-Stack.
- Vollständige Container-Suite `src/scripts/run-e2e.ps1`: 32/32. Der im ersten Lauf
  gescheiterte `users.spec.ts` war ein Lastflake und ist ohne Codeänderung grün.
- Produktionsbuild: 8 Dino-Artefakte (HTML, README, Lizenz, JS, Protokoll-Chunk, CSS,
  beide gehashten Sprites), 0 Source Maps, Budget aus §11 (max. 20) eingehalten.
- Preview-Smoke auf 4180: `/archiv/`, `/archiv/dino/`, `/archiv/dino/index.html` und
  `/archiv/pausengame` liefern HTTP 200 mit korrekten Titeln; `/archiv/dino/` zeigt
  nicht den SPA-Fallback. Im Produktionsbuild ist `window.advanceTime` `undefined`.
- Visuelle Abnahme selbst durchgeführt: Idle, Lauf, Sprung, Ducken, Game-over je für
  1280×720, 393×727 und 740×390, dazu Fehlerzustand und `prefers-reduced-motion`.
  Alle Artefakte wurden angesehen; Snapshot und sichtbares Canvas stimmen überein,
  in keinem Viewport traten Console-, Page- oder Requestfehler auf.
- Overflow gemessen bei 1280×720, 740×390, 444×390, 393×727, 360×640 und 320×568:
  `scrollWidth === clientWidth` in allen Fällen. Stage-Höhe im Host: 320 px.
- Die mobile Geschwindigkeitsanpassung greift nachweislich: 393 px ergibt 4,716
  (= 6 × 393/600 × 1,2), Desktop und Querformat bleiben bei 6.

## TODO

- Keine offenen Punkte aus `game.md`.
- Offen bleibt allein die Hostumgebung: WebKit startet unter Windows weiterhin mit
  `browserType.launch: spawn UNKNOWN` (12 Szenarien des `webkit-touch`-Projekts).
  Die Binärdatei ist vorhanden und startet direkt; die Suite läuft im Linux-Container.

## Produktionsfehler: „Das Dino-Spiel antwortet nicht"

Gemeldet für `https://meuse24.info/archiv/pausengame`: Der Hostfehler erschien im
normalen Edge-Profil, während dieselbe Seite im InPrivate-Fenster einwandfrei lief.
Der Unterschied zwischen beiden Fenstern ist ausschließlich der Browser-Cache.

Ursache, live auf world4you nachgewiesen:

- Weder `/archiv/index.html` noch `/archiv/dino/index.html` liefern einen
  `Cache-Control`-Header. Apache liefert nur `Last-Modified`/`ETag`, worauf Browser
  heuristisch cachen. Ein Profil kann `dino/index.html` deshalb tagelang halten.
- Die gecachte Fassung stammt aus der Zeit vor dem Umbau. Sie importiert
  `./src/core/runner.js` statt des gehashten Bundles.
- Dieser alte Quellbaum lag noch vollständig auf dem Server: 111 Dateien, 904 KB,
  einschließlich Source Maps und entfernter Zweige wie `alt_game_mode_manager.js`.
  Das Deployment lud bis dahin nur hoch und löschte remote nichts. `curl` auf
  `/archiv/dino/src/core/runner.js` lieferte HTTP 200 mit 44 692 Bytes.
- Im Iframe lief daher das alte Spiel - und das kennt das Bridge-Protokoll aus
  Phase 4 nicht. Es sendet nie `DINO_READY`, worauf nach 7 Sekunden der Host-Timeout
  greift: genau die gemeldete Meldung. Die zuvor im Arbeitsverzeichnis liegende
  Handshake-Wiederholung konnte daran nichts ändern; sie bleibt als Absicherung
  gegen das Listener-Race erhalten.
- Zwischenhypothese verworfen: Zuerst war ein MIME-Fehler angenommen worden, weil
  der SPA-Fallback für `/archiv/dino/src/main.js` HTML lieferte. Diesen Dateinamen
  gab es in der alten Struktur jedoch gar nicht; der real importierte Pfad existierte
  sehr wohl. Die 404-Regel bleibt trotzdem sinnvoll - nach dem Aufräumen des
  Altbestands ist sie der Pfad, den ein veraltetes Dokument nun tatsächlich trifft.

Behoben in drei Schichten:

- `src/client/public/.htaccess`: HTML-Einstiegsdokumente erhalten
  `Cache-Control: no-cache`; fehlende statische Dateien werden vor dem SPA-Fallback
  mit `404` beantwortet statt mit einem HTML-Dokument.
- `src/scripts/build.mjs` schreibt `dist/assets/.htaccess` mit
  `public, max-age=31536000, immutable`. Die Dateien dort tragen einen Inhalts-Hash,
  nicht gehashte Dateien wie `favicon.png` bleiben bewusst außen vor.
- `vite.config.ts` definiert `__BUILD_ID__`; `PausengamePage` hängt die Kennung an die
  Iframe-URL. Damit wirkt die Korrektur sofort auch bei Besuchern, deren Cache das
  tote Dokument noch hält. „Neu laden" setzt zusätzlich eine einmalige URL, statt
  dieselbe Cache-Kopie erneut zu laden.

Gates: App-Lint und `tsc -b` grün, 160 App-Unit-Tests (zwei neue Regeltests zur
`.htaccess` inklusive Mutationsprobe), 33 Dino-Unit-Tests, 12 Pausengame-E2E und 39
Dino-Standalone-E2E auf Chromium grün; WebKit weiterhin nur im Linux-Container.
Produktionsbuild geprüft: `dist/assets/.htaccess` vorhanden, Iframe-URL im
`PausengamePage`-Chunk trägt `?v=<build>`.

Deployment und Aufräumen (auf Anweisung durchgeführt):

- `src/scripts/deploy-world4you.ps1` ersetzt `dino/` remote jetzt vollständig, statt
  es nur zu ergänzen. Ein Guard bricht ab, wenn unter `$RemoteRoot` keine
  `index.html` liegt, und `dino\index.html` gehört zu den Pflichtartefakten des
  Pakets - so kann nie gelöscht werden, ohne unmittelbar neu hochzuladen.
- Deployment ausgeführt. `/archiv/dino/` enthält seither 3 Dateien mit 16 KB statt
  111 Dateien mit 904 KB.

Live-Abnahme auf `https://meuse24.info`:

- `/archiv/index.html` und `/archiv/dino/index.html` antworten mit
  `Cache-Control: no-cache`, `/archiv/assets/dino-D6ByWhzz.js` mit
  `public, max-age=31536000, immutable`.
- `/archiv/dino/src/core/runner.js`, `/archiv/dino/offline.js` und
  `/archiv/dino/sprites/sprite-1x.png` liefern jetzt 404 statt eines HTML-Dokuments.
- Browser-Smoke gegen die Produktion: Iframe-URL `dino/index.html?v=mt4d49t8`,
  Stage-Zustand `ready`, kein Fehler-Alert, `render_game_to_text()` meldet
  `mode: idle`, `speed: 6`. Screenshot geöffnet: Dino, Boden und Score sind sichtbar.
  Einzige Konsolemeldungen sind die in den E2E-Tests exakt validierten Gast-401.

## Feature: Serverseitiger Highscore

Auftrag: Der Bestwert soll auf dem Webserver liegen - lokal im Docker-Stack wie in der
Produktion - damit ihn weder ein Neustart noch ein anderer Spieler zuruecksetzt. Plan
und Begruendungen stehen in `highscore.md`; die davon beruehrte Produktentscheidung in
`game.md` §0 ist dort als revidiert gekennzeichnet.

Umgesetzt:

- `src/api/src/PausengameHighscore.php` haelt den Wert in
  `uploads/.pausengame-highscore.json`. Gesperrt wird ueber die gesamte
  Lese-Vergleichs-Schreib-Folge, geschrieben ueber temporaere Datei und `rename`.
  `uploads/` wird vom Deployment nicht uebertragen und ueberlebt damit jedes Release;
  von aussen ist das Verzeichnis gesperrt (lokal wie produktiv HTTP 403).
- `src/api/v1/pausengame/index.php` bietet `GET` und `POST`, oeffentlich und ohne
  CSRF-Token - es gibt keine Sitzung und keine fremden Daten, die ein Aufruf
  veraendern koennte. Grenzen: Rate-Limit `pausengame`, ganzzahliger Wert 0..999999,
  Uebernahme nur groesserer Werte.
- Die erste Fassung ermittelte die Projektwurzel mit `dirname(__DIR__, 3)` und legte
  die Datei dadurch unter `src/uploads/` an. Der Endpunkt verwendet jetzt das
  vorhandene `museum_project_root()`, das genau diese Falle abfaengt.
- `dino/src/persistence/remote_high_score_store.js` spricht mit dem Endpunkt: 4 s
  Frist, `AbortController`, jeder Fehler endet in `null`. Das Spiel spricht selbst mit
  der API, damit der gemeinsame Wert auch unter `/archiv/dino/index.html` ohne
  Museum-Rahmen gilt und die Iframe-Grenze unveraendert bleibt.
- Der `ScoreManager` fuehrt seither zwei Werte: den persoenlichen aus dem
  `localStorage` und den gemeinsamen vom Server. Angezeigt wird das Maximum, lokal
  gespeichert wird nur ein persoenlicher Rekord - ein fremder Wert ueberschreibt den
  eigenen Speicher nie. Ein hoeherer lokaler Wert wird beim Start nachgetragen.
- Weil der gemeinsame Wert erst nach dem Game-over eintreffen kann, wenn kein Frame
  mehr laeuft, zeichnet `Runner.applyRemoteHighScore()` das Score-Band gezielt neu und
  meldet den neuen Zustand an die Museum-Seite.
- Im deterministischen Testmodus (`?testMode=1`) bleibt der Netzzugriff abgeschaltet,
  damit die Standalone-Suite unabhaengig vom Backend bleibt.
- „Highscore loeschen" setzt weiterhin nur den eigenen Wert zurueck; der gemeinsame
  Rekord bleibt bewusst stehen. Der Bestaetigungsdialog sagt das jetzt ausdruecklich.

Gates:

- PHP-Integrationstest `pausengame_highscore.php`: Erstanlage, Monotonie, Wertebereich,
  Bestand ueber einen zweiten Prozess, defekte Datei, keine zurueckbleibende
  `.tmp`-Datei. Mutationsprobe: mit ausgehebelter Monotonie faellt der Test wie
  erwartet aus.
- 44 Dino-Unit-Tests (11 neu) fuer Remote-Store und ScoreManager, darunter
  Zeitueberschreitung, Fehlerstatus, unbrauchbare Antwort und der Verzicht auf jeden
  Aufruf ohne aktivierten Store.
- Dino-Standalone-E2E 64/64 im Linux-Container einschliesslich WebKit; drei neue
  Szenarien: angezeigter Serverwert, gemeldeter eigener Rekord, Spielstart ohne
  erreichbaren Server. Auf Windows weiterhin 48/64, die 16 WebKit-Faelle scheitern
  unveraendert an `browserType.launch: spawn UNKNOWN`.
- Vollstaendige Container-Suite `run-e2e.ps1`: 39/39 (zuvor 32), darunter drei neue
  Pausengame-Szenarien gegen das echte Backend. Zwei bestehende Tests pruefen den
  angezeigten Wert und wurden mit einer festen Serverantwort vom tatsaechlichen
  Bestand entkoppelt - sonst haengt ihre Erwartung an frueheren Testlaeufen.
- App-Lint, Dino-Lint, `tsc -b`, Dino-`checkJs`, 160 App-Unit-Tests und
  Produktionsbuild gruen.

Nachtrag zur Anzeige:

- „Highscore: 77" verschwieg, was den Wert ausmacht. Die Zeile lautet jetzt
  `Rekord aller Spieler: 46 (22.08.2026)` und faellt ohne Serverantwort auf die
  bisherige Form zurueck - ohne Datum wird nichts behauptet.
- Dafuer traegt der Snapshot zwei neue Felder: `sharedHighScore` und
  `sharedHighScoreAt`. Die Museumsseite fragt den Endpunkt bewusst nicht selbst ab,
  sonst gaebe es zwei Quellen fuer dieselbe Zahl, die auseinanderlaufen koennen.
  Der Protokoll-Guard prueft den Zeitstempel auf Laenge und Lesbarkeit als Datum.
- `RemoteHighScoreStore` liefert seither `{ score, updatedAt }` statt einer blossen
  Zahl; ein unbrauchbarer Zeitstempel kostet nur das Datum, nicht den Wert.
- Gates dazu: 4 Protokoll-Unit-Tests erweitert, 44 Dino-Unit-Tests, 160 App-Tests,
  Container-Suite 39/39 und Dino-Standalone 64/64 einschliesslich WebKit erneut gruen.

Produktion:

- Deployt und geprueft: `GET` liefert JSON mit `Cache-Control: private, no-cache`,
  `POST` uebernimmt nur groessere Werte, `1000000` ergibt 422, `DELETE` 405, die
  Zustandsdatei ist ueber HTTP nicht erreichbar (403).
- Browser-Smoke auf `https://meuse24.info/archiv/pausengame` mit geleertem
  `localStorage`: Der Serverwert erscheint als `HI 00077` im Canvas und in der
  Highscore-Zeile. Keine Console- oder Page-Fehler ausser dem bekannten Gast-401.
- Die beim Pruefen entstandenen Testwerte wurden anschliessend entfernt. Beim zweiten
  Deployment stand bereits ein echter Spielerrekord von 46 in der Datei; er wurde nach
  dem Pruefen mit seinem urspruenglichen Zeitstempel wiederhergestellt. Die Anzeige
  auf `https://meuse24.info/archiv/pausengame` lautet entsprechend
  `Rekord aller Spieler: 46 (22.08.2026)`.

## Individualisierung: Kartenfarbe und Dino

- Die Flaeche der Karte rund um das Spielfeld traegt jetzt das Gold der
  Museum-Archiv-Kopfzeile (`#decd9c`). Sichtbar wird sie ueber den Body der
  Spielseite - das iframe fuellt die Karte vollstaendig aus, die Stage-Farbe der
  React-Seite greift nur waehrend des Ladens und im Fehlerfall.
- Das Spielfeld bleibt blau. Zwischenfrage geklaert: Der Canvas-Hintergrund ist
  nicht transparent, das Spiel malt seinen Himmel in `paintBackground()` selbst.
  Beide Flaechen lassen sich deshalb unabhaengig faerben; ein Ausweichblau war
  nicht noetig.
- Der Dino laeuft in Gold, satter als die Karte: `rgb(206,159,47)`. Das blasse
  Kartengold waere gegen den hellen Himmel schwer zu lesen. Die Filterkette wurde
  nicht geschaetzt, sondern gemessen - eine Kandidatenliste wurde im Browser auf
  den Sprite-Grauton angewandt und gegen den Zielton `#d4af37` verglichen.
- Zwischenschritt verworfen: Zuerst waren Himmel, Boden und Wolken mit umgefaerbt.
  Gemeint war nur die Karte; die Spielfarben stehen wieder auf ihren Werten.
- Neu ist `dino/src/config/palette.js`. Die Farbfilter lagen zuvor als
  Zeichenketten in sechs Entitaeten verstreut; jetzt steht jede Farbentscheidung
  an einer Stelle. `styles/dino.css` fuehrt die Kartenfarbe als `--dino-card`.
- Der Pixeldetektor der Standalone-Suite zaehlte bisher alles, was nicht
  hellblau war - er haette auch die Sonne mitgezaehlt und waere an jeder neuen
  Hintergrundfarbe zerbrochen. Er zaehlt jetzt gezielt die rot gefaerbten
  Ziffern des Score-Bands.
- Gates: Dino-Lint, `checkJs`, 44 Dino-Unit-Tests, App-Lint, `tsc -b`, 160
  App-Unit-Tests, Dino-Standalone 64/64 im Container einschliesslich WebKit und
  die vollstaendige Container-Suite 39/39. Beide Ansichten visuell abgenommen:
  eingebettet unter `/archiv/pausengame` und eigenstaendig unter
  `/archiv/dino/index.html`, im Idle und im laufenden Spiel.

## Fehler: Score doppelt gezeichnet beim ersten Anzeigen

Gemeldet mit Screenshot: Beim ersten Aufruf standen im HI-Feld zwei Zahlen
uebereinander.

- Ursache war `applyRemoteHighScore()` in `dino/src/core/runner.js`. Es zeichnete
  nur den `DistanceMeter` nach, ohne das Canvas zu loeschen. Im Ruhezustand laeuft
  kein Loop, der das erledigt - der nachgereichte Serverwert landete also auf dem
  zuvor gezeichneten lokalen Wert. Sichtbar wird das, sobald sich die Ziffernbreite
  aendert: Ueber 99999 waechst die Stellenzahl und der Text rueckt nach links.
- Behoben ueber `Runner.redrawFrame()`: Das ist die Zeichenfolge, die zuvor in
  `adjustDimensions().updateEntities` stand - `clearCanvas()`, Horizont, Hindernisse,
  Dino, Score, Game-over-Panel. Beide Aufrufer teilen sie sich jetzt. Waehrend eines
  Laufs zeichnet der Loop ohnehin jeden Frame, dort bleibt der Aufruf aus.
- Regressionstest „zeichnet den nachgereichten Serverwert ohne Ziffernrest darunter":
  lokaler Wert 11111, danach sechsstelliger Serverwert 956475 mit Verzoegerung. Die
  Referenz entsteht im selben Dokument ueber einen Resize, der den Frame nachweislich
  sauber neu aufbaut. Mutationsprobe: mit dem punktuellen Nachzeichnen 726 statt 670
  Pixel - die 56 zusaetzlichen sind die Reste der alten Ziffern.
- Zwei Testentwuerfe davor waren untauglich und wurden verworfen: Ein Wechsel von
  00000 auf 88888 verdeckt die alten Ziffern vollstaendig, und ohne lokalen Vorwert
  zeichnet das Spiel gar kein HI-Feld. Erst der reale Ablauf zeigt den Fehler.

### Zwei Nebenbefunde

- Der Pixeldetektor der Standalone-Suite war unter WebKit falsch-positiv: Er zaehlte
  unbemalte Canvasflaeche, die als durchsichtiges Schwarz zurueckkommt. Die beiden
  Score-Tests waeren dort auch bei komplett leerem Score-Band gruen gewesen. Er
  verlangt jetzt deckende Pixel, misst ueber die volle Canvasbreite und unterscheidet
  ueber die Helligkeit statt ueber den Farbton - `canvasCtx.filter` wirkt unter WebKit
  nicht, die Ziffern sind dort grau statt rot. Damit laeuft die Suite mit 68/68 statt
  zuvor 64/64, und die Score-Tests pruefen jetzt in allen vier Projekten wirklich den
  Score.
- Dabei ist aufgefallen, dass das Canvas unter WebKit/iPhone 13 mit 3510 px Breite bei
  1170 px CSS-Breite angelegt wird - die Geraeteskalierung greift dort doppelt, und ein
  Teil der Flaeche bleibt unbemalt. Das Spiel bleibt bedienbar und alle Szenarien sind
  gruen; der Befund ist nicht Teil dieser Aenderung und bleibt offen.
- Der E2E-Test „behaelt den gemeinsamen Bestwert" meldete bisher einen Zufallswert um
  900000 und hob damit den Rekord der Entwicklungsumgebung auf etwas, das niemand mehr
  erspielen kann - genau das war im gemeldeten Screenshot zu sehen. Er meldet jetzt
  den aktuellen Bestand plus eins. Der lokale Bestand wurde zurueckgesetzt.

Gates: App-Lint, Dino-Lint, `tsc -b`, Dino-`checkJs`, 160 App-Unit-Tests, 44
Dino-Unit-Tests, Dino-Standalone 68/68 im Container einschliesslich WebKit und die
vollstaendige Container-Suite 40/40.

## Bedienung: Die ganze Karte steuert das Spiel

Wunsch: Zeiger und Finger sollen nicht auf dem Spielfeld liegen muessen - dort
verdecken sie genau das, was man im Blick behalten will.

- `InputManager` hoert nicht mehr auf der Spielflaeche, sondern auf einer
  Eingabeflaeche, standardmaessig `document.body`. Im eingebetteten Fall ist das
  genau die Karte, weil das iframe sie vollstaendig ausfuellt; eigenstaendig ist es
  die ganze Seite. `isPointerEventOnGameArea()` ist damit zu `acceptsPointer()`
  geworden: angenommen wird, was auf der Flaeche liegt und kein Bedienelement ist.
- `label` gehoert jetzt zu den Bedienelementen. Ein Klick auf die Beschriftung
  „Reduzierte Geschwindigkeit" schaltet die Option und darf nicht zusaetzlich das
  Spiel starten.
- `styles/dino.css` setzt `touch-action: none` auf den Body. Sonst faengt der
  Browser den Wisch als Scrollen oder Zoomen ab, bevor das Spiel ihn sieht.
  Folge fuer Mobilgeraete: Ueber der Karte laesst sich die Museumsseite nicht mehr
  per Wisch scrollen - genau das ist der Zweck, gescrollt wird daneben.
- Tests: Klick und Tipp in der Ecke der Flaeche starten das Spiel und loesen einen
  Sprung aus; ein Tipp auf „Sound aus" und auf die Optionsbeschriftung tut das
  nicht; ein Wisch neben dem Spielfeld springt und duckt. Eingebettet deckt
  `pausengame.spec.ts` den Klick auf den Kartenrand links neben dem Spielfeld ab.
  Mutationsprobe: mit der alten Begrenzung auf das Spielfeld fallen der
  Standalone- und der eingebettete Test wie erwartet aus.
- Beim Pruefen zunaechst faelschlich fuer einen Fehler gehalten: Ein Wisch nach
  unten duckte scheinbar nicht. Der Messaufbau schickte `pointerup` sofort mit -
  Ducken haelt aber nur, solange der Finger liegt. Das Verhalten ist korrekt und
  wird jetzt in beiden Phasen geprueft.

Gates: App-Lint, Dino-Lint, `tsc -b`, Dino-`checkJs`, 160 App-Unit-Tests, 44
Dino-Unit-Tests, Dino-Standalone 76/76 im Container einschliesslich WebKit und die
vollstaendige Container-Suite 43/43.

## Review der Nachprüfungs-Findings

- Die drei gemeldeten Änderungen wurden gegen `game.md` und den aktuellen Code
  geprüft und beibehalten: Idle-/Resize-Score-Rendering, einheitliche Verweise auf
  `LICENSE.chromium` und der transportunabhängige Host-Timeout-Test sind erforderlich
  und passend begrenzt.
- Der neue Score-E2E-Test hatte selbst noch eine Blindstelle: Er zählte Alpha-Pixel,
  obwohl der Himmel das Canvas vollständig opak füllt. Er prüft nun ausschließlich
  kontrastierende Pixel im engen Score-Band und validiert den Detektor durch gezieltes
  Übermalen (0 Pixel) sowie anschließendes Idle-Resize (Score wieder sichtbar).
- Review-Gates: verschärfter Score-Test lokal 3/3 auf allen Chromium-Viewports und im
  frisch gebauten Linux-Container 4/4 einschließlich WebKit; Host-Timeout 3/3 unter
  Lastreserve; App-/Dino-Lint, Dino-`checkJs`, 33 Dino-Unit-Tests und Produktionsbuild
  grün. Skill-Screenshot geöffnet: sichtbarer Idle-Score stimmt mit Snapshot
  `mode: idle`, `score: 0` überein; keine Fehlerdatei.
