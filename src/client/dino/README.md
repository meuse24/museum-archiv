# Dino-Pausengame

Das öffentliche, anmeldungslos erreichbare Spiel ist ein eigenständiger
Vite-Multi-Page-Einstieg unter `/archiv/dino/` und
`/archiv/dino/index.html`. Die Museumsseite `/archiv/pausengame` bindet es
über genau ein Iframe ein.

## Bedienung

- Leertaste oder Pfeil nach oben: springen
- Pfeil nach unten: ducken oder im Sprung schneller fallen
- Enter: nach Game-over neu starten
- F: Vollbild öffnen, Esc beendet es wieder
- sichtbare Optionen: reduzierte Geschwindigkeit, Sound und Highscore-Reset

Die eingebettete Museumsseite bietet Vollbild zusätzlich als sichtbaren
Schaltknopf an.

Der Highscore und die Soundeinstellung bleiben ausschließlich im lokalen
Browser gespeichert. Es gibt keine Übertragung an den Server.

## Entwicklung

Aus `src/client`:

```text
npm run lint:dino
npm run typecheck:dino
npm run test:dino:unit
npm run test:dino:e2e
npm run build
```

Der Produktionsbuild enthält keine Source-Maps. Beide Sprite-Auflösungen
werden von Vite gehasht ausgegeben; Sound wird erst nach einer
Benutzerinteraktion über Web Audio erzeugt.

## Herkunft

Die Spiellogik und Sprites basieren auf dem Chromium-Dino-Spiel. Die
beibehaltenen Dateien tragen ihre Copyright-Header; die Lizenz steht in
`LICENSE.chromium`.
