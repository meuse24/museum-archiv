# Katalogwerte beim Erfassen ergänzen

Admins können beim Anlegen und Bearbeiten von Exponaten sowie bei Bewertungen
fehlende Werte über **+** ergänzen. Wer keine Adminrechte hat, kann vorhandene
Werte auswählen und einem Admin den gewünschten Begriff samt Gruppe nennen.

## Beispiel für eine neue Ablage

1. In den Grunddaten den Standort und dann den Raum auswählen. Die Liste
   **Ablage** zeigt nur Werte dieses Raums. Für einen neuen Raum kann sie leer sein.
2. Neben **Ablage** auf **+** klicken. Den Raum prüfen und beispielsweise
   **Vitrine 2** als Bezeichnung eingeben. **Fach/Schublade** ist ein separates
   Freitextfeld für die genaue Position im Möbel.
3. **Anlegen und übernehmen** wählen. Der neue Eintrag ist sofort für alle
   verfügbar. Er bleibt auch erhalten, wenn man das Formular abbricht.
4. Das Exponat speichern, damit die Zuordnung zur Vitrine erhalten bleibt.
   Nach einem Wechsel von Standort oder Raum die abhängigen Felder erneut prüfen.

Bei Mehrfachauswahl bleiben bisherige Werte markiert. **Auswahl beenden**
schließt die Liste. Auch eine Bewertung muss separat gespeichert werden.

## Wo das Plus erscheint

| Bereich oder Detailtyp | Direkt ergänzbare Werte |
| --- | --- |
| Grunddaten | Epochen, Standort, Raum, Ablage, Herkunft, Zustandsanmerkungen, Schätzer |
| Bewertungen | Schätzer |
| Abzeichen | Abzeichenart, bei Funktionsabzeichen auch Material |
| Uniform, Kopfbedeckung, Uniformzubehör | Art für den aktuellen Detailtyp |
| Dienstgradabzeichen | Träger |
| Ausrüstung | Ausrüstungsart und gegebenenfalls Taschenart |
| Bewaffnung und Inventar | Waffenart bzw. Inventarart |
| Buch und Zeitung | Sachzuordnung |
| Chronik | Dienststelle |
| Foto | Darstellungen |
| Daten/Datenträger | Datenträgerart |

Für eine Unterepoche im Dialog die übergeordnete Epoche auswählen.
Ohne diese Auswahl entsteht eine Hauptepoche. Bei einer neuen Ausrüstungsart
**Taschenart erforderlich** nur dann aktivieren, wenn die Taschenart bei der
Erfassung angegeben werden muss.

Fünf der 24 Kataloge pflegen Admins ausschließlich über **Kataloge**.
Das sind Zuordnungen, Verwendungsgruppen, Dienstgrade, Zustand und Verfügbarkeit.
Der Aktenplan gehört zu **Referenzdaten**. Die 18 Detailtypen bestimmen den
Aufbau der Formulare und sind fest vorgegeben.

## Doppelte Einträge und spätere Änderungen

- Gibt es in derselben Gruppe bereits einen aktiven Eintrag mit dem Namen,
  **Vorhandenen übernehmen** wählen. Bei einem stillgelegten Wert unter
  **Kataloge** prüfen, ob er reaktiviert werden soll.
- Über **+** angelegte Werte starten mit Sortierung 100. Unter **Kataloge**
  lassen sich Reihenfolge und Bezeichnung ändern. Die Umbenennung gilt für
  alle zugeordneten Exponate. Für einen fachlich neuen Begriff einen eigenen
  Eintrag anlegen.
- Vor dem Zusammenführen den Zielwert prüfen. Verweise wechseln zum Ziel,
  der bisherige Eintrag wird stillgelegt. Bei abhängigen Werten müssen beide
  zur selben übergeordneten Gruppe gehören.

## ID und Code

Die Datenbank verknüpft Exponate über interne IDs. Für den JSON-Import
werden aktive Katalogcodes der Zielinstallation verwendet. Die Anwendung
erzeugt den Code einmalig aus der Bezeichnung und gegebenenfalls dem
übergeordneten Code. So wird aus dem Raum **Büro** am Standort mit dem
Code `st_frastanz` beispielsweise `st_frastanz__buero`.
Bei einer Umbenennung bleiben ID und Code gleich. Bereits vergebene Codes
erhalten für neue Einträge einen Zusatz wie `_2`. Deshalb vor dem Import
den tatsächlichen Code in der Katalogverwaltung nachsehen.

Weitere Informationen stehen in der [API-Dokumentation](../api/api.md)
und in der [Anleitung zur Initialisierung](../development/initialisierung-und-deployment.md).
