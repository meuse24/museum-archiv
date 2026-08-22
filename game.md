# Verbesserungsplan: Dino-Pausengame im Museum-Archiv

Stand: 22. August 2026
Status: Umsetzungsplan, noch keine Produktivcode-Änderungen

## 0. Ausführungskontext, Voraussetzungen und feste Produktentscheidungen

Dieser Plan ist ohne Kenntnis einer früheren Analyse auszuführen. Alle Pfade sind relativ zum Repository-Root `D:\projects\archiv`, sofern nicht ausdrücklich anders angegeben. Alle `npm`-/Vite-/Vitest-/Playwright-Befehle laufen aus `src/client`; die beiden Deployment-Skripte liegen unter `src/scripts` und werden über die vorhandenen npm-Hooks aufgerufen.

Voraussetzungen:

- Node.js `^20.19.0 || >=22.12.0`; für lokale Entwicklung und CI wird Node 22 LTS verbindlich in `src/client/package.json#engines` und einer Root-Datei `.nvmrc` festgehalten.
- Abhängigkeiten reproduzierbar mit `npm ci` in `src/client` installieren; `src/client/package-lock.json` bleibt maßgeblich.
- Chromium und WebKit für Standalone-E2E einmalig mit `npx playwright install chromium webkit` installieren; Linux-CI verwendet `npx playwright install --with-deps chromium webkit`.
- Die datenbankfreie Dino-Suite startet ihren eigenen Vite-Server. Nur die integrierte Museum-E2E-Suite benötigt die vorhandene Fixture-Datenbank sowie `src/client/e2e/global-setup.ts` und `global-teardown.ts`.
- Vor Änderungen `git status --short` prüfen und vorhandene Benutzeränderungen bewahren. Löschungen erfolgen nur für die in der Vorphase erneut als referenzlos bestätigten Dateien.
- Generierte Testartefakte `src/client/test-results/`, `src/client/playwright-report/` und `src/client/output/web-game/` werden in `.gitignore` aufgenommen und nie committed.

Verbindliche Produktentscheidungen:

- Das Spiel bleibt öffentlich und ohne Anmeldung über `/archiv/pausengame`, `/archiv/dino/index.html` und `/archiv/dino/` erreichbar.
- Das Iframe bleibt die Integrationsgrenze; es gibt keine React-Portierung.
- Tastatur, Maus sowie ein einzelner Touch-/Pen-Pointer werden unterstützt. Gamepad- und Zwei-Finger-Steuerung entfallen.
- Sound wird ausschließlich zur Laufzeit generiert; es werden keine Audio-Dateien oder Decoder-Pfade übernommen.
- Der Highscore bleibt ausschließlich origin-lokal und personenbezugsfrei; es gibt keine Chrome- oder Server-Synchronisierung.
  **Am 22. August 2026 revidiert:** Der Highscore bleibt personenbezugsfrei und der lokale Wert erhalten, wird aber zusätzlich
  serverseitig als gemeinsamer Bestwert dieser Installation geführt. Siehe `highscore.md`. Eine Chrome-Synchronisierung bleibt ausgeschlossen.
- Alt Game Mode, Enterprise-Disable, Chrome-Errorpage-Bridge und titelabhängiger Arcade-Modus werden entfernt. Fullscreen wird als eigenständige Museum-Funktion umgesetzt.
- Produktions-Source-Maps für das Dino-Spiel sind deaktiviert und werden nicht ausgeliefert.
- Beide Sprite-Dateien gehören zum Build. `sprite-2x.png` darf auf `sprite-1x.png` zurückfallen; ein Fehler von `sprite-1x.png` ist fatal und muss sichtbar gemeldet werden.

Es werden keine neuen npm-Laufzeit- oder DevDependencies benötigt: React/MUI, TypeScript, ESLint, Vitest, jsdom und Playwright sind bereits vorhanden. Die zusätzlichen Chromium-/WebKit-Browserdateien werden durch Playwright installiert und nicht im Repository gespeichert. Nach Änderungen an `package.json` wird die Root-Metadatenkopie in `package-lock.json` mit `npm install --package-lock-only` synchronisiert; anschließend bleibt `npm ci` das Reproduzierbarkeits-Gate.

## 1. Zielbild

Das Dino-Pausengame soll ein kleiner, robuster und bewusst integrierter Bestandteil des Museum-Archivs werden. Es soll:

- ohne JavaScript-Fehler starten, laufen, pausieren, skalieren und neu starten,
- auf Desktop, Smartphone, Tablet und in kleinen Querformaten funktionieren,
- mit Tastatur, Maus, Touch und unterstützenden Technologien bedienbar sein,
- den Highscore zuverlässig und datensparsam lokal speichern,
- über `/archiv/pausengame` sauber in die React-Anwendung eingebettet sein,
- weiterhin direkt als eigenständige Seite unter `/archiv/dino/index.html` funktionieren,
- unter `/archiv/dino/` dieselbe eigenständige Seite ausliefern,
- reproduzierbar und deterministisch getestet werden können,
- nur eine kanonische Implementierung und nur tatsächlich benötigten Chromium-Code enthalten,
- Copyright, BSD-Lizenz und Herkunft des Chromium-Codes nachvollziehbar dokumentieren.

Die Iframe-Isolation wird beibehalten. Sie schützt die React-Anwendung vor globalen Dino-Styles, Canvas- und Tastatur-Listenern und erlaubt weiterhin einen eigenständigen Spielstart. Die Integration erhält jedoch einen kleinen, expliziten Kommunikationsvertrag zwischen Museum-Seite und Spiel.

## 2. Aktueller Ausgangszustand

### 2.1 Was bereits funktioniert

- Die React-Route `/pausengame` ist vorhanden und wird lazy geladen.
- Der Menüpunkt „Break & Play“ ist für angemeldete und nicht angemeldete Benutzer sichtbar.
- `import.meta.env.BASE_URL` erzeugt im Produktions-Build korrekt `/archiv/dino/index.html`.
- Der Produktions-Build enthält `dino/index.html`, beide Sprite-Dateien, die Spielmodule und `.htaccess`.
- Start, Sprung, Hindernisse, Kollision, Game-over und Restart funktionieren im Normalfall.
- Das Iframe erhält auf Desktop und Mobilgeräten die verfügbare Breite.
- Die Apache-Regeln liefern existierende Dino-Dateien direkt aus und verwenden nur für unbekannte Pfade den SPA-Fallback.

### 2.2 Gemessener Ballast

- 110 Dateien unter `src/client/public/dino`.
- Rund 600 KB Gesamtgröße.
- 52 Source Maps mit rund 260 KB, die auf nicht vorhandene TypeScript-Quellen zeigen und keinen eingebetteten Quelltext enthalten.
- Rund 261 KB Legacy-JavaScript und Maps direkt unter `public/dino`, obwohl `index.html` ausschließlich die modulare Variante unter `public/dino/src` lädt.
- Mehrere Chromium-Kompatibilitätszweige sind in der Museum-Konfiguration nicht erreichbar: Chrome-Errorpage-Bridge, Enterprise-Disable-Zweig, Arcade-Modus und alternative Game-Modes ohne konfigurierte Assets.

### 2.3 Zusätzlich bestätigte Fehler und Toolchain-Risiken

- `LayoutManager.dimensions` aliasiert `DEFAULT_DIMENSIONS` und mutiert damit die Modulkonstante. Mobile Geschwindigkeitsanpassung und Arcade-Breitenlimit vergleichen anschließend denselben Wert mit sich selbst und können nicht korrekt greifen.
- `Trex` mutiert `defaultTrexConfig` sowohl bei Normal- als auch Slow-Config über `Object.assign(defaultTrexConfig, ...)`; Defaults können instanzübergreifend verunreinigt werden.
- Dokumentweite Touch-Listener werden ohne `{ passive: false }` registriert, obwohl Handler `preventDefault()` aufrufen.
- Die rekursive Gamepad-RAF-Schleife speichert keine Handle-ID und ist nicht sauber zerstörbar.
- Der Sprite-Load-Zähler in `index.html` wartet bei einem einzigen 404 unbegrenzt und zeigt keinen Fehler.
- `document.body.innerHTML +=` reparst im Init-Fehlerpfad den vollständigen Body und zerstört bereits erzeugte DOM-Instanzen/Listener.
- `loading="lazy"` kann mit einem künftigen festen `DINO_READY`-Timeout kollidieren.
- `vite.config.js` und `vite.config.d.ts` sind generiert und eingecheckt. Vite sucht `.js` vor `.ts`; dadurch kann das TypeScript-Original unbemerkt überschattet werden.
- `clean-dist.mjs` entfernt `dist/dino` derzeit nicht. Mit `emptyOutDir: false` können entfernte Dino-Dateien aus älteren Builds im Deployment verbleiben.

## 3. Verbindliche Architekturentscheidungen

### 3.1 Iframe behalten

Das Spiel bleibt in einem Iframe. Eine direkte React-Portierung ist nicht Teil dieser Verbesserung, weil sie globale Eingaben, Canvas-Lebenszyklus und Chromium-spezifische DOM-Annahmen mit dem Museum-UI vermischen würde.

### 3.2 Aus `public`-Quellcode wird ein echtes Vite-Unterprojekt

Zielstruktur:

```text
src/client/
├── dino/
│   ├── index.html
│   ├── styles/
│   │   └── dino.css
│   ├── src/
│   │   ├── main.js
│   │   ├── audio/
│   │   ├── core/
│   │   ├── entities/
│   │   ├── input/
│   │   ├── ui/
│   │   ├── config/
│   │   ├── persistence/
│   │   │   └── high_score_store.js
│   │   ├── integration/
│   │   │   └── host_bridge.js
│   │   ├── testing/
│   │   │   └── test_api.js
│   │   └── utils/
│   │       ├── invariant.js
│   │       └── utils.js
│   ├── assets/
│   │   ├── sprite-1x.png
│   │   └── sprite-2x.png
│   ├── tests/
│   │   ├── setup.js
│   │   ├── asset_manager.test.js
│   │   ├── collision_detector.test.js
│   │   ├── high_score_store.test.js
│   │   ├── input_manager.test.js
│   │   ├── layout_manager.test.js
│   │   ├── game_loop_controller.test.js
│   │   └── runner_state.test.js
│   ├── README.md
│   └── LICENSE.chromium
├── src/
│   ├── app/pages/PausengamePage.tsx
│   └── shared/
│       ├── dinoProtocol.ts
│       └── dinoProtocol.test.ts
├── e2e/
│   ├── dino-standalone.spec.ts
│   └── pausengame.spec.ts
├── eslint.config.js
├── package.json
├── playwright.config.ts
├── playwright.dino.config.ts
├── tsconfig.app.json
├── tsconfig.dino.json
├── vite.config.ts
├── vitest.config.ts
└── vitest.dino.config.ts
```

Der Move berücksichtigt ausdrücklich auch die heute aktiv importierten Verzeichnisse `audio/`, `utils/` und `polyfills/`. `polyfills/` wird in einem Zwischencommit vollständig als `dino/src/compat/` übernommen, damit kein mechanischer Move Imports bricht. Vor Abschluss von Phase 3 wird dieser temporäre Ordner wieder vollständig entfernt und seine Verantwortlichkeiten werden ersetzt:

- `load_time_data.js` → `DinoConfig` und lokalisierte Strings,
- `window_polyfills.js` → `HighScoreStore` und `DinoHostBridge`,
- `constants.js` → normale UI-Konstanten,
- `assert.js` → kleine lokale `invariant(condition, message)`-Hilfsfunktion mit aussagekräftigen Fehlern.

Die heute leeren Laufzeit-Interface-Module werden nicht in die Zielstruktur übernommen. Solange die Dino-Implementierung JavaScript bleibt, werden ihre Verträge mit JSDoc beschrieben; eine spätere TypeScript-Migration kann daraus echte `type`-/`interface`-Definitionen machen.

Vite erhält zwei HTML-Einstiegspunkte:

- Museum-Anwendung: `index.html`
- Dino-Spiel: `dino/index.html`

Die ESM-Konfiguration verwendet keine nicht definierte `__dirname`-Variable, sondern `fileURLToPath`:

```ts
import { fileURLToPath, URL } from 'node:url';

rollupOptions: {
  input: {
    museum: fileURLToPath(new URL('./index.html', import.meta.url)),
    dino: fileURLToPath(new URL('./dino/index.html', import.meta.url)),
  },
}
```

Der Produktions-Build muss daraus exakt `dist/index.html` und `dist/dino/index.html` erzeugen. Der bestehende `manualChunks`-Block bleibt als `rollupOptions.output` neben `input` erhalten.

Der externe URL-Vertrag bleibt unverändert: `/archiv/dino/index.html`. Damit müssen bestehende Links und die React-Seite nicht gleichzeitig migriert werden. Dino-Module und Assets werden künftig vom Build verarbeitet, geprüft, gehasht und bei Bedarf mit korrekten Source Maps erzeugt.

Der Sprite-Umzug von `sprites/` nach `assets/` ist kein bloßes Verschieben: `AssetManager` erzeugt die URLs aus `new URL('../../assets/sprite-1x.png', import.meta.url).href` und entsprechend für 2x. Die bisherigen IDs `offline-resources-1x/-2x` und relativen `sprites/...`-Pfade in `index.html` entfallen. Vite verarbeitet und hasht beide Dateien; 1x/2x-Auswahl und Fallback werden durch Tests abgesichert.

Der vorhandene BSD-3-Volltext aus `public/dino/README.md` wird in eine echte `dino/LICENSE.chromium` überführt. Die Copyright-Header verweisen danach auf diese tatsächlich vorhandene Datei. `README.md` enthält Herkunft, Anpassungen, Steuerung und Asset-Provenienz, aber dupliziert nicht den vollständigen Lizenztext. Eine zusätzliche `THIRD_PARTY_NOTICES.md` wird nur angelegt, wenn neben Chromium weitere Drittanbieter-Assets aufgenommen werden.

### 3.3 Zwei Klassen von Cleanup unterscheiden

Rein referenzlose Artefakte werden sofort in einer Vorphase entfernt: Root-Legacy-Dateien, alle ungültigen Maps, verwaiste `sourceMappingURL`-Kommentare sowie generierte Vite-Config-Ausgaben. Diese Änderungen beeinflussen keinen ausgeführten Code und verkleinern sofort die Suchfläche.

Verhaltenshaltiger Cleanup bleibt nach den Baseline-Tests: Alt-Mode, Enterprise-, Arcade- und Gamepad-Zweige sowie verwaiste Audio-Datei-/Decoder-Pfade werden gemäß den festen Entscheidungen aus §0 entfernt. Accessibility, generierte Audiosignale, reduzierte Geschwindigkeit und Fokus-/Sichtbarkeitspause bleiben erhalten. Die Verschiebung in den Vite-Einstiegspunkt erfolgt ebenfalls erst nach dem funktionalen Sicherheitsnetz.

### 3.4 Keine Chromium-Controller-Mocks als dauerhafte Museum-API

`window.errorPageController`, `loadTimeData` und `initializeEasterEggHighScore` werden nicht weiter als künstliche Chrome-Umgebung ausgebaut. Museum-spezifische Anforderungen erhalten kleine, explizite Module:

- `HighScoreStore`
- `DinoConfig`
- `DinoHostBridge`
- `GameStateSnapshot`

### 3.5 Öffentlicher Zugriff ist Teil des URL-Vertrags

Das Pausengame bleibt öffentlich, weil es keine geschützten Museumsdaten enthält und bereits im ausgeloggten Menü angeboten wird. Weder die React-Route noch die beiden direkten statischen URLs erhalten `RequireAuth`. Eine spätere Authentifizierung wäre eine eigene Produkt- und Deployment-Änderung außerhalb dieses Plans, weil sie auch die statischen Apache-Pfade absichern müsste.

### 3.6 Vollständige Migration der heute aktiven Dateien

Die folgende Zuordnung ist der verbindliche Move-Plan. Alle Ziele liegen unter `src/client/dino`; nach erfolgreichem Build und Abnahme wird `src/client/public/dino` vollständig entfernt.

| Heutiger Pfad | Ziel/Aktion |
|---|---|
| `public/dino/index.html` | `dino/index.html`; Inline-CSS nach `dino/styles/dino.css`, Bootcode nach `dino/src/main.js` |
| `public/dino/src/audio/generated_sound_fx.js` | `dino/src/audio/generated_sound_fx.js`; einzige Soundquelle |
| `public/dino/src/config/constants.js` | `dino/src/config/constants.js` |
| `public/dino/src/config/offline_sprite_definitions.js` | `dino/src/config/sprite_definitions.js` |
| `public/dino/src/config/dimensions.js`, `game_config.js`, `sprite_position.js` | Laufzeitnutzung abschließend prüfen; leere Interface-Ausgaben löschen, benötigte JSDoc-Typen an Verbraucher verschieben |
| `public/dino/src/core/accessibility_manager.js`, `asset_manager.js`, `audio_manager.js`, `collision_detector.js`, `game_loop_controller.js`, `layout_manager.js`, `runner.js`, `score_manager.js`, `visual_effects_manager.js` | gleichnamig nach `dino/src/core/`; in den jeweiligen Phasen ändern |
| `public/dino/src/core/alt_game_mode_manager.js` | nach Baseline ersatzlos löschen |
| `public/dino/src/core/game_state_provider.js` | leere Ausgabe löschen; Vertrag als JSDoc `GameStateSnapshot` in `runner.js`/`testing/test_api.js` |
| `public/dino/src/entities/background_el.js`, `cloud.js`, `horizon_line.js`, `horizon.js`, `night_mode.js`, `obstacle.js`, `trex.js` | gleichnamig nach `dino/src/entities/`; Alt-/Collectable-Zweige entfernen |
| `public/dino/src/input/input_manager.js` | `dino/src/input/input_manager.js`; auf Keyboard + Pointer Events reduzieren |
| `public/dino/src/interfaces/image_sprite_provider.js` | löschen; benötigten Vertrag als JSDoc am `AssetManager` dokumentieren |
| `public/dino/src/ui/distance_meter.js`, `game_over_panel.js` | gleichnamig nach `dino/src/ui/` |
| `public/dino/src/utils/utils.js` | `dino/src/utils/utils.js`; nur weiterhin importierte Hilfen behalten |
| `public/dino/polyfills/js/assert.js` | vorübergehend `dino/src/compat/assert.js`, danach durch `dino/src/utils/invariant.js` ersetzen |
| `public/dino/polyfills/js/load_time_data.js` | vorübergehend `dino/src/compat/load_time_data.js`, danach durch `dino/src/config/dino_config.js` und deutsche Strings ersetzen |
| `public/dino/polyfills/window_polyfills.js` | vorübergehend `dino/src/compat/window_polyfills.js`, danach durch `persistence/high_score_store.js` und `integration/host_bridge.js` ersetzen |
| `public/dino/polyfills/constants.js` | vorübergehend `dino/src/compat/constants.js`, anschließend benötigte Werte in `config/constants.js` verschieben |
| `public/dino/sprites/sprite-1x.png`, `sprite-2x.png` | `dino/assets/sprite-1x.png`, `dino/assets/sprite-2x.png`; beide über Vite-URLs importieren |
| `public/dino/README.md` | `dino/README.md`; Lizenzvolltext nach `dino/LICENSE.chromium` auslagern |
| `public/dino/sounds/README.md`, `sprites/README.md` | relevante Herkunftshinweise in `dino/README.md` konsolidieren, danach löschen |
| alle Root-`public/dino/*.js`, alle `*.map` | Vorphase: als referenzlose Duplikate/defekte Maps löschen |

Neue Dateien ohne direkte Quelle sind `dino/src/persistence/high_score_store.js`, `dino/src/integration/host_bridge.js`, `dino/src/testing/test_api.js`, `dino/src/utils/invariant.js`, `src/shared/dinoProtocol.ts`, `src/shared/dinoProtocol.test.ts`, `dino/tests/setup.js` sowie die sieben Unit-Testdateien aus der Zielstruktur. Jeder Import wird beim Move aktualisiert; ein abschließendes `rg "public/dino|polyfills/|sourceMappingURL" src/client/dino src/client/src` muss ohne Altpfadtreffer enden.

## 4. Priorisierte Umsetzungsphasen

### Vorphase – Referenzlose Artefakte sofort entfernen

Ziel: Die Such- und Änderungsfläche vor allen Bugfixes halbieren, ohne Laufzeitverhalten anzufassen.

Diese Vorphase ist zulässig, weil die betroffenen Dateien weder aus `index.html`, noch aus `public/dino/src`, noch aus dem übrigen Repository importiert werden. Vor dem Löschen wird diese Aussage mit `rg`, einem Importgraphen und einem Netzwerk-Smoke-Test noch einmal maschinell bestätigt.

#### Aufgaben

1. Die 19 Root-Legacy-Module direkt unter `src/client/public/dino` löschen:

   - `offline.js`
   - `background_el.js`
   - `cloud.js`
   - `constants.js`
   - `dimensions.js`
   - `distance_meter.js`
   - `game_config.js`
   - `game_over_panel.js`
   - `game_state_provider.js`
   - `generated_sound_fx.js`
   - `horizon_line.js`
   - `horizon.js`
   - `image_sprite_provider.js`
   - `night_mode.js`
   - `obstacle.js`
   - `offline_sprite_definitions.js`
   - `sprite_position.js`
   - `trex.js`
   - `utils.js`

2. Alle 52 eingecheckten `.map`-Dateien löschen. Sie zeigen auf nicht vorhandene TypeScript-Quellen und besitzen kein `sourcesContent`.
3. Sämtliche nun verwaisten `//# sourceMappingURL=...`-Kommentare aus den verbleibenden Dino-JavaScript-Dateien entfernen.
4. Die generierten und eingecheckten `src/client/vite.config.js` und `vite.config.d.ts` entfernen. Vite sucht `vite.config.js` vor `vite.config.ts`; solange beide existieren, können Änderungen am TypeScript-Original unbemerkt wirkungslos bleiben.
5. `tsconfig.node.json` und `.gitignore` so korrigieren, dass diese Config-Artefakte nicht erneut entstehen beziehungsweise eingecheckt werden. Danach explizit prüfen, dass Vite tatsächlich `vite.config.ts` lädt.

#### Gate der Vorphase

- `rg` findet keine Import- oder HTML-Referenz auf gelöschte Root-Module.
- `node --check` besteht für alle verbleibenden Dino-JavaScript-Dateien.
- Standalone-Smoke: Idle, Start, Sprung und Game-over laden ohne 404/Page Error.
- Museum-Smoke: `/archiv/pausengame` lädt weiterhin das Iframe.
- Temporärer Produktions-Build enthält `/dino/index.html`, Sprites und Module, aber keine gelöschten Legacy-Dateien oder Maps.
- Der Cleanup bleibt ein eigener, rein mechanischer Commit und kann unabhängig zurückgerollt werden.

### Phase 0 – Sicherheitsnetz und reproduzierbare Ausgangslage

Ziel: Nach dem rein inert-mechanischen Cleanup, aber vor jeder verhaltensändernden Bereinigung ist das aktuelle Verhalten messbar.

#### Aufgaben

1. Folgende Canvas-Teststrategie umsetzen, bevor Unit-Tests geschrieben werden:

   - Spiellogik wie Layoutberechnung, Kollision, Score, Config und Input möglichst canvas-frei beziehungsweise gegen kleine Interfaces testen.
   - Canvas-Rendering selbst in echtem Chromium/Playwright prüfen.
   - Weder das native Paket `canvas` noch `vitest-canvas-mock` hinzufügen. `src/client/dino/tests/setup.js` stellt nur den minimalen, zentralen `CanvasRenderingContext2D`-Fake für Konstruktorgrenzen bereit; testspezifische Rückgabewerte werden injiziert.
   - Muss ein Test heute einen kompletten Renderer nur wegen `getContext('2d')` erzeugen, wird die betreffende Berechnung hinter eine injizierbare Context-/Renderer-Schnittstelle verschoben. Pixel- und Zeichenreihenfolge bleiben ausschließlich Aufgabe der Chromium-E2E- und Screenshot-Tests.

2. Die blockierende Dino-Toolchain aus §5.1 initial einrichten: JavaScript-Lint, `checkJs`, separates Vitest-Canvas-Setup, datenbankfreie Standalone-Playwright-Config und zugehörige Package-Skripte. Ohne diesen Schritt gelten nachfolgende „grüne Tests“ nicht als belastbar.
3. Eine direkte Playwright-Spezifikation `e2e/dino-standalone.spec.ts` anlegen.
4. Eine integrierte Spezifikation `e2e/pausengame.spec.ts` anlegen.
5. Einen kleinen, stabilen Spielzustand exportieren:

   ```ts
   type GameStateSnapshot = {
     mode: 'idle' | 'running' | 'paused' | 'crashed';
     viewport: { width: number; height: number };
     player: { x: number; y: number; jumping: boolean; ducking: boolean };
     obstacles: Array<{ type: string; x: number; y: number; width: number; height: number }>;
     score: number;       // sichtbarer ganzzahliger Punktestand 0..999999
     highScore: number;   // dieselbe Einheit wie score
     speed: number;
     slowdown: boolean;
     muted: boolean;
   };
   ```

   Dies ist der konzeptionelle Vertrag. `viewport` verwendet logische Canvas-Pixel; Player und Hindernisse verwenden dasselbe Koordinatensystem mit Ursprung links oben. In der primären JavaScript-Umsetzung wird er als JSDoc-Typ plus validierte Runtime-Ausgabe implementiert; er erzwingt noch keine vollständige TypeScript-Migration.

6. `window.render_game_to_text()` bereitstellen. Der Runner erhält dafür eine gezielte `getStateSnapshot()`-Methode; Tests greifen nicht wahllos auf private Felder von Horizon, Trex und DistanceMeter zu. Die Funktion gibt `JSON.stringify(snapshot, null, 2)` mit stabiler Schlüsselreihenfolge aus und enthält Koordinatensystem, aktuellen Modus, Dino, sichtbare Hindernisse, Score, Highscore und Geschwindigkeit, aber keine Historie, Zeitstempel oder zufälligen Objekt-IDs.
7. Einen deterministischen Testmodus ergänzen:

   - Der Modus wird ausschließlich über `?testMode=1&seed=<uint32>` aktiviert; fehlender Seed verwendet `12345`, ungültige Seeds führen zum sichtbaren Init-Fehler `INVALID_TEST_SEED`.
   - `window.advanceTime(ms)` ist nur im Testmodus vorhanden, akzeptiert ausschließlich endliche Werte von `0` bis `10_000` und schaltet intern ausschließlich feste Schritte von `1000 / 60` ms. Nicht verbrauchte Millisekunden werden deterministisch für den nächsten Aufruf akkumuliert; es gibt keinen variablen Restschritt.
   - Zufall wird über eine injizierbare `mulberry32`-RNG mit dem angegebenen 32-Bit-Seed gekapselt. Produktionsbetrieb verwendet weiterhin `Math.random` hinter derselben Schnittstelle.
   - Der normale Produktionsloop bleibt `requestAnimationFrame`-basiert.
   - `window.render_game_to_text()` bleibt als read-only Diagnoseschnittstelle auch im Produktionsmodus verfügbar; alle mutierenden Test-Hooks bleiben auf `testMode=1` beschränkt.

8. Baseline-Screenshots erzeugen und visuell prüfen:

   - Idle
   - erster Sprung
   - Ducken
   - laufendes Spiel mit Hindernis
   - Game-over
   - Restart
   - Desktop 1280×720
   - Mobil 393×727
   - kleines Querformat 740×390

9. Netzwerk-Baseline festhalten: Während eines vollständigen Laufs darf keine nicht erwartete Dino-Ressource 404 liefern.

#### Gate für Phase 0

- Tests reproduzieren mindestens den aktuellen Resize-Fehler und den defekten Highscore.
- Screenshots wurden tatsächlich geöffnet und geprüft.
- Tests verwenden keine festen Wartezeiten für Spiellogik, sobald `advanceTime` verfügbar ist.

### Phase 1 – Kritische Funktionsfehler beheben

#### 1.1 Resize und Layout-Lebenszyklus

Problem: `LayoutManager` wird mit `containerEl = null` erzeugt. Das echte Element entsteht später und wird nie gesetzt. Bei Resize während Spiel, Pause oder Game-over schlägt die Assertion fehl; die Canvas-Größe kann bereits geändert sein, während Entitäten nicht mehr aktualisiert werden.

Umsetzung:

- `LayoutManager` wird ohne zukünftiges DOM-Element konstruiert. `Runner.init()` erzeugt zuerst Container und Canvas, ruft danach genau einmal die verpflichtende Methode `layoutManager.attach(containerEl, canvasEl)` auf und führt erst anschließend das initiale `adjustDimensions()` aus. Layoutoperationen vor `attach()` werfen einen aussagekräftigen Initialisierungsfehler.
- Layoutänderung atomar machen:
  1. Zielgröße bestimmen.
  2. Canvas-Backing-Store und CSS-Größe aktualisieren.
  3. Context-Skalierung neu herstellen.
  4. Horizon, DistanceMeter, Dino und Game-over-Panel aktualisieren.
  5. Erst danach den neuen Zustand zeichnen.
- `setInterval` im Resize-Debounce durch genau ein gespeichertes `requestAnimationFrame`-Handle ersetzen. Weitere Observer-/Resize-Ereignisse bis zum Frame werden zusammengefasst; `destroy()` bricht das Handle ab.
- `ResizeObserver` auf dem tatsächlichen Spielcontainer verwenden; `window.resize` bleibt nur Fallback.
- Beim Resize darf das Spiel weder unbeabsichtigt stoppen noch Score, Geschwindigkeit oder Hindernisse zurücksetzen.

Abnahme:

- Während Idle, Sprung, Ducken, Pause und Game-over mehrfach zwischen 1280, 740, 500 und 393 Pixel Breite wechseln.
- Keine Assertion, kein verzerrtes Canvas, keine verlorenen Entitäten.
- Input-Koordinaten stimmen nach jeder Größenänderung.

#### 1.2 Highscore zuverlässig speichern, laden und löschen

Problem: Die Polyfill-Lesefunktion wird vom Runner überschrieben und nie aufgerufen. `syncHighestScore` bleibt `false`; neue Rekorde werden nicht gespeichert. Reset löscht nichts.

Umsetzung:

- `HighScoreStore` mit diesen Methoden einführen:

  ```ts
  interface HighScoreStore {
    load(): number;
    save(score: number): void;
    clear(): void;
  }
  ```

- Versionierter Schlüssel: `museumArchiv.dino.highScore.v1`.
- Alle `localStorage`-Zugriffe mit `try/catch` absichern, damit private/gesperrte Storage-Kontexte das Spiel nicht blockieren.
- Gespeichert wird der sichtbare ganzzahlige Punktestand, nicht die interne Pixeldistanz. Gültig sind ausschließlich Integer von `0` bis `999999`; alles andere wird als `0` behandelt.
- Der alte Schlüssel `dinoHighScore` enthält die interne Distanz. Die einmalige Migration berechnet `Math.round(oldDistance * 0.025)`, begrenzt auf `0..999999`, schreibt den neuen Schlüssel und löscht erst nach erfolgreichem Schreiben den alten.
- Highscore laden, nachdem der `DistanceMeter` existiert, aber bevor der erste Frame sichtbar ist.
- Neuen Rekord unmittelbar bei Game-over speichern.
- Ein sichtbarer, tastaturbedienbarer Standalone-Button „Highscore löschen“ verwendet `window.confirm('Highscore wirklich löschen?')` und löscht nach Bestätigung Store und Anzeige in genau einem Vorgang. Der bisherige unsichtbare Klickbereich des gezeichneten Highscores und `DistanceMeter.hasClickedOnHighScore()` entfallen.
- Das Host-Kommando `DINO_RESET_HIGH_SCORE` ruft denselben Reset-Pfad auf; es implementiert keine zweite Löschlogik.
- Chrome-Bridge, `initializeEasterEggHighScore`, `resetEasterEggHighScore`, `updateEasterEggHighScore` und `syncHighestScore` vollständig entfernen. `HighScoreStore` ist die einzige Persistenzschnittstelle.

Abnahme:

- Rekord spielen, Seite neu laden, Rekord bleibt sichtbar.
- Direkten Dino-Link und eingebettete Museum-Seite abwechselnd öffnen; beide sehen denselben origin-lokalen Highscore.
- Reset, Reload und ungültiger Storage-Wert sind getestet.

#### 1.3 Eingaben auf die Spielfläche begrenzen

Problem: Jeder Mausklick irgendwo im Iframe-`body` kann das Spiel starten oder einen Sprung auslösen.

Umsetzung:

- `isPointerEventOnGameArea()` akzeptiert ausschließlich Canvas und Runner-Container; einen separaten Touch-Controller gibt es nicht mehr.
- Der abschließende `document.body.contains(target)`-Fallback entfällt.
- Interaktive Accessibility-Elemente und künftige Buttons werden explizit ausgeschlossen.
- Rechtsklick/Duck nur auf der Spielfläche behandeln; außerhalb bleibt das Browser-Kontextmenü normal.
- Listener beim Zerstören des Spiels über einen gemeinsamen `AbortController` abmelden.

Abnahme:

- Klick auf Hintergrund, Credit, Header, Menü und Steuerungshinweis löst keine Dino-Aktion aus.
- Linksklick im Canvas springt; Rechtsklick im Canvas duckt; Loslassen beendet die Aktion.

#### 1.4 Touch-Ereignisse entdoppeln

Problem: Ein einzelner Tap wird durch Listener auf Container, äußerem Container und `document` mehrfach verarbeitet. Im Test entstanden drei `TOUCH_START`-Callbacks.

Umsetzung:

- Pointer Events sind der einzige Einstieg für Maus, Touch und Pen; native `touchstart`-/`touchmove`-/`touchend`-Listener werden vollständig entfernt.
- Canvas und Runner-Container erhalten `touch-action: none`. Dadurch braucht die Gesture-State-Machine kein `preventDefault()` in dokumentweiten Touch-Listenern und erzeugt keine Passive-Listener-Warnungen.
- Pro Geste wird genau eine aktive `pointerId` verfolgt. Weitere Pointer bis `pointerup`/`pointercancel` werden ignoriert; Zwei-Finger-Gesten sind nicht Teil des Produkts.
- Gesten klar definieren:
  - Tap oder Swipe nach oben: Sprung
  - Swipe nach unten: Ducken/Schnellfallen
  - zweiter gleichzeitiger Pointer: ignorieren
- Timer und Pointer-Capture bei `pointercancel`, `lostpointercapture`, Fokusverlust und Destroy zuverlässig freigeben.

Abnahme:

- Pro realem Tap exakt ein semantischer Start-/Sprungvorgang.
- Kein hängenbleibendes Ducken nach `pointercancel`, `lostpointercapture` oder Fingerverlust.

#### 1.5 Plattform- und Geräteerkennung korrigieren

Problem: iOS wird nur über `CriOS` erkannt; Safari auf iPhone/iPad gilt als Desktop.

Umsetzung:

- Bedienfähigkeit statt Browsernamen erkennen:
  - `navigator.maxTouchPoints`
  - `(pointer: coarse)`
  - Pointer-Event-Typ
- Audio-Unterstützung direkt über `AudioContext`/`webkitAudioContext` erkennen.
- HiDPI bei jeder Layoutinitialisierung berücksichtigen, nicht als unveränderliche Modulkonstante behandeln.
- Mobile Geschwindigkeit an tatsächliche Canvasbreite koppeln, nicht an User-Agent.

Abnahme:

- Desktop Chrome, emuliertes Android, iPhone Safari-Profil und Touch-Laptop-Szenario.

#### 1.6 Slowdown-/Accessibility-Konfiguration synchron halten

Problem: `GameLoopController` erhält nur den anfänglichen booleschen `hasSlowdown`-Wert. Spätere Änderungen und neue Config-Objekte erreichen nicht alle Verbraucher.

Umsetzung:

- `Runner` besitzt den einzigen aktuellen, flach eingefrorenen Config-Snapshot `this.config`.
- `Runner.applyConfig(nextConfig)` erzeugt aus Defaults und Änderungen ein neues eingefrorenes Objekt und ruft synchron `updateConfig(config)` auf `GameLoopController`, `Horizon`, `Trex` und `AccessibilityManager` auf. Obstacles erhalten neue Werte über `Horizon.updateConfig`; bereits sichtbare Hindernisse werden nicht mitten im Lauf neu dimensioniert.
- `GameLoopController` liest den aktuellen Snapshot über einen injizierten Getter und erhält kein eingefrorenes `hasSlowdown`-Primitive mehr.
- `Object.assign(this.defaultBaseConfig, ...)` durch unveränderliche Objekterzeugung ersetzen.
- Slowdown-Checkboxzustand, effektive Geschwindigkeit und Hindernisabstände im Text-State ausgeben.

Abnahme:

- Slowdown vor Start, während Game-over und nach Restart testen.
- Auf schmaler Anzeige muss die berechnete Geschwindigkeit dem aktivierten Modus entsprechen.

#### 1.7 Geteilte Modulkonstanten entkoppeln

Problem 1: `LayoutManager` setzt `this.dimensions = DEFAULT_DIMENSIONS` und mutiert anschließend `this.dimensions.width`. Dadurch wird die exportierte Modulkonstante selbst verändert. In `GameLoopController` vergleicht der Mobile-Zweig danach dieselbe Objektbreite mit sich selbst (`x < x`) und ist immer `false`; `mobileSpeedCoefficient` wird nie angewendet. Auch `Math.min(DEFAULT_DIMENSIONS.width, this.dimensions.width)` wird zum No-op.

Problem 2: `Trex` verwendet sowohl im Konstruktor als auch in `enableSlowConfig()` `Object.assign(defaultTrexConfig, ...)`. Normal- und Slow-Config verändern damit dieselbe Modulkonstante dauerhaft und können spätere Instanzen/Restarts verunreinigen.

Umsetzung:

- Konfigurationskonstanten beim Export mit einer lokalen rekursiven `deepFreeze()`-Hilfsfunktion einfrieren; Tests versuchen zusätzlich absichtliche Mutationen und erwarten einen Fehler.
- Jede laufende Instanz erhält eine eigene Kopie:

  ```js
  this.dimensions = { ...DEFAULT_DIMENSIONS };
  this.config = { ...defaultTrexConfig, ...normalJumpConfig };
  ```

- Slowdown erzeugt ebenfalls ein neues Config-Objekt und mutiert weder Default- noch Normal-Config.
- Breitenreferenz für mobile Skalierung als unveränderlichen Zahlenwert behandeln, nicht über ein gemeinsam mutiertes Objekt.
- Die bestehende beabsichtigte Formel bleibt erhalten: Bei logischer Canvasbreite `< 600` gilt im Normalmodus `min(baseSpeed, baseSpeed * width / 600 * mobileSpeedCoefficient)`; im Slowdown-Modus bleibt die konfigurierte Slowdown-Geschwindigkeit unverändert. Ab 600 Pixel gilt die jeweilige Basisgeschwindigkeit.
- Unit-Tests mit mindestens zwei nacheinander erzeugten Layout-/Trex-Instanzen schreiben; die zweite Instanz muss garantiert mit den Originaldefaults starten.

Abnahme:

- Schmale Canvasbreite aktiviert nachweislich die mobile Geschwindigkeitsberechnung.
- Bei Breite 393 und Startgeschwindigkeit 6/Normal-Koeffizient 1,2 ergibt sich 4,716; Slowdown bleibt bei 4,2. Bei Breite 600 oder größer bleiben 6 beziehungsweise 4,2 erhalten.
- Wechsel normal → slow → restart → normal hinterlässt keine Slow-Werte in den Defaults.
- `DEFAULT_DIMENSIONS` und `defaultTrexConfig` bleiben nach allen Tests unverändert.

### Phase 2 – Fehlerrobustheit und Bedienqualität

#### 2.1 Asset-Laden

- Die doppelte Ladeverantwortung in `index.html` und `AssetManager` zu genau einer Promise-basierten Initialisierung zusammenführen.
- `load` und `error` behandeln.
- `complete` nur zusammen mit `naturalWidth > 0` als Erfolg akzeptieren.
- Den heutigen Zwei-Sprite-`onLoad`-Zähler in `index.html` entfernen: Bei nur einem 404 wartet er derzeit unbegrenzt, ruft `initGame()` nie auf und zeigt keinerlei Fehler.
- Pro Sprite gilt ein Timeout von 5 Sekunden ab Setzen von `src`; danach wird derselbe Fehlerpfad wie bei `error` verwendet.
- Bei fehlendem oder ungültigem 2x-Sprite kontrolliert auf 1x zurückfallen. Fehlendes/ungültiges 1x-Sprite beendet die Initialisierung mit dem sichtbaren Code `SPRITE_1X_UNAVAILABLE` und sendet `DINO_ERROR`.
- Keine Fehlerdetails über `innerHTML +=` einfügen. Diese Operation reparst den gesamten `body`, ersetzt bereits initialisierte DOM-Instanzen und zerstört deren Event-Listener; nach einem Teilinitialisierungsfehler bleibt eine tote Spielseite zurück. Stattdessen einen vorab vorhandenen Fehlercontainer atomar mit DOM-Knoten und `textContent` befüllen und eine teilweise erzeugte Runner-Instanz über `destroy()` räumen.

#### 2.2 Audio

- Leeres `<template id="audio-resources">`, Decoder- und Audiodatei-Ladepfade vollständig entfernen.
- Ausschließlich die vorhandene Web-Audio-/Oszillator-Erzeugung in `generated_sound_fx.js` weiterverwenden und so kapseln, dass Sprung, Treffer und Achievement anhand Tonhöhe und Hüllkurve unterscheidbar sind.
- Audio erst nach Benutzerinteraktion aktivieren und bei Pause/Fokusverlust stoppen.
- Sichtbaren Schalter „Sound aus“ bereitstellen und unter `museumArchiv.dino.muted.v1` als boolesches `"1"`/`"0"` lokal speichern. Storage-Ausnahmen dürfen das Spiel nicht blockieren.

#### 2.3 Accessibility und Lokalisierung

- Deutsche Texte für Titel, ARIA-Label, Beschreibung, Game-over, Highscore, Start und Geschwindigkeitsoption.
- Den Dokumenttitel `<title>Chrome Dino Game</title>` auf „Dino-Pausengame – Museum-Archiv“ ändern. Dies geschieht zusammen mit dem Entfernen der titelabhängigen `chrome://dino/`-Arcade-Erkennung.
- Englische Chromium-Begriffe nur in den Credits verwenden.
- Sichtbare kompakte Steuerungsanleitung vor Spielstart:

  ```text
  Leertaste/↑: Springen · ↓: Ducken · Enter: Neustart
  ```

- `role="application"` entfernen. Der Spielbereich wird mit `tabindex="0"`, deutschem `aria-label` und `aria-describedby` auf die sichtbare Steuerungsanleitung fokussierbar; native Buttons behalten ihre Standardsemantik.
- Live-Region nur einmal anlegen; das zusätzliche ungenutzte Status-Element aus `index.html` entfernen.
- Die `aria-live="polite"`-Region meldet nur Start, Pause/Fortsetzung, Game-over, neuen Highscore und Reset, niemals jeden Frame oder laufende Punktänderungen.
- Speed-/Audio-Cue-Aktivierung nur über die dafür vorgesehene Taste oder sichtbare Option, nicht über beliebigen `keydown` am Container.
- `prefers-reduced-motion` berücksichtigen: Intro-, Invertierungs- und Restart-Animation reduzieren.
- Kontrast der Credits und Hinweise mindestens auf WCAG-AA-Niveau bringen.

#### 2.4 Lifecycle

- `Runner.destroy()` ergänzen:
  - Animation Frames abbrechen
  - Timer abbrechen
  - ResizeObserver trennen
  - Input-Listener abmelden
  - Audio stoppen/schließen
- Gamepad-Eventlistener, Button-Mappings und die rekursive `pollGamepadState()`-RAF-Schleife vollständig entfernen. Damit bleibt nach `destroy()` keine Gamepad-Schleife zurück.
- Singleton so kapseln, dass ein Test oder erneutes Mounten nach Destroy möglich ist.
- Fokusverlust pausiert; Rückkehr setzt das Spiel nicht ungefragt zurück.
- Pause, Resume und Restart erhalten eindeutige Zustandsübergänge.

### Phase 3 – Verhaltenshaltigen Chromium-Code reduzieren und Build migrieren

Root-Legacy-Dateien, ungültige Maps und generierte Config-Artefakte sind bereits in der Vorphase entfernt. Phase 3 behandelt ausschließlich Zweige, deren Entfernung Verhalten oder Buildpfade verändern kann; sie bleibt deshalb hinter den grünen Phase-0- bis Phase-2-Tests.

#### 3.1 Nicht erreichbare Chromium-Zweige prüfen und entfernen

Jeder Punkt erhält vor Löschung einen Baseline-Test; die Produktentscheidung ist in §0 verbindlich festgelegt:

- **Alt Game Mode:** Manager, Collectable-Hindernis, Game-Type- und Alt-Sprite-Zweige entfernen; es gibt keinen Museums-Alt-Mode.
- **Enterprise disabledEasterEgg:** Im Standalone-Spiel nicht konfiguriert. Snackbar- und Enterprise-Deaktivierungszweig entfernen.
- **Arcade Mode über Titel `chrome://dino/`:** In einer normalen Webseite nicht erreichbar. Entfernen und durch einen echten Museum-Fullscreen-Modus ersetzen.
- **Chrome ErrorPage Controller:** Durch `HighScoreStore` und `DinoHostBridge` ersetzen.
- **Leere TypeScript-Interface-Ausgaben:** `game_state_provider.js`, `image_sprite_provider.js`, `dimensions.js`, `game_config.js` und `sprite_position.js` nach einer abschließenden Nullreferenzprüfung löschen; ihre Verträge werden als JSDoc an den Verbrauchern dokumentiert.
- **Leere Ressourcencontainer:** `offline-resources`, leeres Audio-Template und ungenutztes externes Status-Element entfernen.
- **Statisches Offline-Icon:** Entfernen. Es ist unsichtbar, beeinflusst aber noch die vertikale Zentrierung.
- **Gamepad:** sämtliche Erkennung, Events, Polling-Schleifen und Mappings entfernen.

#### 3.2 Bewusst zu behaltende Funktionen

Nicht allein aus Gründen der Dateigröße entfernen:

- präzise Kollisionsboxen,
- Ducken und Schnellfallen,
- HiDPI-Sprites,
- Screenreader-Live-Region,
- reduzierte Geschwindigkeit,
- Fokus-/Sichtbarkeitspause,
- BSD-Copyright-Header und Herkunftshinweise.

#### 3.3 Source-Qualität und getrennte TypeScript-Entscheidung

- Primärer Scope dieses Verbesserungsprojekts: modulare JavaScript-Dateien mit ESLint, JSDoc und einem separaten `tsconfig.dino.json` (`allowJs`/`checkJs`) prüfen.
- Die vollständige TypeScript-Migration ist **kein Anhängsel von Phase 3**, sondern ein eigenes Folgeprojekt mit eigener Aufwandsschätzung. Die heutigen Flags `strict`, `noUnusedLocals`, `noUnusedParameters`, `erasableSyntaxOnly` und `verbatimModuleSyntax` machen insbesondere Enum-Muster und Chromium-Callbacks zu einem relevanten Umbau.
- Neue kleine, eigenständige Module dürfen bereits TypeScript sein, wenn sie die bestehenden strikten Regeln erfüllen; der vorhandene Runner-/Entity-Baum wird in diesem Projekt nicht massenhaft umbenannt.
- Ein späteres TS-Projekt migriert in dieser Reihenfolge: Config/Datentypen → Store/Bridge → Layout/GameLoop → Input → Entities → Runner.
- Dino-Quellen werden schon jetzt in Lint-, JSDoc-Check- und Test-Pipeline aufgenommen; TypeScript-Vollmigration ist dafür keine Voraussetzung.

#### 3.4 Vite-Unterprojekt und Source-Map-Strategie

- Den getesteten Dino-Quellbaum in den vollständigen Zielbaum aus §3.2 verschieben.
- Multi-Page-Input in der tatsächlich geladenen `vite.config.ts` konfigurieren.
- Sprite-Referenzen und `AssetManager` gemeinsam auf Vite-Asset-URLs umstellen.
- `build.sourcemap: false` für den Produktions-Build setzen. Es werden weder Dino-Source-Maps erzeugt noch in das FTP-Paket aufgenommen.
- Nach dem Move `public/dino` vollständig entfernen, damit Quelle und Build-Ausgabe nicht erneut parallel existieren.

### Phase 4 – Museum-Integration überarbeiten

#### 4.1 `PausengamePage` als echte Host-Komponente

Die Seite erhält Zustände:

```ts
type DinoFrameState = 'loading' | 'ready' | 'active' | 'paused' | 'error';
```

Umsetzung:

- Feste 80-ms-Fokussierung entfernen.
- `loading="lazy"` am einzigen Game-Iframe entfernen; das Iframe lädt sofort.
- `iframe onLoad` verwenden und anschließend per `DINO_REQUEST_READY` den Zustand anfordern. Der Child-Bridge-Listener wird vor dem asynchronen Asset-Laden registriert; trifft die Anfrage während der Initialisierung ein, beantwortet er sie unmittelbar nach Erfolg mit `DINO_READY` oder nach Fehler mit `DINO_ERROR`.
- Den Ready-Timer erst im `onLoad`-Handler direkt vor `DINO_REQUEST_READY` starten. Trifft innerhalb von 7 Sekunden keine valide Antwort ein, wechselt der Host nach `error`. Das liegt bewusst über dem 5-Sekunden-Assettimeout und vermeidet ein Rennen zwischen `DINO_ERROR` und Host-Timeout; ein frühes Child-`DINO_READY` kann nicht mit dem späteren `load`-Handler konkurrieren.
- Währenddessen Museum-konformen Ladezustand anzeigen.
- Nach Timeout oder `DINO_ERROR` verständliche Fehlermeldung mit „Neu laden“ anbieten.
- Ein sichtbarer Museum-Button „Spiel starten“ sendet `DINO_FOCUS`, fokussiert danach das Iframe und wechselt zu `active`. Direkter Klick in die Spielfläche ist ebenfalls explizite Aktivierung; beim bloßen Seitenaufruf gibt es keinen Fokuswechsel.
- Die Host-Komponente bietet sichtbare, tastaturbedienbare Controls für Start/Pause-Fortsetzen, Neustart, Sound an/aus, Highscore löschen und Fullscreen. „Highscore löschen“ öffnet einen MUI-`Dialog`; erst dessen Bestätigung sendet `DINO_RESET_HIGH_SCORE`, und die neue Anzeige wird über `DINO_STATE_CHANGED` bestätigt.
- Iframe-Titel auf „Dino-Pausengame“ ändern.
- Iframe erhält `allowFullScreen` und `allow="fullscreen"`, aber keine Kamera-, Mikrofon-, Standort- oder Clipboard-Berechtigungen.
- Credits auf Deutsch und mit ausreichendem Kontrast darstellen.
- Steuerungshinweise außerhalb oder im Startzustand des Spiels anzeigen, nicht während des laufenden Spiels überlagern.
- Der React-Effect räumt beim Unmount Message-Listener, Ready-Timer und ausstehende Fokusaktionen auf; ein erneutes Iframe-`load` setzt State/Timer sauber auf `loading` zurück.

#### 4.2 Versionierter Host-Vertrag per `postMessage`

Jede Nachricht besitzt die Hülle `{ source: 'museum-archiv-dino', version: 1, type: string, payload?: unknown }`. `src/client/src/shared/dinoProtocol.ts` ist die einzige Quelle für Versionsnummer, `as const`-Typ-Allowlists, TypeScript-Discriminated-Unions und Runtime-Type-Guards. React-Host und `dino/src/integration/host_bridge.js` importieren dieselbe Datei; sie enthält keine React-, DOM- oder Zod-Abhängigkeit. `dinoProtocol.test.ts` prüft repräsentative gültige und ungültige Payloads.

Kind → Eltern:

- `DINO_READY` mit `{ muted: boolean, highScore: number }`
- `DINO_STATE_CHANGED` mit dem vollständigen `GameStateSnapshot` aus Phase 0
- `DINO_ERROR` mit `{ code: string, message: string }`; keine Stacks, URLs mit Querydaten oder internen Objekte senden

`DINO_STATE_CHANGED` wird bei jedem semantischen Modus-/Mute-/Highscore-Wechsel sofort, während eines Laufs aber höchstens viermal pro Sekunde gesendet. Es wird nicht ungefiltert in jedem Animation Frame gepostet. Zulässige Fehlercodes sind `INIT_FAILED`, `SPRITE_1X_UNAVAILABLE`, `ASSET_TIMEOUT` und `INVALID_TEST_SEED`; `message` ist deutsch, ohne technische Geheimnisse und maximal 200 Zeichen lang.

Eltern → Kind:

- `DINO_REQUEST_READY`
- `DINO_FOCUS`
- `DINO_PAUSE`
- `DINO_RESUME`
- `DINO_RESTART`
- `DINO_RESET_HIGH_SCORE`
- `DINO_SET_MUTED` mit `{ muted: boolean }`

Sicherheitsregeln:

- Beide Seiten senden ausschließlich mit `targetOrigin = window.location.origin`, niemals mit `"*"`.
- Beide Seiten prüfen `event.origin === window.location.origin`.
- Der Parent prüft `event.source === iframe.contentWindow`; das Kind prüft `event.source === window.parent`.
- Beide Seiten prüfen Hülle, exakte Typ-Allowlist und Payload mit kleinen manuellen Type Guards. Der Standalone-Child importiert dafür weder React noch Zod.
- Keine beliebigen Methoden- oder Property-Namen aus Nachrichten ausführen.
- Unbekannte Versionen, Typen oder Zusatzfelder werden ohne Seiteneffekt verworfen; Entwicklungsdiagnostik darf höchstens eine Warnung ohne Payload-Inhalt ausgeben.

#### 4.3 Responsive Stage statt großer leerer Fläche

Aktuell steht ein 600×150-Spiel in einem bis zu 1232×500 großen hellblauen Iframe. Ziel:

- Iframe-Höhe verbindlich als `clamp(220px, calc(100dvh - 220px), 320px)` setzen; die alte `minHeight: 360` entfällt.
- Desktop und Mobil verwenden denselben Bereich von 220 bis 320 CSS-Pixeln; Hinweise liegen außerhalb der aktiven Canvasfläche.
- Kleines Querformat darf nicht allein wegen `minHeight: 360` 142 Pixel Zusatzscrollen erzwingen.
- Canvas bleibt pixelklar und behält sein logisches Seitenverhältnis; keine nicht-uniforme CSS-Streckung.
- Der sichtbare Museum-Button ruft `requestFullscreen()` auf dem Iframe-Wrapper auf. Taste `F` im fokussierten Spiel ruft aus der unmittelbaren User-Interaktion `document.documentElement.requestFullscreen()` im erlaubten Iframe beziehungsweise im Standalone-Dokument auf; `Esc` beendet Fullscreen über die Browserfunktion.
- Fullscreen löst denselben getesteten atomaren Resize-Pfad aus.

#### 4.4 Auth- und Routingverhalten

- Öffentlichen Status in README/Architektur dokumentieren.
- Erwarteten `/auth/me`-401 nicht als Dino-Fehler klassifizieren.
- Mehrfachrequests im Dev-Modus untersuchen; manuelle Auth-Refresh-Logik und React-Query-Hook nicht doppelt betreiben.
- E2E-Konsolenprüfung darf ausschließlich den exakt erwarteten ausgeloggten Auth-401 ausnehmen; alle anderen Console-/Page-Errors bleiben Testfehler.
- Direkten Aufruf, SPA-Navigation, Browser-Back/Forward und Reload auf `/archiv/pausengame` testen.
- `/archiv/dino/` muss in Vite-Dev, Vite-Preview und Apache dieselbe `dino/index.html` ausliefern; kein Redirect und kein SPA-Fallback. `src/client/public/.htaccess` erhält dafür explizit `DirectoryIndex index.html`, während die Regel für existierende Verzeichnisse bestehen bleibt.

#### 4.5 Fehlergrenzen

- React Error Boundary kann Fehler innerhalb eines Iframes nicht sehen; deshalb HostBridge/Timeout verwenden.
- Fehlende `index.html`, Sprite-404, Modul-404 und Initialisierungsfehler separat testen.
- Museum-Seite bleibt navigierbar, selbst wenn das Spiel nicht geladen werden kann.

### Phase 5 – Build, Tests und Qualitätsgates

#### 5.1 In Phase 0 begonnene Toolchain vollständig anschließen und prüfen

Die Dino-Qualitätsgates funktionieren erst nach expliziten Config-Änderungen. Ihr Bootstrap ist daher Teil von Phase 0; hier werden sie spätestens vollständig gemacht und als Build-Gate festgeschrieben:

- **`eslint.config.js`:** Einen eigenen Block für `dino/**/*.{js,ts}` ergänzen. `ecmaVersion: 'latest'`, `sourceType: 'module'`, `globals.browser` sowie die vorhandenen ESLint-/Import-Regeln aktivieren; React-Hooks/React-Refresh nicht auf Standalone-Dino-JavaScript anwenden. JSDoc-Typfehler prüft TypeScript über `checkJs`, daher ist kein zusätzliches ESLint-Plugin nötig. Der heutige Glob lintet nur `ts/tsx` und ignoriert sämtlichen Dino-Code.
- **`vitest.dino.config.ts`:** Separates Setup `dino/tests/setup.js`, Umgebung `jsdom`, Include `dino/tests/**/*.test.js` und Ausschluss von `e2e/**` konfigurieren. Der minimale Canvas-Fake aus Phase 0 wird ausschließlich dort zentral installiert; `vitest.config.ts` der Museum-App bleibt für React-Tests stabil.
- **`playwright.dino.config.ts`:** Standalone-Tests ohne `globalSetup`/`globalTeardown` der Fixture-Datenbank ausführen. `testMatch: 'dino-standalone.spec.ts'`, `baseURL: 'http://127.0.0.1:5180/archiv/'` und `webServer.command: 'npm run dev -- --host 127.0.0.1 --port 5180'` festlegen. Projekte: Chromium mit `devices['Desktop Chrome']`, Chromium mit `devices['Pixel 5']`, WebKit mit `devices['iPhone 13']` sowie Chromium mit `{ ...devices['Desktop Chrome'], viewport: { width: 740, height: 390 }, hasTouch: true, isMobile: true }`. Artefakte gehen nach `test-results/dino` beziehungsweise `playwright-report/dino`; Firefox ist kein Pflichtbrowser dieses Projekts.
- **`playwright.config.ts`:** Das vorhandene Chromium-Desktop-Projekt für die gesamte Museum-Suite beibehalten. Drei zusätzliche Projekte erhalten jeweils `testMatch: /pausengame\.spec\.ts/`: Chromium `Pixel 5`, WebKit `iPhone 13` und Chromium-Querformat `740×390` mit `hasTouch: true`/`isMobile: true`. So vervielfachen sich ausschließlich die Integrationstests des Spiels, nicht die übrigen Datenbank-E2E-Tests.
- **`tsconfig.dino.json`:** Eigenständig und ohne `extends` konfigurieren: `target: "ES2022"`, `module: "ESNext"`, `moduleResolution: "Bundler"`, `lib: ["ES2022", "DOM", "DOM.Iterable"]`, `allowJs: true`, `checkJs: true`, `noEmit: true`, `strict: true`, `noUnusedLocals: false`, `noUnusedParameters: false`, `skipLibCheck: true`; Include ausschließlich `dino/src/**/*.js`. Damit sind Null-/Vertragsfehler ein Gate, während Chromium-Callback-Signaturen und vorläufig ungenutzte Parameter nicht eine vollständige TS-Migration erzwingen.
- **`tsconfig.app.json`:** Bleibt für React-TS zuständig und umfasst weiterhin `src`; Host-Komponente und HostBridge-Typen liegen damit im strikten Scope. Erst ein separates TypeScript-Migrationsprojekt nimmt den Dino-Baum vollständig hier auf.
- **`tsconfig.node.json`:** `rootDir: "."` und `outDir: "./node_modules/.tmp/config"` setzen, sodass `tsc -b` erforderliche Composite-Ausgaben ausschließlich unter dem bereits ignorierten `node_modules` erzeugt. Zusammen mit `.gitignore` und einem CI-Check sicherstellen, dass `vite.config.js/.d.ts` nie erneut neben dem TypeScript-Original entstehen.
- **`package.json`:** `engines.node` und exakt diese Skripte ergänzen:

  ```json
  {
    "lint:dino": "eslint dino",
    "typecheck:dino": "tsc -p tsconfig.dino.json",
    "test:dino:unit": "vitest run --config vitest.dino.config.ts",
    "test:dino:e2e": "playwright test --config playwright.dino.config.ts",
    "test:pausengame:e2e": "playwright test e2e/pausengame.spec.ts",
    "verify:dino": "npm run lint:dino && npm run typecheck:dino && npm run test:dino:unit && npm run test:dino:e2e"
  }
  ```

  Keine Canvas-DevDependency aufnehmen.
- **`vite.config.ts`:** Die zwei Multi-Page-Inputs aus §3.2 und `build.sourcemap: false` konfigurieren. Zusätzlich im Test/CI prüfen, dass nur `vite.config.ts` existiert und Änderungen an ihr nachweislich den Build beeinflussen.
- **`src/scripts/clean-dist.mjs`:** `dist/dino` vor jedem Build vollständig entfernen. Da `emptyOutDir: false` gesetzt ist, könnten sonst gelöschte Legacy-Dateien aus einem älteren Build im Deployment verbleiben.
- **`src/scripts/build.mjs`:** Nach dem Vite-Build `src/client/dino/LICENSE.chromium` und `README.md` nach `dist/dino/` kopieren, anschließend `.htaccess`-Kopie sowie erwartete Dino-Artefakte verifizieren. Der Build muss fehlschlagen, wenn `dist/dino/index.html`, Lizenz, README oder eines der beiden gehashten Sprite-Assets fehlen.

#### 5.2 Unit-Tests mit Vitest

Mindestens:

- `HighScoreStore`: load/save/clear, Migration, korrupte Werte, Storage-Ausnahme.
- `LayoutManager`: Breitenwechsel in allen Spielzuständen, HiDPI, keine Teilaktualisierung.
- `GameLoopController`: normal/slow/mobile, Config-Wechsel, Pause/Resume.
- Geteilte Defaults: `DEFAULT_DIMENSIONS` und `defaultTrexConfig` bleiben über mehrere Instanzen und Moduswechsel unverändert.
- `InputManager`: genau ein Event pro Taste/Pointer, Zielbereich, Cancel, zweiter Pointer und Ignore-Ziele.
- `InputManager`-Lifecycle: Gesture-Timer, Pointer-Capture und Listener werden bei Cancel/Destroy beendet; es existiert kein Gamepad-RAF mehr.
- `CollisionDetector`: Randberührung, Sprung, Ducken, mehrere Hindernisgrößen.
- `AssetManager`: 1x/2x, Fehler, Fallback.
- Initialisierung: ein einzelner Sprite-404 endet deterministisch im sichtbaren Fehlerzustand, nicht in endlosem Warten.
- State Machine: idle → running → paused/crashed → restart.
- `dinoProtocol`: Child-/Parent-Allowlist und Payload-Guards bleiben deckungsgleich; ungültige Nachrichten werden verworfen.

#### 5.3 Standalone-Playwright-Tests

Jeder Test startet mit sauberem Zustand und festem RNG-Seed:

1. Idle zeigt Dino, Boden und Score 00000.
2. Space und Pfeil hoch starten und springen.
3. Pfeil runter duckt beziehungsweise beschleunigt den Fall.
4. Mausaktionen funktionieren nur im Canvas.
5. Touch-Tap und Swipe erzeugen jeweils genau eine Aktion.
6. Kollision erzeugt genau einen Game-over-Übergang.
7. Enter, Space-Release, Pointer und Touch starten nach Clear-Time korrekt neu.
8. Highscore bleibt nach Reload erhalten und lässt sich löschen.
9. Fokusverlust pausiert, Rückkehr/Interaktion setzt kontrolliert fort.
10. Resize funktioniert während Idle, Lauf, Sprung, Ducken, Pause und Game-over.
11. Sound/Slowdown ändern Zustand ohne Fehler.
12. Keine Console Errors, Page Errors oder fehlenden Ressourcen. Jeder Test installiert vor Navigation Listener für `console`, `pageerror` und fehlgeschlagene Requests; `warning`/`error`, unbehandelte Page Errors, HTTP-Status `>= 400` sowie `requestfailed` sind Testfehler.
13. `render_game_to_text()` wird nach jedem Gameplay-Schritt gelesen und mit sichtbarem Modus, Score und Player-Zustand abgeglichen; Screenshots werden für die Pflichtzustände tatsächlich geöffnet.
14. Produktion ohne `testMode=1` exponiert kein `advanceTime`; zwei Läufe mit demselben Seed liefern denselben Snapshot, unterschiedliche Seeds verändern die Hindernisfolge.

#### 5.4 Integrierte Playwright-Tests

1. Menüeintrag öffnet `/pausengame` für Gast und angemeldeten Benutzer.
2. Iframe-URL respektiert `BASE_URL`.
3. Loading → Ready → expliziter Start.
4. Die Seite stiehlt beim Aufruf nicht automatisch den Fokus.
5. Nach Start erreicht Tastaturinput das Iframe.
6. Header-/Menüklick löst keinen Sprung aus.
7. Navigation weg und zurück räumt den alten Spielzustand auf.
8. Desktop, Mobil, Touch und kleines Querformat ohne horizontalen Overflow.
9. Viewport-Resize während des Spiels ohne Assertion.
10. Simulierter Assetfehler zeigt Museum-Fehlerzustand und lässt Navigation nutzbar.
11. Direkter Dino-Link bleibt funktionsfähig.
12. `/archiv/dino/` liefert in Vite-Dev, Vite-Preview und Apache dieselbe Spielseite wie `/archiv/dino/index.html`, ohne Redirect und niemals die Museum-SPA.
13. Host-Nachrichten mit falschem Origin, falschem `source`, unbekannter Version, unbekanntem Typ oder ungültiger Payload werden ohne Zustandsänderung verworfen.
14. `DINO_READY`, alle sieben Parent-Kommandos, `DINO_STATE_CHANGED` und ein simulierter `DINO_ERROR` erfüllen den Protokollvertrag; der Ready-Handshake ist auch bei verzögertem Asset-Laden race-frei.

#### 5.5 Visuelle Prüfung

Screenshots müssen nach jedem bedeutenden Gameplay-/Layout-Block geöffnet werden. Pflichtzustände:

- Museum-Seite vor Aktivierung
- aktives Spiel Desktop
- aktives Spiel Mobil
- Ducken unter Pterodactyl
- Game-over und Restart
- Slowdown-/Accessibility-UI
- Fehlerzustand
- Fullscreen vor und während eines Laufs
- kleines Querformat

#### 5.6 Build-Gates

- `npm run verify:dino` als zusammengefasstes Dino-Gate
- `npm run lint`
- `npm run lint:dino`
- `npm run typecheck:dino`
- `npm run test`
- `npm run test:dino:unit`
- `npm run build`
- `npm run test:dino:e2e` ohne Datenbank-Fixture
- `npm run test:pausengame:e2e` mit passender Museum-Fixture
- Produktionsartefaktprüfung:
  - `dist/dino/index.html`
  - `dist/dino/LICENSE.chromium` und `dist/dino/README.md`
  - gehashte Dino-Module/Assets
  - beide Sprite-Auflösungen; E2E weist zusätzlich den 2x→1x-Fallback nach
  - keine Legacy-Dateien
  - keine eingecheckten defekten Maps
  - keine 404s unter `/archiv/dino/`
- Vor dem Build nachweislich leeres beziehungsweise entferntes `dist/dino`; keine stale Artefakte aus einem früheren Build.
- Verifikation, dass `vite.config.ts` und keine generierte Schattenkopie geladen wurde.
- Bestehende Museum-E2E-Tests bleiben grün.

## 5. Meilensteine, Abhängigkeiten und Aufwand

| Meilenstein | Inhalt | Abhängigkeit | Grobe Spanne |
|---|---|---|---|
| M-1 – Inertes Cleanup | Root-Legacy, Maps, Source-Marker, Vite-Schattenconfig | keine | 0,5–1 Entwicklungstag |
| M0 – Baseline | Canvas-Teststrategie, Toolchain-Grundlage, State-Snapshot, deterministische Zeit/RNG, Golden Screenshots | M-1 | 3–4 Entwicklungstage |
| M1 – Stabilität | Resize, Highscore, Pointer, Touch, Geräteerkennung, Slowdown, entkoppelte Defaults | M0 | 4–6 Entwicklungstage |
| M2 – Robustheit | Assets, Audio, Accessibility, Lifecycle | M1 | 2–3 Entwicklungstage |
| M3 – Verhaltens-Cleanup/Build | Dead-Code-Entscheidungen und Vite-Unterprojekt; keine vollständige TS-Migration | M0–M2 grün | 2–4 Entwicklungstage |
| M4 – Integration | HostBridge, expliziter Fokus, responsive Stage, Fehlerzustand | M1, stabiler URL-Vertrag aus M3 | 2–4 Entwicklungstage |
| M5 – Abnahme | vollständige E2E-/Visual-/Build-Matrix, Dokumentation, Staging-Smoke | M0–M4 | 1–3 Entwicklungstage |

Gesamtrahmen des hier beschriebenen Projekts: ungefähr 13–25 konzentrierte Entwicklungstage inklusive Tests und visueller Abnahme. Die Spanne hängt vor allem davon ab, wie viel Canvas-Logik für Unit-Tests entkoppelt werden muss und wie viele Layout-/Accessibility-Nacharbeiten die visuelle Prüfung ergibt. Alt-Mode und Gamepad werden entfernt, generierte Accessibility-Audios bleiben. Die vollständige TypeScript-Migration ist darin ausdrücklich nicht enthalten und wird separat geschätzt.

Kritischer Pfad:

```text
Inertes Cleanup
  → Canvas-/Toolchain-Entscheidung und Baseline/Test-Hooks
  → Resize + Input + Highscore
  → verhaltenshaltiger Cleanup/Vite-Einstieg
  → Museum-HostBridge und responsive Stage
  → vollständige Abnahme
```

Resize, Input, Highscore und Default-Entkopplung können nach M0 in getrennten Modulen bearbeitet werden. Nur der verhaltenshaltige Chromium-Cleanup und die Integrationsabnahme bleiben bewusst nachgelagert; das rein referenzlose Cleanup ist bereits erledigt.

## 6. Konkrete Datei-Auswirkungen

| Bereich | Datei/Verzeichnis | Geplante Änderung |
|---|---|---|
| Integration | `src/client/src/app/pages/PausengamePage.tsx` | Lade-/Fehlerzustand, expliziter Fokus, responsive Stage, HostBridge |
| Routing | `src/client/src/app/routes.tsx` | Öffentliche Route und Menüeintrag für Gast/Benutzer beibehalten; Integrationstests ergänzen |
| Build | `src/client/vite.config.ts` | Multi-Page-Einstieg für `dino/index.html`, Dino-Sourcemap-Strategie |
| Apache-Routing | `src/client/public/.htaccess` | `DirectoryIndex index.html`; bestehende Dateien/Verzeichnisse weiter vor SPA-Fallback bedienen |
| Build-Cleanup | `src/client/vite.config.js`, `vite.config.d.ts` | Generierte Schattenkonfigurationen löschen; erneutes Entstehen verhindern |
| Lint | `src/client/eslint.config.js` | Dino-JavaScript/-TypeScript explizit in ESLint aufnehmen |
| Typecheck | `src/client/tsconfig.dino.json` | Neuer inkrementeller JSDoc-Check für Dino-JavaScript |
| Typecheck | `src/client/tsconfig.app.json` | Strikten React-/HostBridge-Scope prüfen und dokumentieren |
| Tooling | `src/client/tsconfig.node.json`, `src/client/.gitignore`, `.gitignore`, `.nvmrc` | Config-Emit, Testartefakte, Node-Version und generierte Config-Artefakte beherrschen |
| Unit-Test | `src/client/vitest.dino.config.ts` | Canvas-/DOM-Setup und Dino-Testgrenzen |
| Unit-Test | `src/client/vitest.config.ts` | Abgrenzung der bestehenden React-Tests prüfen |
| E2E-Config | `src/client/playwright.dino.config.ts` | Datenbankfreie Standalone-Projekte für Desktop, Touch und Querformat |
| E2E-Config | `src/client/playwright.config.ts` | Museum-Integration gezielt testen, ohne gesamte Suite zu vervielfachen |
| E2E-Container | `docker/e2e/Dockerfile`, `docker-compose.yml`, `docker-compose.e2e.yml` | keine Funktionsänderung geplant; prüfen, dass Playwright-Imageversion zu `@playwright/test` passt und Chromium/WebKit enthält |
| E2E-Runner | `src/scripts/run-e2e.ps1` | keine Logikänderung geplant; vollständige Integration als finales Gate ausführen |
| Scripts | `src/client/package.json`, `src/client/package-lock.json` | Node-Engine und exakt definierte Dino-Lint-, Typecheck-, Unit-, E2E- und Verify-Skripte; keine Canvas-Abhängigkeit |
| Deployment-Cleanup | `src/scripts/clean-dist.mjs` | `dist/dino` vor Build entfernen, stale Dateien ausschließen |
| Deployment-Check | `src/scripts/build.mjs` | Dino-Artefakte und `.htaccess` im FTP-Paket verifizieren |
| E2E | `src/client/e2e/dino-standalone.spec.ts` | Neues vollständiges Gameplay-E2E |
| E2E | `src/client/e2e/pausengame.spec.ts` | Neue Museum-Integrationstests |
| Dino HTML/CSS | `src/client/dino/index.html`, `src/client/dino/styles/dino.css`, `src/client/dino/src/main.js` | minimieren, lokalisieren, robuste Initialisierung und Boot-Fehlerzustand |
| Core | `src/client/dino/src/core/runner.js`, `layout_manager.js`, `game_loop_controller.js` | Lifecycle, Resize, State Machine, Test-Hooks |
| Input | `src/client/dino/src/input/input_manager.js` | Keyboard + Pointer Events, Zielbereich, Single-Pointer-Gesten, Lifecycle |
| Score | `src/client/dino/src/persistence/high_score_store.js` | lokale persistente, validierte Speicherung |
| Integration | `src/client/src/shared/dinoProtocol.ts`, `dinoProtocol.test.ts`, `src/client/dino/src/integration/host_bridge.js` | eine gemeinsame, versionierte `postMessage`-Definition mit Runtime-Guards und Tests |
| Config | `src/client/dino/src/config/constants.js`, `dino_config.js`, `sprite_definitions.js` | Capability Detection, deutsche Strings und immutable Config |
| Assets | `src/client/dino/src/core/asset_manager.js`, `src/client/dino/assets/sprite-1x.png`, `sprite-2x.png` | Promise-Laden, 5-s-Timeout, Fehler/2x-Fallback |
| Test-API | `src/client/dino/src/testing/test_api.js` | Snapshot, Text-Render, Testmodus, Seed und virtuelle Zeit |
| Dino Unit-Tests | `src/client/dino/tests/setup.js`, `asset_manager.test.js`, `collision_detector.test.js`, `high_score_store.test.js`, `input_manager.test.js`, `layout_manager.test.js`, `game_loop_controller.test.js`, `runner_state.test.js` | minimaler Canvas-Fake und vollständige Pflichtlogik |
| Dokumentation | Dino `README.md`, `LICENSE.chromium` | Architektur, Steuerung, öffentlicher Zugriff und konsolidierter BSD-3-Text |
| Projektdokumentation | `README.md`, `src/docs/development/docker.md` | neue Verify-Skripte, Chromium-/WebKit-Installation, Direkt-URLs und öffentlicher Status dokumentieren |
| Cleanup | `src/client/public/dino` | nach Migration vollständig durch gebaute Artefakte ersetzen |

## 7. Abnahmekriterien / Definition of Done

Die Verbesserung ist abgeschlossen, wenn alle folgenden Aussagen wahr sind:

- Es existiert genau eine kanonische Dino-Implementierung.
- `src/client/dino/src/compat` und `src/client/public/dino` sind nach der Migration nicht mehr vorhanden; alle ehemaligen Polyfill-Aufgaben besitzen die benannten Zielmodule.
- Keine nicht verwendeten Root-Level-Legacy-Module oder defekten Source Maps liegen im Repository/Deployment.
- Resize während jedes Spielzustands erzeugt keine Exception und kein visuelles Auseinanderlaufen.
- Highscore wird geladen, gespeichert, validiert und wirklich gelöscht.
- Ein Klick außerhalb der Spielfläche beeinflusst das Spiel nicht.
- Ein Touch erzeugt genau eine semantische Aktion.
- Es existieren keine Gamepad- oder nativen Touch-Listener und keine laufende Gamepad-Polling-Schleife mehr.
- iPhone Safari wird als Touchgerät korrekt bedient.
- Mobile Breite aktiviert tatsächlich die vorgesehene Geschwindigkeitsanpassung; Default-Dimensions und Trex-Config bleiben unverändert.
- Slowdown-Modus aktualisiert alle relevanten Systeme konsistent.
- Fehlende Assets führen zu einem verständlichen, navigierbaren Fehlerzustand.
- Museum-Seite setzt Fokus nicht ungefragt in das Iframe.
- `DINO_READY` beziehungsweise `DINO_ERROR` trifft nach `iframe.onload` innerhalb von 7 Sekunden ein oder die Museum-Seite zeigt ihren eigenen bedienbaren Timeout-Fehlerzustand.
- HostBridge akzeptiert ausschließlich Protokollversion 1, passende Origin/Source und gültige Allowlist-Payloads.
- Desktop, Mobil und kleines Querformat sind visuell abgenommen.
- Steuerung und Texte sind auf Deutsch; Copyright/Credits bleiben korrekt.
- `LICENSE.chromium` existiert wirklich und alle Lizenzverweise zeigen auf diese Datei.
- Standalone- und Integrations-E2E decken Start, Sprung, Ducken, Kollision, Game-over, Restart, Pause, Resize und Highscore ab.
- `render_game_to_text` stimmt mit dem sichtbaren Canvaszustand überein.
- Produktions-Build und bestehende Museum-Tests sind grün.
- Vite lädt nachweislich `vite.config.ts`; keine generierte `.js/.d.ts`-Schattenconfig ist eingecheckt.
- `dist/dino` wird vor dem Build bereinigt und enthält keine stale Legacy-Artefakte.
- Direkter Pfad `/archiv/dino/index.html` und React-Pfad `/archiv/pausengame` funktionieren im Deployment.
- `/archiv/dino/` liefert ohne Redirect dieselbe Dino-Seite und niemals den Museum-SPA-Fallback.
- Iframe-Höhe liegt in den Referenz-Viewports zwischen 220 und 320 CSS-Pixeln; bei 1280×720, 393×727 und 740×390 entsteht kein horizontaler Overflow.
- `sprite-2x.png` fällt bei Fehler auf 1x zurück; ein 1x-Fehler wird innerhalb von 5 Sekunden sichtbar und per `DINO_ERROR` gemeldet.
- Fullscreen funktioniert per sichtbarem Button und `F`, `Esc` beendet ihn, und Spielzustand/Score bleiben bei beiden Resize-Übergängen erhalten.
- Das Git-Arbeitsverzeichnis enthält keine generierten Test-Screenshots oder temporären Build-Artefakte.

## 8. Empfohlene Commit- und Rollout-Reihenfolge

Kleine, rückrollbare Commits:

1. `chore(dino): remove unreferenced legacy files and broken source maps`
2. `chore(client): remove generated vite shadow config and prevent config emit`
3. `test(dino): add canvas strategy, isolated tool configs and baseline coverage`
4. `test(dino): add deterministic state snapshot, clock and seeded rng`
5. `fix(dino): make resize lifecycle atomic and copy dimension defaults`
6. `fix(dino): persist and reset high score`
7. `fix(dino): scope pointer and deduplicate touch input`
8. `fix(dino): synchronize accessibility, trex and device config`
9. `fix(dino): harden assets, audio and error rendering`
10. `refactor(dino): make lifecycle and gamepad polling disposable`
11. `refactor(dino): remove unreachable chromium compatibility branches`
12. `build(dino): move game to verified vite multi-page entry`
13. `feat(pausengame): add explicit host integration and responsive stage`
14. `test(pausengame): add integration and visual coverage`
15. `docs(dino): consolidate chromium license, controls and public access`

Rollout:

- Zuerst lokaler vollständiger Testlauf.
- Danach Produktions-Build in temporärem Verzeichnis prüfen.
- Anschließend Staging/Preview unter demselben Basispfad `/archiv/` testen.
- Browsercache mit einer älteren Dino-Version simulieren; gehashte Build-Assets müssen Mischversionen verhindern.
- Erst danach FTP-Deployment.
- Smoke-Test nach Deployment: Menü → Start → Sprung → Resize → Game-over → Restart → Reload/Highscore.

## 9. Risiken und Gegenmaßnahmen

| Risiko | Gegenmaßnahme |
|---|---|
| Vorab-Cleanup löscht entgegen der Analyse doch benötigte Datei | Importgraph erneut prüfen, Standalone-/Museum-Smoke und eigener rein mechanischer Commit |
| Vite-Multi-Page ändert den öffentlichen Pfad | `/archiv/dino/index.html` als unveränderliches Vertragskriterium testen |
| Generierte `vite.config.js` überschattet erneut das TS-Original | Config-Emit verhindern, `.gitignore`, CI-Prüfung auf Schattenconfig und geladene Config |
| Alter `dist/dino` täuscht erfolgreichen Cleanup vor | Verzeichnis vor jedem Build löschen und Produktionsartefakte gegen Allowlist prüfen |
| Deterministischer Testloop verändert Produktions-Timing | Testmodus explizit kapseln; Real-Time-E2E als zusätzlicher Smoke-Test |
| Resize-Fix verändert Kollisionspositionen | Text-State und Screenshots vor/nach Resize vergleichen |
| Touch-Vereinfachung verschlechtert Gesten | echte Pointer-Sequenzen und emulierte Mobilprofile testen |
| TypeScript-Migration schleicht sich als Scope-Creep ein | als separates Folgeprojekt budgetieren; im aktuellen Projekt JS + JSDoc + `checkJs` |
| Auth-Änderung beeinflusst übrige Anwendung | erwarteten 401 primär im Test klassifizieren; Auth nur separat refaktorieren |
| Iframe-HostBridge akzeptiert fremde Nachrichten | `origin`, `source` und Payload strikt validieren |
| Browsercache mischt alte HTML- und neue Module | gehashte Assets und Deployment-Smoke-Test |

## 10. Bewusste Nicht-Ziele der ersten Umsetzung

- Keine vollständige Neuentwicklung des Spiels in React.
- Keine Änderung der klassischen Dino-Spielmechanik oder Kollisionsschwierigkeit ohne eigenes Produktziel.
- Keine serverseitige Highscore-Rangliste oder personenbezogene Speicherung.
- Keine zusätzlichen Themes, Collectables oder Museumsobjekte, bevor der Basisspielstand stabil ist.
- Keine vollständige TypeScript-Migration des Chromium-Spielbaums; sie ist ein separates Folgeprojekt.

## 11. Erfolgsmessung

Nach Abschluss sollen folgende messbare Verbesserungen erreicht sein:

- 0 bekannte Console-/Page-Errors im Dino-Lauf.
- 0 fehlende Dino-Ressourcen im Produktionsnetzwerklog.
- 100 % grüne Pflichtszenarien der Standalone- und Integrationstestmatrix.
- Genau 1 kanonischer Source-Baum statt Legacy- plus modularer Doppelstruktur.
- 0 eingecheckte ungültige Source Maps.
- Höchstens 20 ausgelieferte Dino-spezifische Dateien einschließlich HTML, CSS, JavaScript-Chunks, Sprites und Lizenz-/README-Dateien; keine Datei kommt aus dem alten `public/dino`-Baum.
- Kein horizontaler Overflow in den drei Referenz-Viewports.
- Kein ungefragter Fokuswechsel beim Öffnen der Pausengame-Seite.
- Highscore über Reload und Wechsel zwischen direkter/eingebetteter Ansicht stabil.

## 12. Reproduzierbare Ausführungs- und Testfolge

### 12.1 Einmalige Vorbereitung

Aus dem Repository-Root:

```powershell
Set-Location .\src\client
node --version
npm ci
npx playwright install chromium webkit
```

`node --version` muss die Engine aus §0 erfüllen. Danach werden Vorphase und jeder folgende Commit mit `git status --short` begonnen und beendet. Bereits vorhandene, nicht zum Dino gehörende Änderungen dürfen nicht verändert oder bereinigt werden.

### 12.2 Gate nach der Vorphase

```powershell
rg -n "(offline|background_el|cloud|distance_meter|generated_sound_fx|horizon|trex)\.js" public/dino/index.html public/dino/src public/dino/polyfills ..\src
rg -n "sourceMappingURL" public/dino
Get-ChildItem public/dino -Recurse -Filter *.js | ForEach-Object { node --check $_.FullName; if ($LASTEXITCODE -ne 0) { throw "Syntaxfehler: $($_.FullName)" } }
npm run build
```

Erwartung: Der erste Befehl zeigt nur kanonische `public/dino/src`-Importe, keine Root-Legacy-Ziele; der zweite hat nach Cleanup keine Treffer; Syntaxcheck und Build enden mit Exitcode 0. `dist/dino/index.html` und beide Sprites sind vorhanden, `dist/dino` enthält keine `.map`- oder Root-Legacy-Dateien.

### 12.3 Automatisierte Pflichtgates nach der Migration

Aus `src/client` in dieser Reihenfolge:

```powershell
npm run lint
npm run lint:dino
npm run typecheck:dino
npm run test
npm run test:dino:unit
npm run test:dino:e2e
npm run build
npm run test:pausengame:e2e
```

Alle Befehle müssen Exitcode 0 liefern. `test:dino:e2e` ist datenbankfrei. Vor `test:pausengame:e2e` muss der reguläre Compose-Stack über `docker compose up -d` laufen; Frontend, Backend und Datenbank sind dann unter den im Repository dokumentierten Ports `5175`, `8000` und `3307` erreichbar. Die Fixture-Einrichtung bleibt Aufgabe von `src/client/e2e/global-setup.ts`, sofern `MUSEUM_E2E_MANAGED` nicht auf `1` gesetzt wurde. Der vollständige bestehende Integrationstest wird zusätzlich aus dem Repository-Root mit `pwsh src/scripts/run-e2e.ps1` ausgeführt. Bei einem Gasttest darf ausschließlich eine Response mit Status 401 und URL-Pfad `/archiv/api/auth/me` beziehungsweise dem durch den API-Proxy äquivalenten `/api/auth/me` ignoriert werden. Kein allgemeiner 401-/Console-Filter ist zulässig.

Nach dem Build zusätzlich prüfen:

```powershell
if (-not (Test-Path ..\..\dist\index.html)) { throw 'dist/index.html fehlt' }
if (-not (Test-Path ..\..\dist\dino\index.html)) { throw 'dist/dino/index.html fehlt' }
if (Get-ChildItem ..\..\dist\dino -Recurse -Filter *.map) { throw 'Dino-Source-Maps ausgeliefert' }
if (Test-Path .\vite.config.js) { throw 'vite.config.js überschattet TypeScript-Config' }
if (Test-Path .\vite.config.d.ts) { throw 'vite.config.d.ts ist generiertes Artefakt' }
rg -n "public/dino|polyfills/|sourceMappingURL" dino src/app/pages
```

Der letzte `rg`-Befehl muss ohne Treffer auf alte Laufzeitpfade enden; zulässige historische Erwähnungen stehen nur in `dino/README.md` und `dino/LICENSE.chromium`.

### 12.4 Manuelle Browser- und visuelle Abnahme

1. `npm run dev -- --host 127.0.0.1 --port 5180` starten und `/archiv/dino/index.html?testMode=1&seed=12345` öffnen.
2. DevTools-Konsole und Netzwerklog leeren. Idle, Start, Sprung, Ducken/Schnellfallen, Kollision, Game-over und Restart ausführen; danach müssen Console/Page Errors und fehlgeschlagene Dino-Requests bei null liegen.
3. `window.render_game_to_text()` nach Idle, Sprung, Ducken, Hindernis und Game-over aufrufen und Modus, Playerposition, Score, Highscore, Geschwindigkeit sowie Hindernisse mit dem sichtbaren Canvas vergleichen.
4. Bei 1280×720, 393×727 und 740×390 jeweils Screenshots von Idle, Lauf, Ducken, Game-over, Fehlerzustand und Fullscreen erstellen, tatsächlich öffnen und auf Clipping, Unschärfe, falsche Kollisionslage, Kontrast und horizontalen Overflow prüfen.
5. Während Lauf, Sprung, Pause und Game-over mehrfach zwischen den drei Viewports wechseln. Score, Modus und Hindernisfolge müssen erhalten bleiben; Canvas und Eingabekoordinaten müssen übereinstimmen.
6. Maus außerhalb und innerhalb des Canvas, Tastatur, Touch-Tap, Auf-/Ab-Swipe, `pointercancel` und einen zweiten gleichzeitigen Pointer prüfen. Jede erlaubte Geste erzeugt genau eine Aktion; außerhalb und durch den zweiten Pointer entsteht keine.
7. Rekord erzeugen, Reload durchführen, zwischen `/archiv/dino/`, `/archiv/dino/index.html` und `/archiv/pausengame` wechseln, Highscore zurücksetzen und erneut laden. Beide Direkt-URLs zeigen dieselbe Spielseite und denselben origin-lokalen Wert; Reset bleibt gelöscht.
8. 2x-Sprite blockieren: Spiel fällt ohne Console Error auf 1x zurück. Danach 1x-Sprite blockieren: innerhalb von 5 Sekunden erscheinen navigierbarer Fehlerzustand und `DINO_ERROR`; „Neu laden“ funktioniert.
9. `/archiv/pausengame` neu aufrufen: Fokus bleibt beim Museum. „Spiel starten“ aktiviert das Iframe; Header/Menu bleiben bedienbar. Host-Nachrichten mit falscher Version/Origin/Payload bleiben wirkungslos.
10. Sound ein-/ausschalten, neu laden und gespeicherten Mute-Zustand prüfen. Sprung, Treffer und Achievement sind unterscheidbar; vor erster Interaktion und während Pause/Fokusverlust erklingt nichts.
11. Fullscreen per Button und `F` öffnen, per `Esc` schließen. Beide Übergänge bewahren Zustand und erzeugen keine Layoutfehler.
12. Nach `npm run build` mit `npm run preview -- --host 127.0.0.1 --port 4180` die Direkt- und Integrationspfade erneut prüfen; anschließend dieselbe kurze Abfolge im Staging unter `/archiv/` durchführen.
13. Mit Tastatur allein die Museum-Controls in sichtbarer Reihenfolge bedienen und anschließend mit NVDA + Chromium mindestens Fokusname/Anleitung, Start, Pause, Game-over, neuen Highscore und Reset prüfen. Die Live-Region darf keine laufenden Frame-/Score-Meldungen erzeugen; bei emuliertem `prefers-reduced-motion: reduce` entfallen Intro-, Invertierungs- und Restart-Animationen.

Ein Prüfschritt gilt nicht durch das bloße Erzeugen eines Screenshots oder Logs als abgeschlossen: Artefakte müssen angesehen, Abweichungen dokumentiert und nach dem Fix erneut geprüft werden.

Dieser Plan entfernt zuerst ausschließlich bewiesen referenzlose Artefakte, baut danach das beobachtbare Sicherheitsnetz auf, korrigiert anschließend das Verhalten und migriert erst dann Build und Integration. Dadurch wird nicht nur weniger Code ausgeliefert: Das verbleibende Spiel wird verständlicher, testbarer und als Bestandteil des Museum-Archivs dauerhaft wartbar.
