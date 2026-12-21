# Anleitung: Systeminitialisierung und Deployment

Stand: 21. Dezember 2026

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

| Ausgangslage | Vorgehen |
|---|---|
| Am Ziel liegt noch keine Anwendung | [Erstinstallation](#einmalig-erste-installation) mit `-InitialInstall` |
| Das Archiv läuft bereits | [Aktualisierung](#jede-aktualisierung) ohne `-InitialInstall` |
| Der Testbetrieb soll ganz neu beginnen | [Testinstallation vorbereiten](#testinstallation-auf-null-zurücksetzen) und vorher sichern |

Alle PowerShell-Befehle im Projektordner ausführen, auf diesem Rechner mit
`Set-Location D:\projects\archiv`. Für das SSH-Deployment werden PowerShell 7
(`pwsh`), `ssh`, `scp`, `curl`, Node.js und npm verwendet. Auf einem neuen
Rechner zuerst die [Abhängigkeiten installieren](deployment.md#3--paket-bauen-lokal).
Vorhandene Dateien in `config/` und `uploads/` bleiben beim Deployment erhalten.

### Einmalig: erste Installation

1. **Provider vorbereiten.** Im Kundenpanel PHP 8.3 einstellen. Eine
   leere MariaDB-Datenbank mit `utf8mb4` und `utf8mb4_unicode_ci` anlegen.
   In phpMyAdmin unter **Operationen → Kollation** kontrollieren. Für einen
   vollständigen Neuaufbau muss `SHOW TABLES;` ein leeres Ergebnis liefern.
   SSH-Zugang mit Schlüssel einrichten und
   das Zielverzeichnis aus `DEPLOY_REMOTE_ROOT` mit Unterordner `config/` anlegen.
2. **Zugang lokal hinterlegen.** `.env.deployment.example` als
   `.env.deployment` kopieren und ausfüllen: Host, Benutzer, Pfad zum
   SSH-Schlüssel, Zielverzeichnis und `DEPLOY_ENVIRONMENT` (`staging` oder
   `production`). Die Datei bleibt auf dem eigenen Rechner. Ebenso
   `src/config/admin.remote.example.php` als `admin.remote.php` kopieren und das
   Admin-Konto eintragen, mit dem jede Erstinstallation beginnt.
3. **Konfiguration auf dem Server anlegen.** Gemeint ist `config/` direkt
   unter `DEPLOY_REMOTE_ROOT`, beispielsweise `/web/archiv/config/` auf dem
   Webspace. Die Dateien einzeln anlegen, jeweils aus der
   `*.example.php`-Vorlage, mit Rechten `600`:
   - `config/db.remote.php`: Datenbankzugang,
   - `config/mail.remote.php`: Mailversand und öffentliche Adresse (`app_url`),
   - nur im Testbetrieb: `config/system.profile.php` (siehe oben),
   - nur für Beilagen auf WebDAV: `config/webdav.remote.php` mit den Zugangsdaten
     und `config/storage.profile.php` mit `return 'remote';`. Das Verzeichnis muss
     existieren und darf auch in Unterordnern keine Dateien enthalten.
     Leere Ordner wie `museum/beilagen/` dürfen bleiben. Bei lokaler Ablage
     gilt das für `uploads/beilagen/`.

   Die übrigen Dateien legt Schritt 4 selbst an, sofern sie fehlen:
   `config/db.profile.php` (`remote`), `config/storage.profile.php` (`local`),
   `config/debug.php` (`false`) und die Zugriffssperre `uploads/.htaccess`.
4. **Erstinstallation im Projektordner starten.** Die erste Zeile zeigt nur
   den Plan, die zweite führt ihn aus.

   ```powershell
   pwsh -File src/scripts/deploy-world4you.ps1 -InitialInstall -PlanOnly
   pwsh -File src/scripts/deploy-world4you.ps1 -InitialInstall
   ```

   Im Plan zuerst `environment`, `url` und `remote_root` kontrollieren.
   `-PlanOnly` stellt keine Verbindung her. `-CheckOnly` setzt eine vorhandene
   Anwendung voraus und lässt sich nicht mit `-InitialInstall` kombinieren.

   Beim zweiten Aufruf prüft das Skript Paket, Admin-Angaben, Serverprofil und Medienablage.
   In einer Datenbank ohne Tabellen oder Views führt es `01_ddl.sql`,
   `02_seed.sql` und `03_verify.sql` aus. Ein manueller Import entfällt.
   Vorhandene Dateien in `config/` und `uploads/` bleiben unverändert. Ist
   die Internetadresse noch nicht erreichbar, zusätzlich `-SkipHttpCheck` angeben.

   **Nach einem Abbruch** bleiben Datenbank und Konfiguration erhalten.
   Nach erfolgreichem Import lässt sich der Befehl wiederholen, solange keine
   Anwendung aktiv ist. Das Skript prüft dann nur Schema und Grundbestand.
   Bei unvollständigem Schema oder vorhandenen Konten, Exponaten oder Beilagen
   bricht es ab. Bei einem abgebrochenen SQL-Import zuerst den Datenbankstand
   prüfen und gegebenenfalls eine neue leere Datenbank verwenden.
5. **Erfolg kontrollieren.** Beim ersten Lauf mit leerer Datenbank erscheint
   `Datenbank mit Grundkatalogen aufgebaut.`. Der Migrationsbericht zeigt
   zu diesem Zeitpunkt noch `"users": 0`. Das ist korrekt. Erst nach dem
   Umschalten und den vorgesehenen Prüfungen legt das Skript das Konto aus
   `src/config/admin.remote.php` an. Zum Schluss müssen
   `Admin-Konto bereit: …` und `Deployment erfolgreich abgeschlossen.` erscheinen.
   Wege ohne das Skript stehen in
   [`deployment.md`, Abschnitt 5](deployment.md#5--erstes-admin-konto-anlegen).
6. **Abnahme.** Anmeldung aufrufen, anmelden, ein Exponat anlegen, eine
   Beilage hochladen. Die vollständige Liste steht in
   [`deployment.md`, Abschnitt 6](deployment.md#6--abnahme).

> Beim automatischen Erstaufbau überspringt das Skript die Löschbefehle für
> Tabellen und Views. Ein manueller Import von `01_ddl.sql` führt diese
> Befehle aus und kann den Archivbestand löschen.

**Ergebnis:** Grundkataloge und ein Aktenplan-Platzhalter, keine Exponate, keine
Beilagen oder Fotos (weder in der Datenbank noch auf WebDAV) und genau ein
Konto. Es hat die Rolle Admin, ist aktiv und seine E-Mail-Adresse gilt als
bestätigt. Die Anmeldung funktioniert sofort, ohne Bestätigungsmail.

### Testinstallation auf null zurücksetzen

Für eine frische Erstinstallation, obwohl am Ziel schon eine Anwendung liegt.
`-InitialInstall` lehnt das sonst ab und löscht selbst nie etwas.

> **Nur für Testinstallationen.** Vorher die Datenbank, die bisherige
> Serverkonfiguration und alle Medien außerhalb des Webverzeichnisses sichern.
> WebDAV-Dateien getrennt sichern. Die neue Installation beginnt ohne
> bisherige Konten, Exponate oder eigene Katalogwerte.

1. **Programm beiseitelegen.** Mit `-InitialInstall -PlanOnly` prüfen, dass
   das Ziel wirklich `staging` ist. Per SSH im Verzeichnis `DEPLOY_REMOTE_ROOT`
   mit `ls -A` auch versteckte Dateien anzeigen. Bei vorhandener
   `.deploy/sperre` zuerst den laufenden Vorgang klären. Die bisherige Anwendung
   einschließlich `.htaccess`, `.deploy/` und `uploads/` in einen geschützten
   Sicherungsordner außerhalb des Webverzeichnisses verschieben.
   **Den Ordner `config/` auf dem Server behalten.** Das Ziel mit `ls -A`
   kontrollieren. Für den getesteten Aufbau blieb dort nur `config/`.
2. **WebDAV vorbereiten.** In `config/webdav.remote.php` einen eigenen leeren
   Testordner eintragen oder die gesicherten Dateien aus dem bisherigen
   Testordner verschieben. Auch Unterordner prüfen. Leere Ordner dürfen bleiben.
3. **Leere Testdatenbank bereitstellen.** Eine neue Datenbank anlegen und
   `config/db.remote.php` auf dem Testserver anpassen. Die bisherige Datenbank
   kann so bis zur Abnahme erhalten bleiben.
4. **Erstinstallation starten**, auf dem eigenen Rechner im Projektordner:

   ```powershell
   pwsh -File src/scripts/deploy-world4you.ps1 -InitialInstall
   ```

Vor dem Umschalten prüft das Skript den Grundbestand und stellt sicher, dass
Benutzerkonten, Exponate und Beilagen fehlen. Nach der Abnahme kann der
beiseitegelegte Ordner gelöscht werden.

### Häufige Meldungen bei der Erstinstallation

| Meldung | Ursache und Abhilfe |
|---|---|
| „Hier ist bereits eine Anwendung installiert“ | Am Ziel liegt schon ein Programm. Aktualisieren ohne `-InitialInstall` oder Testinstallation zurücksetzen. |
| „Im WebDAV-Verzeichnis liegen bereits Dateien“ | Zielordner prüfen und einen leeren Ordner verwenden. Dateien vorher sichern. |
| „In uploads/beilagen/ liegen bereits Dateien“ | Lokale Beilagen sichern und aus dem Installationsziel verschieben. |
| „Kein Neuaufbau einer vorhandenen Datenbank“ | Datenbankziel und nachfolgende Fehlermeldungen prüfen. Für ein bestehendes Archiv den Update-Ablauf verwenden. |
| „src/config/admin.remote.php fehlt“ | Vorlage `admin.remote.example.php` kopieren und ausfüllen. |
| „ssh ist mit Exitcode 1 fehlgeschlagen“ direkt nach „Bereite Release … vor“ | Meist fehlt der Ordner aus `DEPLOY_REMOTE_ROOT` auf dem Server. Anlegen und wiederholen. |
| „Ein anderes Deployment laeuft“ | Ist sicher keines aktiv: `-Unlock <Release-ID>` mit der angezeigten ID. |

### Stand der Live-Abnahme

**Am 21. Dezember 2026 lief die automatische Erstinstallation auf World4You-Staging
mit WebDAV erfolgreich durch.** Release `20261221-004318-e1f53ec7` startete
mit einer leeren Datenbank und dem vorhandenen Serverordner `config/`.

| Prüfung | Ergebnis auf Staging |
|---|---|
| Datenbankaufbau ohne manuellen SQL-Import | 52 Tabellen, 4 Views und 181 Katalogwerte geprüft |
| E-Mail-Authentifizierung | Beide Migrationen im Journal, alle Schemaprüfungen erfolgreich |
| HTTPS | Startseite, JavaScript und Katalog-API erreichbar, interne Pfade mit HTTP 403 gesperrt |
| Admin-Konto | Konto angelegt, anschließend Anmeldung und Exponatbearbeitung möglich |
| Weitere Updates am 21. Dezember | Mehrere Releases ohne `-InitialInstall` erfolgreich aktiviert |

Bereits am 20. Dezember wurden nach manuellem SQL-Import das Anlegen eines
Exponats sowie Hochladen, Abrufen und Löschen eines Fotos geprüft. Eine
vorhandene WebDAV-Datei blockierte die Erstinstallation wie vorgesehen.

**Noch offen auf World4You** sind Mailversand, Rollback, `-Unlock` und die
Systeminitialisierung über die Oberfläche. Rollback und `-Unlock` wurden
im lokalen [Deployment-Test](../../scripts/test-deployment.ps1) geprüft.

### Jede Aktualisierung

1. **Sichern.** Im laufenden Archiv unter **Administration →
   Datensicherung** eine Vollsicherung erstellen und herunterladen.
2. **Probelauf.** `-PlanOnly` zeigt nur die lokalen Einstellungen. `-CheckOnly`
   lädt das neue Release in einen gesperrten Nebenordner, prüft es gegen
   Konfiguration und Datenbank des Servers und löscht es wieder:

   ```powershell
   pwsh -File src/scripts/deploy-world4you.ps1 -PlanOnly
   pwsh -File src/scripts/deploy-world4you.ps1 -CheckOnly
   ```

3. **Update ausrollen.** Für einen neuen Build den folgenden Befehl verwenden.
   Soll das zuvor mit `-CheckOnly` geprüfte Paket unverändert zum Einsatz
   kommen, `-SkipBuild` ergänzen.

   ```powershell
   pwsh -File src/scripts/deploy-world4you.ps1
   ```

   Das Skript baut das Paket und lädt es neben die laufende Anwendung. Erst
   wenn Dateien, Betriebsart, Konfiguration und Datenbankschema stimmen,
   schaltet es um. Danach prüft es Startseite und API über HTTPS. Schlägt das
   fehl, stellt es die Vorversion automatisch wieder her.

   `DEPLOY_ENVIRONMENT` muss zur Betriebsart auf dem Server passen. Ohne
   `config/system.profile.php` gilt dort `production`.
4. **Kurz prüfen.** Archiv aufrufen, anmelden, ein Exponat öffnen.
   Zeigt ein bereits offener Tab noch die alte Oberfläche, zuerst offene
   Eingaben sichern und dann mit **Strg + F5** neu laden.

Zeigt sich später ein Problem, lässt sich die letzte Vorversion zurückholen. Die
Release-ID steht am Ende der Ausgabe:

```powershell
pwsh -File src/scripts/deploy-world4you.ps1 -Rollback "RELEASE-ID"
```

`RELEASE-ID` durch die ID des letzten aktiven Updates ersetzen. Der Rollback
betrifft nur Programmdateien. Direkt nach der Erstinstallation gibt es noch
keine Vorversion. Passt die Vorversion nicht mehr zur Datenbank, bleibt das
aktuelle Release aktiv.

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
| Leere Datenbank angelegt und Zugang konfiguriert | ✓ | — |
| `src/config/admin.remote.php` ausgefüllt | ✓ | — |
| WebDAV bzw. `uploads/beilagen/` ohne Dateien | ✓ | — |
| `deploy-world4you.ps1 -PlanOnly` geprüft | ✓ mit `-InitialInstall` | ✓ |
| `deploy-world4you.ps1 -CheckOnly` erfolgreich | — | ✓ |
| `deploy-world4you.ps1` erfolgreich | ✓ mit `-InitialInstall` | ✓ |
| Anmeldung und Exponat geprüft | ✓ | ✓ |
