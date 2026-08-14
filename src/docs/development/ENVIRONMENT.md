# Entwicklungsumgebung und Bereitstellung

Stand: 2026-08-12

Die lokale Anwendung wird vollstaendig ueber Docker Desktop betrieben. Die verbindliche Anleitung fuer Architektur, Start, Tests, Datenmigration, Backup und Fehlerdiagnose steht in [`docker.md`](../../../docker.md).

Lokale Dienste:

- Frontend: `http://localhost:5175/archiv/`
- Backend: `http://localhost:8000/api/v1/`
- MariaDB vom Host: `localhost:3307`
- MariaDB zwischen Containern: `mariadb:3306`

Native PHP-, MariaDB- oder Node-Projektserver sind nicht erforderlich. Node.js darf fuer andere Werkzeuge, insbesondere Codex, installiert bleiben.

Provider-Konfigurationen sind von der lokalen Entwicklung getrennt. Reale Dateien `src/config/db.remote.php`, `src/config/webdav.remote.php` und `src/config/storage.profile.php` bleiben lokal und werden ignoriert; im Repository liegen ausschliesslich die bereinigten `*.example.php`-Vorlagen. `MUSEUM_STORAGE_PROFILE` beziehungsweise `storage.profile.php` waehlt die Medienablage unabhaengig vom Datenbankprofil. Provider-Zugangsdaten gehoeren weder in Dokumentation noch in Git.

Der spaetere World4You-Build bleibt ein eigener Vorgang:

```powershell
docker compose run --rm frontend npm run build
```

Der ignorierte Ordner `dist/` ist anschliessend zu pruefen. Provider-Secrets werden erst lokal fuer das Deployment bereitgestellt und nie vom Docker-Entwicklungsstack verwendet.
