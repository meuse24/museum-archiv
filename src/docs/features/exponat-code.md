# Exponat Code - ID Obfuscation System

## Übersicht

Das ExponatCode-System verschleiert numerische Exponat-IDs in öffentlichen URLs durch kurze alphanumerische Codes. Dies verhindert, dass Besucher durch einfaches Durchprobieren von Nummern auf alle Exponate zugreifen können.

**Beispiel:**
- Interne ID: `200`
- Öffentlicher Code: `ebFA`
- URL: `https://meuse24.info/museum/ui/exponat.html?code=ebFA`

## Motivation

### Problem
Öffentliche URLs mit sequenziellen IDs ermöglichen triviales Durchprobieren:
```
exponat.html?id=1
exponat.html?id=2
exponat.html?id=3
...
```

### Lösung
Verschleierte Codes sind:
- ✅ Kurz (4-5 Zeichen, QR-Code-freundlich)
- ✅ Nicht-sequenziell (ID 200 → `ebFA`, ID 201 → `eaHE`)
- ✅ Deterministisch (gleiche ID = gleicher Code)
- ✅ Mit Checksum (schutz gegen Manipulation)
- ✅ Reversibel (nur mit Secret Key)

## Technische Implementierung

### Algorithmus

**Encoding (ID → Code):**
```
1. XOR-Key = CRC32(SECRET) & 0xFFFF
2. Obfuscated = ID XOR XOR-Key
3. Base62 = Base62-Encode(Obfuscated)
4. Checksum = (ID * 7) % 62
5. Code = Base62 + Checksum
```

**Decoding (Code → ID):**
```
1. Checksum = letztes Zeichen
2. Encoded = Code ohne letztes Zeichen
3. Obfuscated = Base62-Decode(Encoded)
4. XOR-Key = CRC32(SECRET) & 0xFFFF
5. ID = Obfuscated XOR XOR-Key
6. Validiere Checksum
```

### Secret Key

**WICHTIG:** Der Secret Key muss identisch in PHP und JavaScript sein!

```php
// PHP: api/src/ExponatCode.php
private const SECRET = 'museum2024-secret-key-change-this';
```

```javascript
// JavaScript: ui/exponat-code.js
static SECRET = 'museum2024-secret-key-change-this';
```

**Sicherheitshinweis:** Ändere den Secret Key in einer Produktionsumgebung!

### Base62 Alphabet

```
0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ
```

Base62 wurde gewählt, weil es:
- URL-sicher ist (keine Sonderzeichen)
- Kompakte Codes erzeugt
- Gut lesbar ist (keine Verwechslungen wie O/0)

## Code-Beispiele

### PHP Verwendung

```php
require __DIR__ . '/api/src/ExponatCode.php';

// Encoding
$id = 200;
$code = ExponatCode::encode($id);  // → "ebFA"

// Decoding
$code = 'ebFA';
$id = ExponatCode::decode($code);  // → 200

// Ungültiger Code
$invalid = ExponatCode::decode('xyz');  // → null
```

### JavaScript Verwendung

```javascript
// Encoding
const id = 200;
const code = ExponatCode.encode(id);  // → "ebFA"

// Decoding
const code = 'ebFA';
const id = ExponatCode.decode(code);  // → 200

// Ungültiger Code
const invalid = ExponatCode.decode('xyz');  // → null
```

## Integration

### 1. API (PHP)

**Datei:** `api/exponate/index.php`

```php
require __DIR__ . '/../src/ExponatCode.php';

// Neue Route für Code-basierte Abfragen
if (count($segments) === 2 && $segments[0] === 'code' && !empty($segments[1])) {
    $decodedId = ExponatCode::decode($segments[1]);
    if ($decodedId !== null) {
        $route = 'item';
        $routeExponatId = $decodedId;
    } else {
        museum_send_error('not_found', 404, ['message' => 'Invalid code']);
    }
}
```

**API-Endpunkte:**
- `GET /api/v1/exponate/index.php/code/{code}` - Exponat per Code abrufen
- `GET /api/v1/exponate/index.php/{id}` - Exponat per ID (intern, weiterhin verfügbar)

### 2. Frontend (JavaScript)

**Datei:** `ui/exponat.html`

```javascript
// URL-Parameter auslesen
const codeParam = urlParams.get('code');
const idParam = urlParams.get('id');

if (codeParam) {
    // Öffentlicher Zugriff mit Code
    exponatId = ExponatCode.decode(codeParam);
    exponatCode = codeParam;
} else if (idParam) {
    // Interner Zugriff mit ID (Fallback)
    exponatId = parseInt(idParam, 10);
    exponatCode = ExponatCode.encode(exponatId);
}
```

### 3. QR-Code Generierung

**Hauptapp (index.html / app.js):**

```javascript
const code = ExponatCode.encode(state.selectedId);
const targetUrl = `${baseUrl}/exponat.html?code=${code}`;

new QRCode(container, {
    text: targetUrl,
    width: 180,
    height: 180
});
```

**Exponat-Seite (exponat.html):**

```javascript
const publicUrl = `${baseUrl}?code=${exponatCode}`;

new QRCode(container, {
    text: publicUrl,
    width: 200,
    height: 200
});
```

## Test-Daten

### Encoding-Beispiele

| ID   | Code   | URL                                              |
|------|--------|--------------------------------------------------|
| 1    | `eeC7` | `exponat.html?code=eeC7`                        |
| 2    | `eeBe` | `exponat.html?code=eeBe`                        |
| 10   | `eeJ8` | `exponat.html?code=eeJ8`                        |
| 100  | `eebi` | `exponat.html?code=eebi`                        |
| 200  | `ebFA` | `exponat.html?code=ebFA`                        |
| 500  | `e8fs` | `exponat.html?code=e8fs`                        |
| 1000 | `egjU` | `exponat.html?code=egjU`                        |

### Test-Skripte

**PHP-Test:**
```bash
php test-codes.php
```

**JavaScript-Test:**
Öffne im Browser: `test-js-decode.html`

## URL-Struktur

### Öffentliche URLs (empfohlen)

```
https://meuse24.info/museum/ui/exponat.html?code=ebFA
                                                   ^^^^
                                                   Code statt ID!
```

### Interne URLs (Fallback)

```
https://meuse24.info/museum/ui/exponat.html?id=200
                                                ^^^
                                                Funktioniert weiterhin für Admin
```

## Verwendungsorte

| Komponente           | Funktion                      | Parameter  |
|---------------------|-------------------------------|------------|
| `exponat.html`      | Öffentliche Exponat-Ansicht   | `?code=`   |
| `index.html` QR     | QR-Code in Hauptapp           | `?code=`   |
| `index.html` Button | "Exponat-Seite" öffnen        | `?code=`   |
| `exponat.html` QR   | QR-Code auf Exponat-Seite     | `?code=`   |
| `exponat.html` Copy | URL-Kopieren-Button           | `?code=`   |

## Sicherheitsüberlegungen

### Was schützt der Code?

✅ **Verhindert triviales Durchprobieren**
- Codes sind nicht-sequenziell
- Ohne Secret Key nicht vorhersagbar

✅ **Checksum gegen Manipulation**
- Zufällig geänderte Codes werden abgelehnt
- Beispiel: `ebFA` → `ebFB` = ungültig

### Was schützt der Code NICHT?

❌ **Keine Authentifizierung**
- Exponat-Seite ist öffentlich zugänglich
- Codes bieten keine Zugriffskontrolle

❌ **Keine Verschlüsselung**
- Mit dem Secret Key kann jeder ID↔Code konvertieren
- Secret sollte trotzdem geheim bleiben

❌ **Kein Schutz gegen Brute-Force**
- Bei kleinen ID-Bereichen (1-1000) theoretisch durchprobierbar
- In der Praxis aber unpraktisch

### Best Practices

1. **Secret Key ändern:** In Produktion eigenen Secret verwenden
2. **HTTPS verwenden:** URLs immer über HTTPS übertragen
3. **Interne IDs schützen:** ID-Parameter nur für Admin-Zugriff
4. **Logs überwachen:** Verdächtige Code-Scanning-Aktivitäten erkennen

## Kompatibilität

### Browser

- **Alle modernen Browser** (Chrome, Firefox, Safari, Edge)
- **IE 11:** ⚠️ Möglicherweise inkompatibel (ES6 Class Syntax)

### PHP

- **Mindestversion:** PHP 7.4+
- **Empfohlen:** PHP 8.0+

## Deployment

### 1. Lokale Entwicklung

Dateien sind bereits im Projekt enthalten:
```
api/src/ExponatCode.php     # Aktive PHP-Version
src/client/src/lib/exponatCode.ts  # TypeScript-Version im Frontend
```

### 2. Provider-Upload

```powershell
.\upload-hashids.ps1
```

Lädt hoch:
- `api/src/ExponatCode.php`
- `api/exponate/index.php`
- `ui/exponat-code.js`
- `ui/exponat.html`
- `ui/index.html`
- `ui/app.js`

### 3. Verifikation

**API-Test:**
```bash
curl https://meuse24.info/museum/api/v1/exponate/index.php/code/ebFA
```

**Browser-Test:**
```
https://meuse24.info/museum/ui/exponat.html?code=ebFA
```

## Troubleshooting

### Problem: "Ungültiger Code in URL"

**Ursache:** JavaScript und PHP verwenden unterschiedliche Secrets oder Algorithmen

**Lösung:**
1. Secrets in beiden Dateien vergleichen
2. Test-Script ausführen: `php test-codes.php` und `test-js-decode.html` öffnen
3. Browser-Cache leeren (Strg+F5)

### Problem: QR-Code enthält `?id=` statt `?code=`

**Ursache:** Alte JavaScript-Version im Browser-Cache

**Lösung:**
1. Browser-Cache leeren (Strg+F5)
2. Verifizieren dass `exponat-code.js` eingebunden ist
3. Prüfen: `index.html` muss `<script src="exponat-code.js"></script>` enthalten

### Problem: Codes ändern sich nach Neustart

**Ursache:** Secret Key wurde geändert

**Lösung:**
- Secret Key sollte **niemals** geändert werden nach Produktion
- Alle bestehenden QR-Codes würden ungültig werden
- Falls nötig: Migration aller QR-Codes durchführen

## FAQ

**Q: Kann ich den Secret Key ändern?**
A: Ja, aber NUR vor dem ersten Produktionseinsatz. Danach würden alle QR-Codes ungültig.

**Q: Sind die Codes sicher genug?**
A: Für öffentliche Exponat-Seiten: Ja. Für sensible Daten mit Zugriffskontrolle: Nein, verwende stattdessen echte Authentifizierung.

**Q: Wie lang sind die Codes?**
A: Typisch 4-5 Zeichen. Hängt von der ID-Größe ab.

**Q: Kann ich die URL von Code zurück zu ID ändern?**
A: Ja, beide Formate werden unterstützt. `?id=200` funktioniert weiterhin für interne Zwecke.

**Q: Was passiert bei ungültigen Codes?**
A: Die API gibt einen 404-Fehler zurück. Das Frontend zeigt "Ungültiger Code in URL".

## Weiterführende Dokumentation

- **API-Dokumentation:** `src/docs/api/api.md`
- **Datenbank-Schema:** `src/database/v2/01_ddl.sql`, hergeleitet in `src/docs/database/Data_Migration.md`
- **CSRF-Protection:** `src/docs/api/csrf-protection.md`

## Changelog

### 2024-12-23 - Initial Implementation
- ExponatCode.php (PHP-Implementation)
- exponat-code.js (JavaScript-Implementation)
- API-Integration mit `/code/{code}` Route
- QR-Code-Integration in Hauptapp und Exponat-Seite
- URL-Copy-Button verwendet Codes
- ID-Badge auf exponat.html entfernt

---

© 2024-2025 Günther Meusburger
