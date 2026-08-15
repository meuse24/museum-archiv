# Entwicklungsumgebung und Bereitstellung

Für produktiven Mailversand liegt die nicht versionierte Datei
`src/config/mail.remote.php` auf Basis von `mail.remote.example.php` vor.
World4You wird über `smtp.world4you.com:587` mit STARTTLS und der vollständigen
Absenderadresse als Benutzername angesprochen. Pflichtwerte sind `host`, `port`,
`encryption`, `username`, `password`, `from_email`, `from_name` und `app_url`.
`MUSEUM_APP_URL` kann die Basis der Einladungslinks überschreiben. Die reale
Datei bleibt von Git ausgeschlossen und erhält auf dem Webspace Rechte `600`.
Die produktive `.htaccess` setzt `MUSEUM_RATE_LIMIT_PER_MINUTE=60`; der
PHP-Code verwendet denselben sicheren Default, falls PHP-FPM/CGI den
Apache-Wert nicht übernimmt.
Mail-Endpunkte besitzen zusätzlich strengere feste Grenzen und einen
zehnminütigen DB-Cooldown je Konto und Zweck. Automatisierte Tests verwenden
`MUSEUM_MAIL_TRANSPORT=null` und versenden keine echten Nachrichten.

Stand: 2026-08-15

Die lokale Anwendung wird vollstaendig ueber Docker Desktop betrieben. Die verbindliche Anleitung fuer Architektur, Start, Tests, Datenmigration, Backup und Fehlerdiagnose steht in [`docker.md`](../../../docker.md).

Lokale Dienste:

- Frontend: `http://localhost:5175/archiv/`
- Backend: `http://localhost:8000/api/v1/`
- MariaDB vom Host: `localhost:3307`
- MariaDB zwischen Containern: `mariadb:3306`

Native PHP-, MariaDB- oder Node-Projektserver sind nicht erforderlich. Node.js darf fuer andere Werkzeuge, insbesondere Codex, installiert bleiben.

Provider-Konfigurationen sind von der lokalen Entwicklung getrennt. Reale Dateien `src/config/db.remote.php`, `src/config/webdav.remote.php`, `src/config/mail.remote.php` und `src/config/storage.profile.php` bleiben lokal und werden ignoriert; im Repository liegen ausschliesslich die bereinigten `*.example.php`-Vorlagen. `MUSEUM_STORAGE_PROFILE` beziehungsweise `storage.profile.php` waehlt die Medienablage unabhaengig vom Datenbankprofil. Provider-Zugangsdaten gehoeren weder in Dokumentation noch in Git.

Der spaetere World4You-Build bleibt ein eigener Vorgang:

```powershell
docker compose run --rm frontend npm run build
```

Der ignorierte Ordner `dist/` ist anschliessend zu pruefen. Provider-Secrets werden erst lokal fuer das Deployment bereitgestellt und nie vom Docker-Entwicklungsstack verwendet.
