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

- **§5.2.1 war nicht erfüllt.** Der Score war im Wartezustand unsichtbar: `update()`
  zeichnet den `DistanceMeter` nur im `playing`-Zweig, und `updateEntities` ließ ihn
  nach einem Resize im Idle ebenfalls aus. Beide Stellen in `dino/src/core/runner.js`
  zeichnen den Meter jetzt auch im Idle. Neuer Standalone-Test
  „zeigt im Idle bereits Dino, Boden und den Startscore" misst dafür gezeichnete
  Pixel im Score-Band und prüft zusätzlich den Resize im Wartezustand.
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
