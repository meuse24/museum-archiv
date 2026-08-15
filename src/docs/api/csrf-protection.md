# CSRF-Schutz Dokumentation

Die öffentlichen Endpunkte `auth/login`, `auth/email-verification/request`,
`auth/email-verification/confirm`, `auth/initial-password/confirm`,
`auth/password-reset/request` und `auth/password-reset/confirm` benötigen keine
bestehende Sitzung und prüfen deshalb kein Session-CSRF-Token. Ihr Schutz sind
ein zufälliges Bearer-Token, feste IP-Limits und ein kontobezogener Cooldown.
Alle entsprechenden Aktionen unter `/users/{id}/...` bleiben adminpflichtig
und CSRF-geschützt.

## Übersicht

Dieser CSRF (Cross-Site Request Forgery) Schutz verhindert, dass Angreifer unauthorisierte Aktionen im Namen eines eingeloggten Users ausführen.

## Implementierung

### Server-Side

**Modul:** `api/src/csrf.php`

- `museum_csrf_token()`: Generiert/liefert CSRF-Token
- `museum_csrf_verify()`: Verifiziert CSRF-Token
- Token-Rotation nach 24h
- Timing-Attack-Safe Vergleich (`hash_equals`)

**Geschützte Endpoints:**
- ✅ `/api/v1/auth/logout` (POST)
- ✅ `/api/v1/auth/password` (POST)
- ✅ `/api/v1/exponate` (POST/PUT/PATCH/DELETE)
- ✅ `/api/v1/users` (POST/PATCH/DELETE)
- ✅ `/api/v1/kataloge` (POST/PATCH/DELETE)
- ✅ `/api/v1/aktenplan` (POST)

**NICHT geschützt:**
- `/api/v1/auth/login` (POST) - Kein Token vorhanden vor Login
- Alle GET-Requests - Read-only, kein CSRF-Risiko

### Client-Side

**Module:** `ui/app.js`

- `loadCsrfToken()`: Lädt Token vom Server
- `apiFetch()`: Fügt automatisch `X-CSRF-Token` Header bei Mutations hinzu
- `xhrUpload()`: Fügt Token bei File-Uploads hinzu
- Auto-Reload bei CSRF-Fehler (Request muss erneut ausgefuehrt werden)

**Token-Lifecycle:**
1. Bei Seitenload: Token laden wenn User eingeloggt
2. Nach Login: Token laden via `initAfterLogin()`
3. Bei jedem POST/PUT/PATCH/DELETE: Token im Header mitsenden
4. Bei 403 csrf_invalid: Token neu laden

## Testing

### Manueller Test

**1. Token-Generation testen:**
```bash
curl -c cookies.txt \
  http://localhost/museum/api/v1/auth/csrf-token \
  -H "Cookie: PHPSESSID=..."

# Erwartete Response:
# {"csrf_token":"64_hex_chars..."}
```

**2. Token-Validierung testen:**
```bash
# Mit Token (sollte funktionieren):
curl -b cookies.txt \
  http://localhost/museum/api/v1/auth/logout \
  -X POST \
  -H "X-CSRF-Token: YOUR_TOKEN_HERE"

# Ohne Token (sollte 403 geben):
curl -b cookies.txt \
  http://localhost/museum/api/v1/auth/logout \
  -X POST

# Erwartete Response:
# {"error":"csrf_token_missing","detail":"..."}
```

**3. UI-Integration testen:**
1. In Browser: Console öffnen
2. Einloggen
3. Prüfen: `state.csrfToken` sollte gesetzt sein
4. Network-Tab: POST-Requests sollten `X-CSRF-Token` Header haben
5. Exponat erstellen/ändern → sollte funktionieren
6. Console: `state.csrfToken = null` setzen
7. Exponat erstellen → sollte Fehler geben, Token wird neu geladen, Action erneut ausfuehren

### Automated Tests (TODO)

```php
// tests/CsrfTest.php
public function testCsrfTokenGeneration() {
    $token1 = museum_csrf_token();
    $this->assertIsString($token1);
    $this->assertEquals(64, strlen($token1));

    $token2 = museum_csrf_token();
    $this->assertEquals($token1, $token2); // Same session
}

public function testCsrfVerifySuccess() {
    $_SESSION['csrf_token'] = 'abc123';
    $_SERVER['HTTP_X_CSRF_TOKEN'] = 'abc123';

    museum_csrf_verify(); // Should not throw
    $this->assertTrue(true);
}

public function testCsrfVerifyFailure() {
    $_SESSION['csrf_token'] = 'abc123';
    $_SERVER['HTTP_X_CSRF_TOKEN'] = 'wrong';

    $this->expectException(/* ... */);
    museum_csrf_verify();
}
```

## Fehlerbehandlung

### Server

- `csrf_token_missing` (403): Token fehlt im Request
- `csrf_token_invalid` (403): Token stimmt nicht überein

### Client

- Bei 403 CSRF-Fehler: Token wird neu geladen
- Retry-Logik: User muss die Action erneut ausfuehren

## Security Notes

1. **SameSite=Lax** (bereits implementiert) + CSRF = Defense-in-Depth
2. **Token-Rotation** nach 24h verhindert Token-Fixierung
3. **Timing-Safe Vergleich** verhindert Timing-Attacks
4. **Session-gebunden**: Token ist an PHP-Session gekoppelt

## Wartung

### Neuen Endpoint schützen

```php
// 1. Include hinzufügen
require __DIR__ . '/../src/csrf.php';

// 2. Bei Mutations:
if ($method === 'POST') {
    museum_require_login();
    museum_csrf_verify();  // <-- HIER
    // ... Business Logic
}
```

### CSRF deaktivieren (NOT RECOMMENDED)

```php
// In csrf.php:
function museum_csrf_verify(): void {
    if (getenv('MUSEUM_CSRF_DISABLED') === '1') {
        return; // DANGER: Deaktiviert CSRF-Schutz!
    }
    // ... normal logic
}
```

## Kompatibilität

- ✅ Modern Browsers (Fetch API, localStorage)
- ✅ Mobile Safari
- ✅ Chrome/Firefox/Edge
- ⚠️ IE11: Nicht getestet (sollte funktionieren mit Polyfills)

## Performance

- Token-Generation: ~0.1ms (random_bytes)
- Token-Verify: ~0.01ms (hash_equals)
- Client-Overhead: +1 HTTP Request beim Init
- Vernachlässigbar

## Compliance

- ✅ OWASP Top 10: A01:2021 Broken Access Control
- ✅ OWASP CSRF Prevention Cheat Sheet
- ✅ CWE-352: Cross-Site Request Forgery

## Changelog

- 2025-12-21: Initial implementation
  - Token generation + verification
  - All mutation endpoints protected
  - Client-side integration
- Auto-reload on error (Request erneut ausfuehren)
