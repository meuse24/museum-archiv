# CSRF-Schutz

Der Schutz verhindert, dass eine fremde Seite im Namen einer angemeldeten
Sitzung schreibende Aufrufe auslöst. Die Endpunktreferenz steht in
[`api.md`](api.md).

## Verfahren

Modul: `src/api/src/csrf.php`.

- `museum_csrf_token()` erzeugt das Token bei Bedarf und legt es in der
  PHP-Session ab: 32 zufällige Bytes, hexadezimal also 64 Zeichen.
- `museum_csrf_verify()` liest den Header `X-CSRF-Token`, ersatzweise das
  Feld `csrf_token` aus dem POST-Body, und vergleicht mit `hash_equals`.
- Das Token rotiert nach 24 Stunden.
- Fehlt das Token, antwortet die API mit `csrf_token_missing` (403), stimmt es
  nicht, mit `csrf_token_invalid` (403). Beide Fälle werden protokolliert.

Der Client holt das Token über `GET /api/v1/auth/csrf-token` und hängt es in
`src/client/src/lib/api.ts` automatisch an jede Mutation. Nach einem
403 wegen CSRF verwirft er das gemerkte Token, sodass der nächste Aufruf ein
frisches holt; der fehlgeschlagene Aufruf muss wiederholt werden.

## Wer prüft, wer nicht

Geschützt sind alle Mutationen mit Sitzung:

- `POST /api/v1/auth/logout`
- `POST /api/v1/auth/password`
- `POST|PUT|PATCH|DELETE /api/v1/exponate` samt Beilagen und Werten
- `POST|PATCH|DELETE /api/v1/users` samt `invitation` und
  `password-reset-email`
- `POST|PATCH|DELETE /api/v1/kataloge`
- `POST /api/v1/aktenplan`
- `POST /api/v1/admin/wartung-ausfuehren`

Ohne CSRF-Prüfung kommen aus:

- alle `GET`-Anfragen, weil sie nichts verändern;
- `POST /api/v1/auth/login`, weil vor der Anmeldung keine Sitzung existiert;
- die öffentlichen Endpunkte für Einladung, Bestätigung und Passwort-Reset
  (`email-verification/request|confirm`, `initial-password/confirm`,
  `password-reset/request|confirm`).

Bei den öffentlichen Endpunkten wäre eine Session-CSRF-Prüfung wirkungslos:
Der Aufrufer ist abgemeldet, das Token müsste erst in einer eigens angelegten
Sitzung erzeugt werden und wäre für jeden Angreifer genauso abrufbar. Ihren
Schutz leisten das zufällige Einmal-Token aus der E-Mail, feste IP-Grenzen und
ein kontobezogener Cooldown. Alle Aktionen unter `/users/{id}/…` bleiben
dagegen adminpflichtig und CSRF-geschützt.

## Prüfen

Der zweite Aufruf muss `403` mit `csrf_token_missing` liefern. Zu den
`index.php`-Pfaden siehe [`api.md`](api.md).

```bash
# Token holen und Cookie merken
curl -c cookies.txt http://localhost:8000/api/v1/auth/index.php/csrf-token

# Mit Token: 204
curl -b cookies.txt -X POST \
  -H "X-CSRF-Token: <token>" \
  http://localhost:8000/api/v1/auth/index.php/logout

# Ohne Token: 403
curl -b cookies.txt -X POST \
  http://localhost:8000/api/v1/auth/index.php/logout
```

## Einen neuen Endpunkt schützen

```php
require __DIR__ . '/../../src/csrf.php';

if ($method === 'POST') {
    museum_require_login();
    museum_csrf_verify();
    // Fachlogik
}
```

Bei Adminrouten tritt `museum_require_role(['admin'])` an die Stelle von
`museum_require_login()`. Einen Schalter zum Abschalten der Prüfung gibt es
nicht, und er soll auch nicht entstehen: Wo eine Sitzung schreibt, gehört das
Token dazu.

## Zusammenspiel

Das Sitzungscookie ist `HttpOnly` und läuft mit `SameSite=Lax`, konfigurierbar
über `MUSEUM_SESSION_SAMESITE`. `SameSite` allein genügt nicht — es deckt
`POST` aus fremdem Kontext ab, nicht jede Variante —, deshalb bleibt das Token
die zweite Schranke.
