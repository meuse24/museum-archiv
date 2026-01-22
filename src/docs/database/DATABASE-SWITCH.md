# Datenbank-Konfiguration wechseln

Dieses Projekt unterstützt einfaches Umschalten zwischen lokaler XAMPP-Datenbank und Remote-Datenbank.

## Verfügbare Skripte

### 1. `.\db-status.ps1`
Zeigt die aktuell aktive Datenbank-Konfiguration an.

```powershell
.\db-status.ps1
```

**Ausgabe:**
```
======================================
  Database Configuration Status
======================================

Active Configuration:
  Database: museum
  Host:     127.0.0.1:3306
  User:     root

Mode: LOCAL (XAMPP)
```

### 2. `.\switch-db-local.ps1`
Wechselt zur lokalen XAMPP-Datenbank.

```powershell
.\switch-db-local.ps1
```

**Konfiguration:**
- Host: `127.0.0.1`
- Port: `3306`
- Database: `museum`
- User: `root`
- Password: `` (leer)

### 3. `.\switch-db-remote.ps1`
Wechselt zur Remote-Datenbank.

```powershell
.\switch-db-remote.ps1
```

**Voraussetzung:** Die Datei `config/db.remote.php` muss existieren.

## Erste Einrichtung

### Remote-Datenbank konfigurieren

1. Kopiere die Beispiel-Datei:
   ```powershell
   Copy-Item config\db.remote.example.php config\db.remote.php
   ```

2. Bearbeite `config\db.remote.php` mit deinen Zugangsdaten:
   ```php
   return [
       'host' => 'dein-server.example.com',
       'port' => '3306',
       'name' => 'deine_datenbank',
       'user' => 'dein_username',
       'pass' => 'dein_passwort',
   ];
   ```

3. Wechsle zur Remote-Datenbank:
   ```powershell
   .\switch-db-remote.ps1
   ```

## Funktionsweise

- **Aktive Konfiguration:** `config/db.local.php` (wird von der App gelesen)
- **Lokale Vorlage:** `config/db.example.php` (XAMPP-Konfiguration)
- **Remote Vorlage:** `config/db.remote.php` (deine Remote-Zugangsdaten)
- **Backup:** `config/db.local.backup.php` (automatisches Backup vor jedem Wechsel)

Die Switch-Skripte kopieren einfach die entsprechende Vorlage nach `db.local.php`.

## Sicherheit

✅ Die folgenden Dateien sind in `.gitignore` und werden **NICHT** ins Repository committed:
- `config/db.local.php`
- `config/db.remote.php`
- `config/db.local.backup.php`

✅ Nur `config/db.example.php` und `config/db.remote.example.php` werden ins Git committed.

⚠️ **Wichtig:** Committe niemals Dateien mit echten Passwörtern ins Repository!

## Workflow-Beispiel

### Lokale Entwicklung
```powershell
# Prüfe Status
.\db-status.ps1

# Wechsle zu lokal
.\switch-db-local.ps1

# Arbeite lokal...
```

### Deployment auf Remote-Server
```powershell
# Wechsle zu Remote
.\switch-db-remote.ps1

# Teste Remote-Verbindung...

# Wenn fertig, zurück zu lokal
.\switch-db-local.ps1
```

## Troubleshooting

### "Cannot connect to database"
1. Prüfe aktive Konfiguration: `.\db-status.ps1`
2. Bei Remote: Stelle sicher, dass der Server erreichbar ist
3. Bei Lokal: Stelle sicher, dass XAMPP MySQL läuft

### "Missing source file"
- Für Local: `config/db.example.php` muss existieren
- Für Remote: Erstelle `config/db.remote.php` (siehe "Erste Einrichtung")

## Alternative: Manuelle Konfiguration

Du kannst `config/db.local.php` auch manuell bearbeiten, wenn du die Skripte nicht verwenden möchtest.
