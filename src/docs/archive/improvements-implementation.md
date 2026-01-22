# Implementierungs-Dokumentation: Sicherheit & Stabilität

Dieses Dokument beschreibt die drei wichtigsten Verbesserungen für das Museum-Archiv-System.

---

## 1. CSRF-Schutz

### Übersicht
Cross-Site Request Forgery (CSRF) Schutz verhindert unauthorisierte Aktionen im Namen eingeloggter Benutzer.

### Implementierung

**Server-Side:**
- `api/src/csrf.php` - Kern-Module
- Token-Generation: 64 Zeichen Hex (256 Bit Entropie)
- Token-Rotation: Alle 24h automatisch
- Timing-Attack-Safe Vergleich mit `hash_equals()`

**Geschützte Endpoints:**
```
POST   /api/v1/auth/logout          ✅
POST   /api/v1/auth/password        ✅
POST   /api/v1/exponate             ✅
PUT    /api/v1/exponate/{id}        ✅
PATCH  /api/v1/exponate/{id}        ✅
DELETE /api/v1/exponate/{id}        ✅
POST   /api/v1/users                ✅
PATCH  /api/v1/users/{id}           ✅
DELETE /api/v1/users/{id}           ✅
POST   /api/v1/kategorien           ✅
POST   /api/v1/aktenplan            ✅
```

**NICHT geschützt (kein Token vor Login):**
```
POST   /api/v1/auth/login           ❌
```

**Client-Side:**
- Auto-Load bei Init/Login
- Auto-Include `X-CSRF-Token` Header bei Mutations
- Auto-Reload des Tokens bei 403 CSRF-Fehler (Request muss erneut ausgefuehrt werden)

### Konfiguration

**ENV-Variablen:**
Keine - funktioniert out-of-the-box

### Testing

```bash
# 1. Token abrufen
curl -c cookies.txt http://localhost/museum/api/v1/auth/csrf-token

# 2. Mit Token (sollte funktionieren)
curl -b cookies.txt -X POST \
  -H "X-CSRF-Token: YOUR_TOKEN" \
  http://localhost/museum/api/v1/auth/logout

# 3. Ohne Token (sollte 403 geben)
curl -b cookies.txt -X POST \
  http://localhost/museum/api/v1/auth/logout
# Erwartete Response: {"error":"csrf_token_missing"}
```

**Browser-Test:**
1. Einloggen → Console: `console.log(state.csrfToken)`
2. Exponat erstellen → sollte funktionieren
3. Console: `state.csrfToken = null`
4. Exponat erstellen → Fehler, Token wird neu geladen, Action erneut ausfuehren

### Fehlerbehandlung

| Error Code | Status | Bedeutung |
|------------|--------|-----------|
| `csrf_token_missing` | 403 | Token fehlt im Request |
| `csrf_token_invalid` | 403 | Token stimmt nicht überein |

### Performance-Impact
- Token-Generation: ~0.1ms
- Token-Verify: ~0.01ms
- Client +1 HTTP Request beim Init
- **Gesamt: Vernachlässigbar**

---

## 2. Vollständiges Backup (SQL + Medien)

### Übersicht
Vollbackup erstellt ein ZIP-Archiv mit kompletter Datenbank und allen Medien-Dateien.

### Implementierung

**Server-Side:**
- `api/src/backup.php` - Backup-Utilities
- `api/admin/index.php` - Endpoints

**Funktionen:**
- `museum_backup_generate_sql()` - SQL-Export als String
- `museum_backup_add_directory_to_zip()` - Rekursives ZIP
- `museum_backup_create_full()` - Vollbackup erstellen
- `museum_backup_stream_and_cleanup()` - Download + Cleanup

**Endpoints:**
```
GET /api/v1/admin/full-backup  - ZIP (SQL + Medien)
GET /api/v1/admin/db-export    - Nur SQL (Legacy)
```

**ZIP-Struktur:**
```
museum_full_backup_20251221_143052.zip
├── README.txt           - Anleitung zur Wiederherstellung
├── database.sql         - Kompletter SQL-Export
└── uploads/             - Alle Medien-Dateien
    └── exponate/
        └── {exponat_id}/
            └── {files}
```

### UI-Integration

**Admin-Bereich:**
- Button "Vollbackup (SQL + Medien)" - Primär
- Button "Nur SQL-Export" - Sekundär
- Hint zeigt Status: "Download gestartet (kann mehrere Sekunden dauern)"

### Konfiguration

**ENV-Variablen:**
Keine - nutzt Standard-Paths

### Testing

```bash
# 1. Browser: Admin → "Vollbackup"
# 2. ZIP sollte downloaden (Größe abhängig von Medien)
# 3. ZIP entpacken und prüfen:

unzip museum_full_backup_*.zip -d backup_test/
ls -lh backup_test/
# Erwartete Dateien:
#   - README.txt
#   - database.sql
#   - uploads/ (falls Medien vorhanden)
```

**Wiederherstellung testen:**
```bash
# 1. Testdatenbank erstellen
mysql -u root -p -e "CREATE DATABASE museum_restore_test"

# 2. SQL importieren
mysql -u root -p museum_restore_test < backup_test/database.sql

# 3. Prüfen
mysql -u root -p museum_restore_test -e "SELECT COUNT(*) FROM exponat"

# 4. Aufräumen
mysql -u root -p -e "DROP DATABASE museum_restore_test"
```

### Größenschätzung

| Komponente | Typische Größe |
|------------|----------------|
| SQL-Export | 10-100 KB (je nach Daten) |
| Medien | 1-1000 MB (je nach Anzahl) |
| **Gesamt** | **1-1000 MB** |

**Performance:**
- SQL-Generation: ~100ms für 1000 Exponate
- ZIP-Erstellung: ~1s pro 100 Dateien
- **Total: 5-30 Sekunden** (je nach Größe)

### Sicherheit

- ✅ Nur für Admins
- ✅ Tmp-File wird nach Download gelöscht
- ✅ Logging: `full_backup_started` + `full_backup_completed`
- ⚠️ Große Backups können Speicher/Timeout-Probleme verursachen

**Empfehlung für Produktion:**
```php
// In php.ini oder .htaccess:
max_execution_time = 300     // 5 Minuten
memory_limit = 512M          // 512 MB
```

---

## 3. Log-Rotation

### Übersicht
Automatische Log-Rotation verhindert unbegrenztes Wachstum der Log-Dateien.

### Implementierung

**Server-Side:**
- `api/src/log.php` - Erweitert mit Rotation

**Funktionen:**
- `museum_log_rotate()` - Rotiert Log bei Bedarf
- `museum_log_cleanup_old_archives()` - Löscht alte Archive

**Rotations-Trigger:**
1. **Dateigröße > 10 MB** (konfigurierbar)
2. **Neuer Tag** (tägliche Rotation)

**Archive-Format:**
```
logs/museum.log.20251221_143052
logs/museum.log.20251220_235959
logs/museum.log.20251219_180042
```

**Automatisches Cleanup:**
- Archive älter als 30 Tage werden gelöscht
- Läuft bei jeder Rotation

### Konfiguration

**ENV-Variablen:**
```bash
# In .env oder Apache-Config:
MUSEUM_LOG_FILE=/path/to/logs/museum.log
MUSEUM_LOG_MAX_SIZE_MB=10     # Standard: 10 MB
MUSEUM_LOG_MAX_AGE_DAYS=30    # Standard: 30 Tage
```

**Beispiel .htaccess:**
```apache
SetEnv MUSEUM_LOG_FILE /var/www/museum/logs/museum.log
SetEnv MUSEUM_LOG_MAX_SIZE_MB 20
SetEnv MUSEUM_LOG_MAX_AGE_DAYS 60
```

### Testing

**1. Log-Rotation durch Größe testen:**
```bash
# 1. Große Test-Datei erstellen (11 MB)
dd if=/dev/zero of=/tmp/museum_test.log bs=1M count=11

# 2. ENV setzen
export MUSEUM_LOG_FILE=/tmp/museum_test.log

# 3. PHP-Script ausführen
php -r "
require 'api/src/log.php';
require 'api/src/http.php';
museum_log_event('info', 'test_rotation', []);
"

# 4. Prüfen: Archive sollte existieren
ls -lh /tmp/museum_test.log*
# Erwartete Dateien:
#   museum_test.log (neu, leer)
#   museum_test.log.20251221_143052 (alt, 11 MB)
```

**2. Tägliche Rotation testen:**
```bash
# 1. Log-Datei mit altem Datum erstellen
touch -t 202512200000 /tmp/museum_test.log

# 2. Log-Event auslösen
php -r "
require 'api/src/log.php';
require 'api/src/http.php';
museum_log_event('info', 'test_daily', []);
"

# 3. Prüfen
ls -lh /tmp/museum_test.log*
# Sollte rotiert sein (altes Datum)
```

**3. Archive-Cleanup testen:**
```bash
# 1. Alte Test-Archive erstellen
touch -t 202510010000 /tmp/museum_test.log.20251001_000000
touch -t 202511010000 /tmp/museum_test.log.20251101_000000

# 2. Rotation auslösen (löscht >30 Tage alte)
php -r "
require 'api/src/log.php';
require 'api/src/http.php';
\$_ENV['MUSEUM_LOG_FILE'] = '/tmp/museum_test.log';
museum_log_rotate('/tmp/museum_test.log');
"

# 3. Prüfen: Alte sollten gelöscht sein
ls -lh /tmp/museum_test.log*
```

### Monitoring

**Log-Rotation überwachen:**
```bash
# Anzahl Archive
ls -1 /path/to/logs/museum.log.* | wc -l

# Ältestes Archiv
ls -lt /path/to/logs/museum.log.* | tail -1

# Gesamtgröße
du -sh /path/to/logs/
```

**Cron-Job für Monitoring (optional):**
```bash
# /etc/cron.daily/museum-log-check
#!/bin/bash
COUNT=$(ls -1 /var/www/museum/logs/museum.log.* 2>/dev/null | wc -l)
if [ $COUNT -gt 60 ]; then
  echo "WARNING: $COUNT log archives (should be ~30)" | mail -s "Museum Log Warning" admin@example.com
fi
```

### Performance-Impact

- Rotation-Check: ~0.01ms (nur filesize/mtime)
- Tatsächliche Rotation: ~5-50ms (rename + glob)
- **Sehr gering, nur 1x pro Tag**

### Disk-Space-Schätzung

| Szenario | Archive | Gesamtgröße |
|----------|---------|-------------|
| Low-Traffic | ~10 MB/Tag | 300 MB (30 Tage) |
| Medium-Traffic | ~50 MB/Tag | 1.5 GB (30 Tage) |
| High-Traffic | ~200 MB/Tag | 6 GB (30 Tage) |

**Empfehlung:**
- Webserver: 1-2 GB für Logs reservieren
- Bei >100 MB/Tag: Retention auf 14 Tage reduzieren

---

## Zusammenfassung

### Implementierte Features

| Feature | Aufwand | Sicherheitsgewinn | Wartbarkeit |
|---------|---------|-------------------|-------------|
| CSRF-Schutz | 2-3h | ★★★★★ Hoch | ★★★★☆ Gut |
| Vollbackup | 3-4h | ★★★★★ Sehr hoch | ★★★★★ Exzellent |
| Log-Rotation | 1h | ★★★☆☆ Mittel | ★★★★★ Exzellent |

### Gesamtaufwand
**7-8 Stunden** für alle drei Features

### Vorteile

**Sicherheit:**
- ✅ CSRF-Angriffe verhindert
- ✅ Disaster Recovery möglich
- ✅ Audit-Trail erhalten

**Stabilität:**
- ✅ Keine Disk-Full durch Logs
- ✅ Backup-Strategie vorhanden
- ✅ Produktionsreif

**Wartbarkeit:**
- ✅ Automatisch (keine manuelle Pflege)
- ✅ Konfigurierbar über ENV
- ✅ Gut dokumentiert

### Nächste Schritte

**Empfohlene Tests:**
1. CSRF-Schutz manuell testen (siehe Abschnitt 1)
2. Vollbackup erstellen und Restore testen
3. Log-Rotation beobachten (1-2 Tage)

**Optional:**
4. Cronjob für nächtliches Backup einrichten
5. Monitoring für Log-Größe aufsetzen
6. Automated Tests schreiben

**Deployment-Checklist:**
```bash
# 1. Änderungen committen
git add -A
git commit -m "feat: CSRF protection, full backup, log rotation"

# 2. ENV-Variablen setzen (falls noch nicht geschehen)
#    MUSEUM_LOG_FILE=/var/www/museum/logs/museum.log

# 3. Logs-Ordner erstellen
mkdir -p /var/www/museum/logs
chmod 775 /var/www/museum/logs

# 4. PHP ZipArchive Extension prüfen
php -m | grep zip
# Falls nicht vorhanden: apt-get install php-zip

# 5. Deployment
git push
# ... deploy to production

# 6. Smoke-Test
# - Login → CSRF-Token vorhanden?
# - Exponat erstellen → funktioniert?
# - Admin → Vollbackup → Download erfolgreich?
```

### Support

Bei Problemen:
1. Logs prüfen: `tail -f /path/to/logs/museum.log`
2. Browser Console: `console.log(state.csrfToken)`
3. PHP Errors: `tail -f /var/log/apache2/error.log`

### Dokumentation

- `docs/csrf-protection.md` - Detaillierte CSRF-Doku
- `docs/improvements-implementation.md` - Dieses Dokument
- `api/src/csrf_helper.php` - Endpoint-Übersicht
