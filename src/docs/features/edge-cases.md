# Edge Cases (Draft)

Status: initial gesammelt, muss gegen Backend/Legacy geprüft werden.

- Objektart-Wechsel: Detailtabellen-Daten werden ersetzt; Warnung nötig.
- Titelbild-Regel: Max. ein Titelbild pro Exponat.
- Medien-Cleanup: Medien sollen beim Löschen eines Exponats entfernt werden.
- Auth: 401/403 Redirects auf Login; Session-Timeout-Handhabung klären.
- CSRF: Fehlertypen (`csrf_token_missing`, `csrf_token_invalid`) und Token-Rotation prüfen.
- Druck: Print-Routen liefern HTML; prüfen, ob Auth/CSRF nötig.
- Duplicate-Fehler: `duplicate_inventarnummer` (Exponat), `duplicate_titelbild` (Media) → 409.
- Pagination-Varianten: Liste unterstützt `page/pageSize` oder `limit/offset`; Response-Shape ändert sich (Objekt mit Metadaten vs. Array).
- Upload-Limits: Bilder werden auf 2048px/750KB JPEG konvertiert (Defaults, per ENV anpassbar); Non-Image-Dateien werden ohne Konvertierung gespeichert.
- Logout: benötigt CSRF-Token; ansonsten 403 (`csrf_token_missing`/`invalid`).
- API-Pfade: Ohne `index.php` im Pfad (z. B. `/api/v1/auth/login`) liefert Apache 404; PATH_INFO-Variante (`/api/v1/auth/index.php/login`) nutzen oder Rewrite anpassen.
- Sammlung/Detail Exponate: PATH_INFO nötig (`/api/v1/exponate/index.php`, `/api/v1/exponate/index.php/{id}`).
- Filter-Validierung: Ungültige Filter (z. B. `objekt_typ=foobar`) liefern `validation_error` mit `fields`-Map.
- Mutations: CSRF-Token im Header `X-CSRF-Token` nötig (z. B. POST/DELETE auf Exponate/Media/User).
- Media Titelbild: Upload erlaubt mehrere `ist_titelbild=1`, API verhindert dies **nicht** (kein 409), d. h. Client sollte selbst sicherstellen, dass max. 1 Titelbild markiert ist.
- Dirty-Check: View-Wechsel (Liste/anderes Exponat/Logout) bricht ab, wenn Formular dirty ist, außer man bestätigt Abwurf.
- Objektart-Wechsel: Detaildaten werden gelöscht/neu initialisiert; Confirm-Dialog zeigt Hinweis.
- Cache: list/ref-Caches in localStorage (5min/24h). Nach Logout werden Caches geleert; bei kaputtem Cache gibt es Fallback auf frische Fetches.
- Backend-Validierung: Fehlermeldungen werden feldnah angezeigt, andere Fehler nur Toast; required/invalid Codes aus `fields`-Map.

TODO:
- Weitere Edge Cases aus realer Nutzung ergänzen.
- Genaue Fehlermeldungsformen dokumentieren (Shape, Codes).
