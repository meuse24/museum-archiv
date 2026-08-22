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

Die Soundeinstellung und der persönliche Highscore bleiben im lokalen Browser.
Zusätzlich führt das Backend unter `/archiv/api/v1/pausengame/index.php` einen
gemeinsamen Bestwert dieser Installation: Beim Start holt ihn
`RemoteHighScoreStore`, nach einem Lauf meldet er einen neuen Rekord dorthin.
Angezeigt wird der höhere der beiden Werte. Übertragen wird ausschließlich diese
eine Zahl - keine Namen, keine Kennungen. Ist der Server nicht erreichbar,
verhält sich das Spiel wie zuvor rein lokal; im Testmodus (`?testMode=1`) bleibt
der Netzzugriff abgeschaltet.

## Steuerung mit Zeiger und Finger

Klicks, Tipps und Wischgesten werden auf der gesamten Flaeche angenommen, nicht
nur auf dem Spielfeld: Eingebettet ist das die Karte rund um das Spiel,
eigenstaendig die ganze Seite. So laesst sich spielen, ohne mit Finger oder
Zeiger die Sicht auf den Dino zu verstellen. Bedienelemente darin - Schaltflaechen,
Kaestchen und ihre Beschriftungen - bleiben ausgenommen und tun weiterhin das,
wofuer sie da sind. Der Body traegt dafuer `touch-action: none`, damit der Browser
einen Wisch nicht vorher als Scrollen abfaengt.

## Farben

Die Chromium-Sprites sind einfarbig grau; eingefaerbt werden sie beim Zeichnen
ueber `CanvasRenderingContext2D.filter`. Alle Farbentscheidungen stehen in
`src/config/palette.js`: Himmel, Boden und Sonne als Farbwerte, Dino, Wolken,
Kakteen, Boden und Score als Filterketten. Die Flaeche rund um das Spielfeld
traegt das Gold der Museum-Kopfzeile und steht als `--dino-card` in
`styles/dino.css`.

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
