# Caching-Strategie

Drei Ebenen halten die Anwendung schnell, ohne veraltete Daten anzuzeigen:
statische Assets im Browser, Serverantworten im React-Query-Cache und
ETag-Revalidierung auf der API.

---

## 1. Statische Assets

Vite hängt beim Build einen Content-Hash an jeden Dateinamen
(`assets/index-a3f4b2c.js`). Ändert sich der Code, ändert sich der Name, und
der Browser lädt die neue Datei ohne Zutun. Cache-Busting von Hand - erhöhte
Versionsnummern, `?v=2`, Aufforderungen zum Leeren des Browser-Caches - ist
damit gegenstandslos.

`src/client/public/.htaccess` enthält deshalb nur die SPA-Weiterleitung auf
`index.html` und keine eigenen `Cache-Control`-Header. `index.html` selbst
darf nicht dauerhaft gecacht werden, weil sie auf die gehashten Dateien
verweist.

## 2. React Query (Frontend)

Serverdaten liegen ausschliesslich im Query-Cache, nicht im LocalStorage. Die
`staleTime` bestimmt, wie lange eine Antwort ohne Nachfrage weiterverwendet
wird:

| Daten | staleTime | Fundstelle |
| --- | --- | --- |
| Kataloge (Zuordnungen, Standorte, Epochen ...) | 5 Minuten | `CATALOG_STALE_TIME` in `src/client/src/app/api/catalogs.ts` |
| Exponatlisten und Einzelexponate | 5 Minuten | `src/client/src/app/api/hooks.ts` |
| Aktenplan | 24 Stunden | `src/client/src/app/api/hooks.ts` |
| Angemeldeter Benutzer (`/auth/me`) | 5 Minuten | `src/client/src/app/api/hooks.ts` |
| Wartungsstand im Adminbereich | 60 Sekunden | `src/client/src/app/pages/admin/WartungsPanel.tsx` |

Nach einer Mutation wird der betroffene Query-Key invalidiert; auf einen
Ablauf der `staleTime` wartet niemand. LocalStorage wird nur noch für die
Vorleseeinstellungen der Besucherseite verwendet
(`src/client/src/app/pages/exponatVisitor/useSpeechSettings.ts`).

## 3. ETags (Backend)

`museum_send_json_with_etag()` in `src/api/src/http.php` bildet `sha1()` über
die serialisierte Antwort und beantwortet ein passendes `If-None-Match` mit
`304 Not Modified` - rund hundert Byte statt der vollen Nutzlast.

Der Parameter `$maxAgeSeconds` steht bei allen Aufrufern auf `0`, sowohl für
die Kataloge (`src/api/v1/kataloge/index.php`) als auch für den Aktenplan
(`src/api/v1/aktenplan/index.php`). Das ist Absicht: Beide Bestände werden im
laufenden Betrieb nacherfasst und umbenannt. Ein positives `max-age` würde
einen umbenannten Katalogwert bis zu dessen Ablauf im Browser stehen lassen,
ohne dass der Server davon erfährt. Der Integrationstest
`src/api/tests/integration/katalog_frische.php` hält genau das fest: kein
`max-age`, dafür Revalidierung und `304`, wenn sich nichts geändert hat.

---

## Cache-Probleme eingrenzen

Im Netzwerk-Tab der DevTools zeigt `304 Not Modified` eine erfolgreiche
Revalidierung, `(disk cache)` eine Antwort aus dem Browser-Cache. Sieht die
Oberfläche trotz Änderung in der Datenbank alt aus, liegt es fast immer an
einer noch nicht invalidierten Query - nicht am HTTP-Caching. Die React Query
Devtools (im Entwicklungsmodus eingebunden) zeigen Alter und Status jedes
Eintrags.
