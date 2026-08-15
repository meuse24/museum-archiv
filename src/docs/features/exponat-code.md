# ExponatCode — technische Details

Ergänzt den Überblick in [`exponat.md`](exponat.md#id-verschleierung-exponatcode)
um Algorithmus, Sicherheitsabwägung und einen bekannten offenen Punkt.

## Motivation

Die Besucherseite ist ohne Anmeldung erreichbar (`GET /api/v1/exponate/code/{code}`,
einzige nicht-authentifizierte Exponatroute). Sequenzielle IDs in der URL
(`?id=1`, `?id=2`, …) würden triviales Durchprobieren des gesamten Bestands
erlauben. Der Code ersetzt die ID in öffentlichen URLs durch einen kurzen,
nicht-sequenziellen, prüfsummengesicherten Wert — deterministisch, damit
dieselbe ID immer denselben Code ergibt, und nur mit dem Secret Key
umkehrbar.

## Algorithmus

Implementiert in `src/api/src/ExponatCode.php` (PHP) und
`src/client/src/lib/exponatCode.ts` (TypeScript) — beide müssen dasselbe
Ergebnis liefern, weil das Frontend Codes selbst erzeugt (QR-Code, Teilen-Link)
und das Backend sie unabhängig davon entschlüsselt.

**Encoding (ID → Code):**

```
1. XOR-Key   = CRC32(SECRET) & 0xFFFF
2. Obfuscated = ID XOR XOR-Key
3. Base62     = Base62-Encode(Obfuscated)
4. Checksum   = Alphabet[(ID * 7) % 62]
5. Code       = Base62 + Checksum
```

**Decoding (Code → ID):** genau umgekehrt — letztes Zeichen als Checksum
abtrennen, Rest Base62-dekodieren, mit demselben XOR-Key zurückrechnen, dann
die Checksum der gewonnenen ID gegen das abgetrennte Zeichen prüfen. Stimmt
sie nicht überein oder enthält der Code ein Zeichen außerhalb des Alphabets,
liefert `decode()` `null`.

**Alphabet:** `0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ`
(Base62) — URL-sicher, kompakt, ohne die XOR-Verschleierung selbst wäre
`0`/`O` oder `1`/`l` verwechselbar; die Groß-/Kleinschreibung bleibt hier
bewusst relevant.

### Beispiele

| ID | Code | URL |
|---|---|---|
| 1 | `eeC7` | `/archiv/exponat?code=eeC7` |
| 200 | `ebFA` | `/archiv/exponat?code=ebFA` |
| 1000 | `egjU` | `/archiv/exponat?code=egjU` |

## Wo der Code entsteht und verwendet wird

| Ort | Datei |
|---|---|
| Encode/Decode (Backend) | `src/api/src/ExponatCode.php` |
| Encode/Decode (Frontend) | `src/client/src/lib/exponatCode.ts` |
| Öffentliche Route | `src/api/v1/exponate/index.php` — Segment `code/{code}`, dekodiert vor jedem Zugriff |
| Besucherseite | `src/client/src/app/pages/ExponatVisitorPage.tsx` — liest `?code=` oder `?id=` |
| QR-Code / Teilen-Link | `src/client/src/lib/qrLabel.ts` |
| Integrationstest | `src/api/tests/integration/besucherzugriff.php` |

Aufruf, wie er tatsächlich beim Server ankommt (zur Pfadform siehe
[`../api/api.md`](../api/api.md#pfadform-so-werden-die-endpunkte-wirklich-aufgerufen)):

```
GET /api/v1/exponate/index.php/code/ebFA
```

## Sicherheitsabwägung

**Was der Code leistet:**
- Verhindert sequenzielles Durchprobieren (`id=1, id=2, id=3, …`).
- Ohne Secret Key ist ein gültiger Code für eine gewählte ID nicht
  konstruierbar.
- Eine zufällig veränderte Codeziffer scheitert an der Checksum.

**Was der Code nicht leistet — bewusst:**
- Keine Authentifizierung. Die Seite bleibt öffentlich; der Code regelt
  ausschließlich, *welches* Exponat sichtbar ist, nicht *ob* überhaupt.
- Kein kryptografischer Schutz. XOR mit einem 16-Bit-Schlüssel und eine
  einstellige Prüfsumme sind Verschleierung, keine Verschlüsselung — wer den
  Secret Key kennt, dekodiert jeden Code ohne API-Zugriff.
- Bei einem kleinen ID-Bereich bliebe systematisches Ausprobieren aller
  möglichen Codes theoretisch möglich; in der Praxis macht das nur ein
  Bot-Scan mit tausenden Anfragen, keine manuelle Neugier.

Das deckt sich mit dem Zweck: Die Exponatdaten sind ohnehin nicht geheim, der
Code soll nur verhindern, dass jemand aus einer einzelnen QR-Code-URL heraus
beiläufig den gesamten Bestand abklappert.

## Bekannter offener Punkt: Secret Key

`ExponatCode::SECRET` in `src/api/src/ExponatCode.php` und die Konstante in
`src/client/src/lib/exponatCode.ts` stehen **weiterhin auf dem
Auslieferungswert** `museum2024-secret-key-change-this` — im produktiven
Betrieb seit Dezember 2025. Der Code im PHP-Kommentar mahnt selbst „Ändere
diesen Wert!", das ist bislang nicht geschehen.

Solange der Wert öffentlich (u. a. im Git-Verlauf dieses Repositories)
einsehbar ist, entfällt der einzige Vorteil, den der Secret Key bietet: dass
ein Code ohne ihn nicht konstruierbar wäre. Das ändert nichts an der
Zugriffskontrolle — die Besucherseite war nie als Zugriffsschutz gedacht —,
aber es macht die Codes vorhersagbar, sobald jemand ein einziges
ID/Code-Paar kennt und den Algorithmus nachbaut.

**Vor einer Änderung beachten:** Ein neuer Secret Key macht alle bereits
gedruckten und aufgeklebten QR-Codes im Museum ungültig — sie kodieren einen
Code, den `decode()` danach nicht mehr auf dieselbe ID zurückführt. Ein
Wechsel gehört deshalb geplant, nicht nebenbei: neuer Secret in beiden
Dateien gleichzeitig, anschließend alle physischen QR-Codes im Haus neu
drucken.

## FAQ

**Kann ich den Secret Key ändern?** Ja, jederzeit — aber jede Änderung
entwertet alle vorhandenen QR-Codes (siehe oben). Ohne Neudruck zeigen sie
danach „Ungültiger Code".

**Sind die Codes sicher genug?** Für eine öffentliche Museums-Ausstellungsseite
ohne sensible Daten: ja. Für irgendetwas, das echte Zugriffskontrolle
braucht, nein — dafür ist die Anmeldung mit Benutzername und Passwort da.

**Was passiert bei einem ungültigen Code?** Die API liefert `404` mit
`{"error": "not_found"}`, das Frontend zeigt eine allgemeine
Fehlermeldung. Der genaue Text steht in `ExponatVisitorPage.tsx`, nicht
dupliziert in dieser Doku, damit sich beide nicht auseinanderentwickeln.

**Kann ich `?id=` statt `?code=` verwenden?** Ja, für interne Zwecke bleibt
der ID-Parameter als Fallback nutzbar; siehe [`exponat.md`](exponat.md).

## Weiterführende Dokumentation

- [`exponat.md`](exponat.md) — Besucherseite, Vorlese-Funktion, URL-Parameter
- [`../api/api.md`](../api/api.md) — Endpunktreferenz und Pfadform
- [`../api/csrf-protection.md`](../api/csrf-protection.md) — warum die
  Besucherroute ohne CSRF auskommt
- `src/database/v2/01_ddl.sql` — Datenmodell
