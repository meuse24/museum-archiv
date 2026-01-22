# Caching-Strategie

Die Museum-App nutzt mehrere Caching-Ebenen für optimale Performance.

## 🏗️ Caching-Architektur

```
Browser
  ├─ HTTP-Caching (statische Assets: HTML, JS, CSS, Bilder)
  ├─ LocalStorage-Caching (API-Daten: Listen, Referenzen)
  └─ API-Caching (Backend: ETags für Kategorien/Aktenplan)
```

---

## 1️⃣ HTTP-Caching (Statische Assets)

**Konfiguration:** `ui/.htaccess`

### HTML-Dateien
```
Cache-Control: public, max-age=300, must-revalidate
```
- **5 Minuten** Browser-Cache
- Nach 5 Min: ETag-Check (meist 304 Not Modified)
- **Zweck**: Balance zwischen Performance und Aktualität

### JavaScript & CSS
```
Cache-Control: public, max-age=3600, must-revalidate
```
- **1 Stunde** Browser-Cache
- Nach 1h: ETag-Check
- **Wichtig**: Bei Code-Änderungen ändert sich die Datei → ETag ändert sich → Browser lädt neu

### Bilder
```
Cache-Control: public, max-age=2592000, immutable
```
- **30 Tage** Browser-Cache, `immutable` (ändert sich nie)
- Maximale Performance

### Fonts
```
Cache-Control: public, max-age=31536000, immutable
```
- **1 Jahr** Browser-Cache
- Fonts ändern sich praktisch nie

---

## 2️⃣ LocalStorage-Caching (Frontend)

**Implementierung:** `ui/app.js:33-71`

### Cache-Version
```javascript
const CACHE_VERSION = 'v1';
```

**Zweck:** Globale Cache-Invalidierung
- Bei Breaking Changes: `CACHE_VERSION` auf `'v2'` erhöhen
- Alte Cache-Keys werden ignoriert
- Nutzer bekommen automatisch frische Daten

### Referenzdaten (Kategorien, Aktenplan)
```javascript
const REF_CACHE_TTL = 24 * 60 * 60 * 1000; // 24 Stunden
```

**Verhalten:**
1. Erste Anfrage: API-Call → Daten in LocalStorage speichern
2. Folgende Anfragen (< 24h): Aus LocalStorage laden
3. Nach 24h: API-Call → Cache erneuern

**Warum 24h?**
- Kategorien/Aktenplan ändern sich selten
- Reduziert Server-Last erheblich
- Bei Admin-Änderungen: User sieht neue Daten spätestens am nächsten Tag

### Listen-Daten (Exponate)
```javascript
const LIST_CACHE_TTL = 5 * 60 * 1000; // 5 Minuten
```

**Stale-While-Revalidate Pattern:**
1. Zeige gecachte Daten sofort (< 5 Min alt)
2. Lade frische Daten im Hintergrund
3. Update UI mit "aktuell" Label

**Vorteile:**
- Instant UI (keine Wartezeit)
- Immer relativ aktuelle Daten
- Gute UX

### Cache wird geleert bei:
- **Logout** (`cacheClearAll()` in app.js:2544)
- **Cache-Version-Erhöhung** (alte Keys werden nicht gefunden)

---

## 3️⃣ API-Caching (Backend)

**Implementierung:** `api/src/http.php:170-199`

### ETags für Kategorien & Aktenplan
```php
museum_send_json_with_etag($data, 200, $cacheTtl = 3600);
```

**Funktionsweise:**
1. Server berechnet ETag: `sha1(json_encode($data))`
2. Browser sendet bei nächstem Request: `If-None-Match: "etag"`
3. Daten unverändert? → `304 Not Modified` (keine Daten übertragen)
4. Daten geändert? → `200 OK` + neue Daten + neuer ETag

**Performance-Gewinn:**
- `304`-Response: ~100 Bytes (statt mehrere KB Daten)
- Schnellere Response-Zeit
- Weniger Bandbreite

**Cache-Control Header:**
```
Cache-Control: public, max-age=3600
```
- Browser/Proxies dürfen 1 Stunde cachen
- Danach: ETag-Check

---

## 🚀 Deployment: Cache-Invalidierung

### Szenario: Code-Update (app.js geändert)

**Problem:** Benutzer haben alte app.js im Browser-Cache

**Lösung 1: Cache-Version erhöhen (Empfohlen)**
```javascript
// In ui/app.js
const CACHE_VERSION = 'v2'; // war 'v1'
```
- LocalStorage-Cache wird ungültig
- Benutzer bekommen frische API-Daten

**Lösung 2: Dateinamen versionieren (Optimal für Produktion)**
```html
<!-- Vor Deploy: -->
<script src="app.js"></script>

<!-- Nach Deploy: -->
<script src="app.v2.js"></script>
<!-- oder -->
<script src="app.js?v=2"></script>
```
- Neue URL → Browser lädt sofort neue Datei
- **Empfehlung**: Build-Script, das automatisch Versions-Hash anhängt

**Lösung 3: Benutzer-Hinweis**
- Migration-Checklist enthält: "Browser-Cache leeren nach Deploy"
- Benutzer mit `Ctrl+F5` informieren

---

## 🔧 Cache-Probleme beheben

### Problem: Benutzer sieht alte Version nach Deploy

**Ursache:** Browser-Cache hält alte Dateien fest

**Lösung:**
1. **Sofort**: `Ctrl+F5` (Hard-Reload)
2. **Präventiv**: `CACHE_VERSION` in app.js erhöhen vor Deploy
3. **Optimal**: Versionierte Dateinamen (siehe oben)

### Problem: LocalStorage-Daten veraltet

**Ursache:** TTL noch nicht abgelaufen

**Lösung:**
```javascript
// In Browser-Konsole:
localStorage.clear();
// oder nur Museum-Cache:
Object.keys(localStorage).forEach(key => {
  if (key.startsWith('museum_cache_')) {
    localStorage.removeItem(key);
  }
});
```

### Problem: API gibt alte Daten (trotz DB-Änderung)

**Ursache:** ETag-Cache oder Browser-Cache

**Lösung:**
- Server-seitig: Keine (ETag ist korrekt → bei DB-Änderung ändert sich ETag)
- Client-seitig: Hard-Reload (`Ctrl+F5`)

---

## 📊 Empfohlene Deployment-Workflow

### Vor jedem Deploy:

1. **Code-Änderungen?**
   - **JA**: `CACHE_VERSION` in `ui/app.js` erhöhen
   - **NEIN**: Nichts tun

2. **Breaking API-Changes?**
   - Cache-Control-Header prüfen/anpassen
   - Ggf. ETag-Logik prüfen

3. **Nach Deploy:**
   - Selbst testen: `Ctrl+F5`
   - Benutzer informieren: "Bitte Browser-Cache leeren bei Problemen"

---

## 🎯 Zusammenfassung: Ist das Caching zu aggressiv?

### ✅ **LocalStorage-Caching: Perfekt ausbalanciert**
- Referenzen 24h: ✅ Ändern sich selten
- Listen 5 Min: ✅ Gute Balance
- Cache bei Logout geleert: ✅

### ⚠️ **HTTP-Caching: War zu aggressiv (jetzt behoben)**
- **Vorher**: Kein Cache-Control → Browser-Heuristik (Tage/Wochen!)
- **Jetzt**: Klare TTLs (HTML 5 Min, JS/CSS 1h, Bilder 30d)
- **Ergebnis**: Viel besser für Development & Produktion

### 🔧 **Empfehlungen:**

1. **Development (lokal):**
   - Aktuelle Config ist gut
   - Bei Problemen: `Ctrl+F5`

2. **Produktion (Remote):**
   - Vor Deploy: `CACHE_VERSION` erhöhen
   - Oder: Versionierte Dateinamen (`app.v2.js`)
   - Benutzer-Hinweis: "Nach Updates Browser-Cache leeren"

3. **Optimal (zukünftig):**
   - Build-System mit automatischem Cache-Busting
   - Dateinamen mit Content-Hash: `app.a3f4b2c.js`
   - Dann: Sehr lange Cache-TTLs möglich (1 Jahr)

---

## 🛠️ Cache-Debugging

### Browser DevTools (F12)

**Network-Tab:**
- `(disk cache)` = Aus Browser-Cache
- `304 Not Modified` = ETag-Check erfolgreich
- `200 OK` + klein = Aus Cache, aber neu validiert
- `200 OK` + groß = Frische Daten vom Server

**Application-Tab → Local Storage:**
- Alle `museum_cache_v1_*` Einträge anzeigen
- Manuell löschen möglich

**Console:**
```javascript
// Cache-Status prüfen
Object.keys(localStorage).filter(k => k.startsWith('museum_cache_'))

// Cache leeren
localStorage.clear()
```

---

**Fazit:** Die Caching-Strategie ist jetzt **optimal konfiguriert**! ✅
