# Anleitung: Systeminitialisierung und Deployment

Stand: 20. Dezember 2026

Diese Anleitung erklärt die zwei Abläufe mit wenig Technik:

1. **Systeminitialisierung:** ein Archiv leeren oder mit Demo- oder
   Importdaten neu befüllen.
2. **Deployment:** die Anwendung auf den Webspace bei World4You bringen und
   später aktualisieren.

Hintergrund und Einzelheiten stehen in der [README](../../../README.md#systeminitialisierung-in-entwicklung-und-testbetrieb)
und in [`deployment.md`](deployment.md).

---

## Teil 1 · Systeminitialisierung

### Wo darf ich initialisieren?

Jede Installation hat eine **Betriebsart**. Sie entscheidet, ob eine
Initialisierung überhaupt möglich ist.

| Betriebsart | Wo | Initialisierung |
|---|---|---|
| `development` | lokal in Docker | immer möglich |
| `staging` | Testinstallation beim Provider | nur mit ausdrücklicher Freigabe |
| `production` | echtes Museumsarchiv | **immer gesperrt** |

Ohne eigene Einstellung gilt auf dem Server automatisch `production`. Ein
echtes Archiv kann also nicht versehentlich gelöscht werden. Datensicherung,
Wartung und Migrationen funktionieren in allen Betriebsarten.

### Die vier Varianten

| Variante | Was danach da ist | Kataloge | Benutzerkonten |
|---|---|---|---|
| **Leeres Archiv** | keine Exponate | bleiben | bleiben |
| **Demo-Archiv** | 100 fiktive Exponate mit Titelbild, Bewertungen und einem PDF | auf Grunddaten zurückgesetzt | bleiben |
| **Individuelle Initialisierung** | 1 bis 500 Entwürfe aus einer JSON-Datei | bleiben | bleiben |
| **Werkseinstellungen** | keine Exponate | auf Grunddaten zurückgesetzt | nur das eigene Admin-Konto bleibt |

Alle Varianten löschen die bisherigen Exponate samt Beilagen, Bewertungen und
Änderungshistorie. Die Objektnummern beginnen wieder bei `EXP-JJJJ-0001`.

### Schritt für Schritt

1. Als Administrator anmelden. Lokal: <http://localhost:5175/archiv/>.
2. Andere Archivfenster schließen, laufende Uploads abwarten.
3. **Administration → Wartung → Systeminitialisierung** öffnen.
4. **Initialisierung prüfen** klicken. Die Vorschau zeigt, was gelöscht wird
   und wie viele Sicherungen schon vorhanden sind.
5. Variante wählen. Für den JSON-Import die Datei hochladen. Eine Beispieldatei
   mit allen Feldern lässt sich im Dialog herunterladen.
6. `RESET` eintippen und **Archiv neu initialisieren** klicken.
7. Warten, bis das Ergebnis erscheint. Das Demo-Archiv braucht etwa
   15 Sekunden.

Die Vorschau gilt fünf Minuten. Hat sich in der Zwischenzeit etwas geändert,
zum Beispiel weil jemand ein Exponat gespeichert hat, die Vorschau neu laden.

### Was passiert mit meinen alten Daten?

Vor jeder Änderung legt die Anwendung automatisch eine **geprüfte
Vollsicherung** als ZIP an:

- lokal unter `backups/systeminitialisierung/` im Projektordner,
- im Testbetrieb unter `<backup_root>/systeminitialisierung/`.

Geht etwas schief, bleibt die Datenbank unverändert. Eine fehlerhafte
JSON-Datei wird schon vor der Sicherung abgewiesen.

**Die ZIP-Dateien werden nie automatisch gelöscht.** Sie enthalten
Benutzerkonten und alle Sammlungsdaten. Nicht mehr benötigte Dateien von Hand
löschen, die übrigen geschützt aufbewahren.

### Alte Daten zurückholen

1. Das ZIP aus dem Sicherungsordner entpacken. Es enthält `database.sql` und
   den Ordner `uploads/`.
2. `database.sql` in eine **leere, eigene** Datenbank importieren, nicht über
   die laufende.
3. Bestand prüfen, danach die Datenbank und `uploads/` an die gewünschte
   Stelle übernehmen.

### Häufige Meldungen

| Meldung | Bedeutung und Abhilfe |
|---|---|
| „Diese Initialisierung ist nicht verfügbar.“ | Die Betriebsart oder die Freigaben erlauben diese Variante nicht. Siehe „Testbetrieb freischalten“. |
| „Der Datenbestand hat sich geändert. Bitte die Vorschau neu laden.“ | Jemand hat zwischendurch etwas gespeichert. Vorschau neu laden. |
| „Die Vorschau ist abgelaufen. Bitte erneut prüfen.“ | Mehr als fünf Minuten vergangen. **Initialisierung prüfen** erneut klicken. |
| „Eintrag N: …“ | Fehler in der JSON-Datei, Eintrag N. Datei korrigieren. Es wurde nichts verändert. |
| „Unbekannter oder inaktiver Code für …“ | Die JSON-Datei verwendet einen Katalogcode, den es in dieser Installation nicht oder nicht aktiv gibt. |
| „Eine Beilage fehlt. Bitte zuerst die Wartung prüfen.“ | Eine Datei ist in der Datenbank eingetragen, liegt aber nicht in der Ablage. In der Wartung die Beilagenprüfung laufen lassen. |
| „Die Vollsicherung ist fehlgeschlagen …“ | Kein Platz oder kein Schreibrecht im Sicherungsordner. |
| „Die PHP-Laufzeitgrenze ist für eine Initialisierung zu knapp.“ | Beim Provider ist `max_execution_time` unter 20 Sekunden. Im Kundenpanel erhöhen. |

### Testbetrieb freischalten

Auf einer Testinstallation beim Provider die Vorlage
`config/system.profile.example.php` als `config/system.profile.php` kopieren
und anpassen:

```php
<?php
declare(strict_types=1);

return [
    'environment' => 'staging',
    'allow_system_reset' => true,   // Leeres Archiv und Werkseinstellungen
    'allow_demo_data' => true,      // zusätzlich Demo und JSON-Import
    'require_backup' => true,       // muss true bleiben
    'backup_root' => '/home/.../sicherungen', // vorhanden, beschreibbar, außerhalb des Webroots
];
```

Auf dem **echten Archiv** diese Datei weglassen oder `environment` auf
`production` lassen. Dann ist jede Initialisierung gesperrt, egal was sonst
eingetragen ist.

Lokal lässt sich die Funktion ganz abschalten: in `.env` `MUSEUM_SYSTEMINIT=0`
setzen und das Backend mit `docker compose up -d --force-recreate backend` neu
starten.

---

## Teil 2 · Deployment auf World4You

Das Deployment überträgt nur die Anwendung. **Zugangsdaten (`config/`) und
Beilagen (`uploads/`) werden nie überschrieben.** Sie liegen einmalig von Hand
auf dem Server.

### Einmalig: erste Installation

1. **Provider vorbereiten.** Im Kundenpanel PHP 8.3 einstellen. Eine
   MariaDB-Datenbank anlegen. SSH-Zugang mit Schlüssel einrichten.
2. **Zugang lokal hinterlegen.** `.env.deployment.example` als
   `.env.deployment` kopieren und ausfüllen: Host, Benutzer, Pfad zum
   SSH-Schlüssel, Zielverzeichnis und `DEPLOY_ENVIRONMENT` (`staging` oder
   `production`). Die Datei bleibt auf dem eigenen Rechner. Ebenso
   `src/config/admin.remote.example.php` als `admin.remote.php` kopieren und das
   Admin-Konto eintragen, mit dem jede Erstinstallation beginnt.
3. **Konfiguration auf dem Server anlegen**, jeweils aus der
   `*.example.php`-Vorlage, mit Rechten `600`:
   - `config/db.remote.php`: Datenbankzugang,
   - `config/mail.remote.php`: Mailversand und öffentliche Adresse (`app_url`),
   - nur im Testbetrieb: `config/system.profile.php` (siehe oben).

   - nur für Beilagen auf WebDAV: `config/webdav.remote.php` mit den Zugangsdaten
     und `config/storage.profile.php` mit `return 'remote';`. Das Verzeichnis muss
     existieren und darf keine Dateien enthalten, vorhandene Ordner stören nicht.

   Die übrigen Dateien legt Schritt 5 selbst an, sofern sie fehlen:
   `config/db.profile.php` (`remote`), `config/storage.profile.php` (`local`),
   `config/debug.php` (`false`) und die Zugriffssperre `uploads/.htaccess`.
4. **Datenbank aufbauen.** In phpMyAdmin nacheinander importieren:
   `01_ddl.sql`, `02_seed.sql`, `03_verify.sql` aus `src/database/v2/`. Der
   letzte Schritt muss `status = OK` melden.
5. **Anwendung übertragen:**

   ```powershell
   powershell -ExecutionPolicy Bypass -File src/scripts/deploy-world4you.ps1 -InitialInstall
   ```

   Vorhandene Dateien in `config/` und `uploads/` bleiben unverändert. Meldet
   die Prüfung einen Fehler, ihn beheben und denselben Befehl wiederholen. Ist
   die Internetadresse noch nicht erreichbar, zusätzlich `-SkipHttpCheck` angeben.
6. **Admin-Konto.** Schritt 5 hat es aus `src/config/admin.remote.php` angelegt.
   Wege ohne das Skript stehen in
   [`deployment.md`, Abschnitt 5](deployment.md#5--erstes-admin-konto-anlegen).
7. **Abnahme.** Anmeldung aufrufen, anmelden, ein Exponat anlegen, eine
   Beilage hochladen. Die vollständige Liste steht in
   [`deployment.md`, Abschnitt 6](deployment.md#6--abnahme).

> `01_ddl.sql` löscht alle Tabellen. Es wird **nur bei der ersten
> Installation** importiert, nie wieder, sobald echte Daten vorhanden sind.

### Jede Aktualisierung

1. **Sichern.** Im laufenden Archiv unter **Administration →
   Datensicherung** eine Vollsicherung erstellen und herunterladen.
2. **Probelauf.** `-PlanOnly` zeigt nur die lokalen Einstellungen. `-CheckOnly`
   lädt das neue Release in einen gesperrten Nebenordner, prüft es gegen
   Konfiguration und Datenbank des Servers und löscht es wieder:

   ```powershell
   powershell -ExecutionPolicy Bypass -File src/scripts/deploy-world4you.ps1 -PlanOnly
   powershell -ExecutionPolicy Bypass -File src/scripts/deploy-world4you.ps1 -CheckOnly
   ```

3. **Ausrollen:**

   ```powershell
   powershell -ExecutionPolicy Bypass -File src/scripts/deploy-world4you.ps1
   ```

   Das Skript baut das Paket und lädt es neben die laufende Anwendung. Erst
   wenn Dateien, Betriebsart, Konfiguration und Datenbankschema stimmen,
   schaltet es um. Danach prüft es Startseite und API über HTTPS. Schlägt das
   fehl, stellt es die Vorversion automatisch wieder her.

   `DEPLOY_ENVIRONMENT` muss zur Betriebsart auf dem Server passen. Ohne
   `config/system.profile.php` gilt dort `production`.
4. **Kurz prüfen.** Archiv aufrufen, anmelden, ein Exponat öffnen.

Zeigt sich später ein Problem, lässt sich die letzte Vorversion zurückholen. Die
Release-ID steht am Ende der Ausgabe:

```powershell
powershell -ExecutionPolicy Bypass -File src/scripts/deploy-world4you.ps1 -Rollback <Release-ID>
```

Passt die Vorversion nicht mehr zur Datenbank, bleibt das aktuelle Release aktiv.

Meldet das Skript „Ein anderes Deployment laeuft“, obwohl sicher keines mehr
läuft, wurde eines unterbrochen. Dann einmal `-Unlock <Release-ID>` mit der
angezeigten ID aufrufen und das Deployment wiederholen.

Braucht eine neue Version eine Änderung am Datenbankschema, kommt dazu eine
**Vorwärtsmigration** über SSH. Sie steht dann in den Versionshinweisen und
in [`deployment.md`, Abschnitt 2](deployment.md#2--datenbank-einrichten-einmalig).

### Was nie passieren darf

- `config/` vom Rechner auf den Server hochladen: überschreibt die
  Zugangsdaten und legt die Anwendung still.
- `uploads/` überschreiben: dort liegen die echten Beilagen.
- Auf dem echten Archiv eine `system.profile.php` mit `staging` hinterlegen.
- Sicherungs-ZIPs oder Datenbank-Dumps im Webverzeichnis ablegen.

### Kurz-Checkliste

| | Erstinstallation | Aktualisierung |
|---|---|---|
| Vollsicherung erstellt | — | ✓ |
| `.env.deployment` ausgefüllt | ✓ | — |
| `config/` auf dem Server angelegt | ✓ | — |
| Datenbank importiert, `status = OK` | ✓ | — |
| `deploy-world4you.ps1 -PlanOnly` geprüft | ✓ | ✓ |
| `deploy-world4you.ps1 -CheckOnly` erfolgreich | — | ✓ |
| `deploy-world4you.ps1` erfolgreich | ✓ mit `-InitialInstall` | ✓ |
| Admin-Konto angelegt | ✓ | — |
| Anmeldung und Exponat geprüft | ✓ | ✓ |
