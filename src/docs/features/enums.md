# ENUMs / Referenzwerte

Quelle: `db/schema.sql` (ENUMs) und `db/seed.sql` (Referenztabellen). Gegenprobe mit Live-DB `museum` (root) durchgeführt.

## ENUM-Felder
- `objekt_typ`: `uniform`, `bewaffnung`, `ausruestung`, `fahrzeug`, `inventar`, `abzeichen`, `sonstiges`
- `epoche`: `1848-1918`, `1918-1938`, `1938-1945`, `1945-2005`, `ab 2006`
- `zustand`: `sehr gut`, `gut`, `mittel`, `schlecht` (NULL = noch nicht bewertet)

## Referenztabellen (Seed, Live-DB identisch)
- `kategorie.name`: Uniformen, Bewaffnung, Ausrüstung, Fahrzeuge, Inventar, Abzeichen, Sonstiges
- `aktenplan.aktenzahl`: 1000, 1100, 1200, 1300, 1400, 1500, 1600, 1700, 1800 (Titel laut Seed)

Offene Punkte:
- Prüfen, ob produktive DB weitere Kategorien/Aktenplan-Einträge enthält (aktuell identisch zu Seed).
- Dropdowns/Filter der Legacy-UI gegen diese Werte abgleichen.
