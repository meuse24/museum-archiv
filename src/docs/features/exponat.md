# Exponat-Besucherseite mit Vorlese-Funktion

## Übersicht

Die Besucherseite (`/exponat`) ist Teil der React-App. Sie zeigt ein einzelnes Exponat und bietet eine Vorlese-Funktion für die Beschreibung.

## Verwendung

### URL-Parameter

Die Seite unterstützt zwei URL-Parameter:

#### 🔐 Code-Parameter (empfohlen für öffentliche URLs)

```
https://museum-archiv.local/archiv/exponat?code=ebFA
```

Der `code`-Parameter verwendet verschleierte Codes anstelle numerischer IDs, um triviales Durchprobieren zu verhindern.

**Vorteile:**
- ✅ Nicht-sequenziell (verhindert Durchprobieren)
- ✅ Kurz und QR-Code-freundlich (4-5 Zeichen)
- ✅ Mit Checksum gegen Manipulation geschützt

#### ID-Parameter (intern, Fallback)

```
https://museum-archiv.local/archiv/exponat?id=159
```

Der `id`-Parameter funktioniert weiterhin für interne Zwecke und Admin-Zugriff.

### Beispiel-URLs

```bash
# Öffentlicher Zugriff mit Code (empfohlen)
https://museum-archiv.local/archiv/exponat?code=ebFA

# Interner Zugriff mit ID (Fallback)
https://museum-archiv.local/archiv/exponat?id=200

# Weiteres Beispiel mit Code
https://museum-archiv.local/archiv/exponat?code=eeC7
```

## Funktionen

### ✅ Anzeige

- **Titel**: Große, gut lesbare Überschrift
- **Optionales Titelbild**: Falls vorhanden, zentriert angezeigt
- **Beschreibung**: Formatierte Beschreibung mit guter Lesbarkeit
- **QR-Code**: Für Vitrinenbeschriftung (Download)

### 🔊 Vorlese-Funktion (Text-to-Speech)

Die Seite verwendet die **Web Speech API** (SpeechSynthesis) zum Vorlesen der Beschreibung:

#### Grundfunktionen

1. **Vorlesen starten**: Button "🔊 Beschreibung vorlesen"
2. **Vorlesen stoppen**: Button "⏹ Stopp" (erscheint während des Vorlesens)
3. **Status-Anzeige**: Zeigt "Liest vor...", "Fertig" oder "Gestoppt"

#### ⚙️ Erweiterte Einstellungen

Klicken Sie auf **"⚙️ Spracheinstellungen"** um das Einstellungs-Panel zu öffnen:

**Stimmenauswahl:**
- Wählen Sie aus allen verfügbaren Systemstimmen
- Deutsche Stimmen werden priorisiert angezeigt
- Gruppiert nach Sprache (Deutsch / Andere Sprachen)
- Beispiele: Google Deutsch, Microsoft Hedda, etc.

**Geschwindigkeit (Rate):**
- Bereich: 0.5x (sehr langsam) bis 2.0x (sehr schnell)
- Standard: 0.9x (optimiert für Verständlichkeit)
- Live-Vorschau beim Anpassen

**Tonhöhe (Pitch):**
- Bereich: 0.5 (tief) bis 2.0 (hoch)
- Standard: 1.0 (neutral)
- Ermöglicht Anpassung an persönliche Präferenzen

**Lautstärke (Volume):**
- Bereich: 0% (stumm) bis 100% (maximal)
- Standard: 100%
- Unabhängig von System-Lautstärke

**Test-Button:**
- Testen Sie Ihre Einstellungen mit "Hallo, dies ist ein Test"
- Ohne die Beschreibung vorlesen zu müssen

#### 📝 Text-Preprocessing

Für bessere Verständlichkeit werden folgende Optimierungen vorgenommen:

**Abkürzungen ausschreiben:**
- z.B. → zum Beispiel
- u.a. → unter anderem
- usw. → und so weiter
- bzw. → beziehungsweise
- etc. → et cetera
- evtl. → eventuell
- ca. → circa
- Nr. → Nummer
- Dr. → Doktor
- Prof. → Professor
- Str. → Straße

**Text-Normalisierung:**
- Mehrfache Leerzeichen werden entfernt
- Pausen bei Satzzeichen werden verbessert
- Bessere Betonung durch optimierte Zeichensetzung

#### 💾 Einstellungen speichern

Alle Einstellungen werden automatisch im Browser gespeichert (LocalStorage):
- Gewählte Stimme
- Geschwindigkeit
- Tonhöhe
- Lautstärke

Beim nächsten Besuch werden Ihre Präferenzen automatisch wiederhergestellt!

#### Browser-Kompatibilität

Die Web Speech API wird unterstützt von:

- ✅ Chrome/Edge (alle Versionen)
- ✅ Safari 14+
- ✅ Firefox 49+
- ⚠️ Ältere Browser zeigen Hinweis "Vorlese-Funktion nicht verfügbar"

## Fehlerbehandlung

### Ungültiger Code

```
https://museum-archiv.local/archiv/exponat?code=xyz
```
→ Zeigt Fehler: "Ungültiger Code in URL"

### Ungültige ID

```
https://museum-archiv.local/archiv/exponat?id=abc
```
→ Zeigt Fehler: "Ungültige oder fehlende Exponat-ID in URL"

### Fehlende Parameter

```
https://museum-archiv.local/archiv/exponat
```
→ Zeigt Fehler: "Ungültige oder fehlende Exponat-ID in URL"

### Nicht existierendes Exponat

```
https://museum-archiv.local/archiv/exponat?id=999999
https://museum-archiv.local/archiv/exponat?code=xxxxx
```
→ Zeigt Fehler: "Exponat wurde nicht gefunden."

## Technische Details

### API-Aufrufe

Die Seite unterstützt zwei API-Routen:

**Code-basiert (empfohlen):**
```
GET /api/v1/exponate/index.php/code/{code}
```
Beispiel: `/api/v1/exponate/index.php/code/ebFA`

**ID-basiert (intern):**
```
GET /api/v1/exponate/index.php/{id}
```
Beispiel: `/api/v1/exponate/index.php/200`

### ID-Verschleierung (ExponatCode)

Das System verwendet einen deterministischen Algorithmus zur Verschleierung von IDs:

**Encoding (ID → Code):**
1. XOR mit Secret-Key-basiertem Key
2. Base62-Encoding (0-9, a-z, A-Z)
3. Checksum-Anhängen (Schutz gegen Manipulation)

**Beispiele:**
- ID `1` → Code `eeC7`
- ID `200` → Code `ebFA`
- ID `1000` → Code `egjU`

Die Codes sind:
- Nicht-sequenziell (verhindert Durchprobieren)
- Kurz (4-5 Zeichen, QR-Code-freundlich)
- Mit Checksum geschützt
- Reversibel nur mit Secret Key

**Siehe auch:** `src/docs/features/exponat-code.md` für technische Details

### Integration in die App

Die Besucherseite wird aus der Exponat-Detailansicht verlinkt und nutzt immer den Code-Parameter.

**Beispiel-URL (Code):**
```
/archiv/exponat?code=ebFA
```

**API-Route (öffentlich):**
```
/api/v1/exponate/code/{code}
```

**Implementierung (Frontend):**
- `src/client/src/lib/exponatCode.ts` - Code-Encode/Decode
- `src/client/src/lib/qrLabel.ts` - QR-Download (mit Titel/ID)

## Barrierefreiheit

- ✅ Semantisches HTML
- ✅ Tastaturnavigation
- ✅ Screen-Reader-freundlich
- ✅ Vorlese-Funktion für sehbehinderte Benutzer
- ✅ Hoher Kontrast

## Sicherheit

### ID-Verschleierung

- ✅ **Code-System:** Verhindert triviales Durchprobieren von IDs
- ✅ **Checksum:** Schutz gegen Manipulation der Codes
- ✅ **Non-Sequential:** Codes sind nicht vorhersagbar
- ⚠️ **Kein Zugriffsschutz:** Exponat-Seite bleibt öffentlich zugänglich

**Was geschützt wird:**
- Verhindert sequenzielles Durchprobieren (id=1, id=2, id=3...)
- Codes können nicht geraten werden ohne Secret Key
- Zufällig geänderte Codes werden abgelehnt

**Was NICHT geschützt wird:**
- Keine Authentifizierung oder Zugriffskontrolle
- Bei kleinen ID-Bereichen theoretisch brute-forcebar
- Secret Key muss geheim bleiben

### Weitere Sicherheitsmaßnahmen

- Validierung der Exponat-ID und Codes
- Sichere API-Aufrufe mit Credentials
- XSS-Schutz durch textContent statt innerHTML (außer Meta-Daten)
- HTTPS empfohlen für Produktionsumgebung

**Siehe auch:** `src/docs/features/exponat-code.md` → Abschnitt "Sicherheitsüberlegungen"

## 💡 Empfohlene Einstellungen

Für beste Verständlichkeit empfehlen wir:

**Für ältere Besucher:**
- Geschwindigkeit: 0.7x - 0.8x
- Tonhöhe: 1.0
- Lautstärke: 100%
- Stimme: Weibliche Stimme (oft klarer)

**Für schnelles Anhören:**
- Geschwindigkeit: 1.2x - 1.5x
- Tonhöhe: 1.0
- Lautstärke: 100%
- Stimme: Nach Präferenz

**Für Kinder:**
- Geschwindigkeit: 0.8x - 1.0x
- Tonhöhe: 1.1 - 1.3 (etwas höher)
- Lautstärke: 100%
- Stimme: Freundlich klingende Stimme

**Für Präsentationen:**
- Geschwindigkeit: 0.9x - 1.0x
- Tonhöhe: 0.9 - 1.0
- Lautstärke: 100%
- Stimme: Autoritativ klingende Stimme

## 🎯 Tipps zur Nutzung

1. **Stimme testen**: Nutzen Sie den Test-Button, um verschiedene Stimmen zu vergleichen
2. **Schrittweise anpassen**: Ändern Sie nur einen Parameter auf einmal
3. **Browser-spezifisch**: Verschiedene Browser bieten unterschiedliche Stimmen
4. **System-Stimmen**: Windows, macOS und Linux haben unterschiedliche Standard-Stimmen
5. **Netzwerkstimmen**: Manche hochwertige Stimmen benötigen Internetverbindung

## 🔐 ID-Verschleierungssystem (ExponatCode)

Seit Version 2024-12-23 verwendet die Exponat-Ansicht ein Code-basiertes System zur Verschleierung von IDs.

### Übersicht

**Problem:**
- Sequenzielle IDs (`?id=1`, `?id=2`, ...) ermöglichen triviales Durchprobieren
- Besucher könnten alle Exponate systematisch durchgehen

**Lösung:**
- Codes statt IDs in öffentlichen URLs (`?code=ebFA`)
- Deterministischer Algorithmus (gleiche ID = gleicher Code)
- Mit Checksum gegen Manipulation geschützt

### Beispiele

| ID   | Code   | URL                              |
|------|--------|----------------------------------|
| 1    | eeC7   | `/archiv/exponat?code=eeC7`      |
| 200  | ebFA   | `/archiv/exponat?code=ebFA`      |
| 1000 | egjU   | `/archiv/exponat?code=egjU`      |

### Implementierung

**Frontend (React/TypeScript):**
- `src/client/src/lib/exponatCode.ts` - ExponatCode Utilities
- `src/client/src/app/pages/ExponatVisitorPage.tsx` - URL-Handling (code/id)
- `src/client/src/lib/qrLabel.ts` - QR-Download (mit Titel/ID)

**Backend (PHP):**
- `src/api/src/ExponatCode.php` - Encoding/Decoding Logik
- `src/api/exponate/index.php` - Route `/exponate/code/{code}`

### Verwendung

**Öffentlich (empfohlen):**
```
https://meuse24.info/archiv/exponat?code=ebFA
```

**Intern (Fallback):**
```
https://meuse24.info/archiv/exponat?id=200
```

### Technische Details

Für eine vollständige technische Dokumentation siehe:
- **`src/docs/features/exponat-code.md`** - Algorithmus, Sicherheit, Integration, Troubleshooting

**Wichtige Punkte:**
- Secret Key muss in PHP und JavaScript identisch sein
- Codes sind 4-5 Zeichen lang (Base62: 0-9, a-z, A-Z)
- XOR-basierte Verschleierung mit CRC32-Hash des Secrets
- Checksum verhindert zufällige Änderungen

## Zukünftige Erweiterungen

Mögliche Erweiterungen:

- 📷 Bildergalerie des Exponats
- 🔖 Lesezeichen-Funktion (Pause und später fortsetzen)
- ✅ ~~📱 QR-Code zum Scannen mit Mobilgerät~~ (implementiert)
- 💾 Exponat als PDF exportieren
- ✅ ~~🔗 Teilen-Funktion (Link kopieren)~~ (implementiert)
- 🖨️ Druck-optimierte Ansicht
- 🌍 Mehrsprachige Beschreibungen
