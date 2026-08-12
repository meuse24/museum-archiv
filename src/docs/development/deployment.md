# Upload-Anleitung zum Provider

Diese Anleitung beschreibt den aktuellen Build- und Upload-Prozess nach der Reorganisation (Quelle in `/src`, Deployment in `/dist`).

---

## 1) Build erstellen (lokal)

```bash
cd /var/www/museum-archiv/src/client
npm run build
```

**Ergebnis:** `/var/www/museum-archiv/dist` ist das getrennte Provider-Paket (Frontend + API + Lib + Config). Vor einem Upload muss der ignorierte Build-Ordner lokal geprueft werden.

---

## 2) Upload (FTP)

**Ziel:** Den kompletten Inhalt von `/dist` nach `/archiv/` auf dem Webspace hochladen.

**Zielstruktur (Server):**
```
public_html/archiv/    (= dist/)
├── index.html
├── assets/
├── api/
├── lib/
├── config/
└── uploads/ (nur local genutzt)
```

**FTP-Zugangsdaten:** Ausschliesslich im Passwortmanager bzw. in der Provider-Verwaltung; niemals im Repository.

---

## 3) Konfiguration auf dem Webspace

**DB-Profil:**
- `config/db.profile.php` auf `remote` setzen (via Script oder manuell).

**DB-Credentials:**
- `config/db.remote.php` enthaelt die Provider-Zugangsdaten.

**WebDAV-Credentials:**
- `config/webdav.remote.php` wird nur lokal aus der bereinigten Vorlage erstellt und darf nicht eingecheckt werden.

**Debug-Flag:**
- `config/debug.php` steuert API-Debug-Ausgaben (prod: `false`).

---

## 4) Funktionstest (nach Upload)

1. **App-Start:**  
   `https://meuse24.info/archiv`

2. **API-Check:**  
   `https://meuse24.info/archiv/api/v1/exponate/200`  
   → Sollte genau **1 Datensatz** liefern.

3. **Login:**  
   Test-Login mit Admin-Benutzer (siehe ENVIRONMENT.md).

**Backup-Hinweis (remote):**
- `GET /api/v1/admin/full-backup` liefert DB-only; Cloud-Backup der Medien erfolgt manuell.
**WebDAV Health-Check (admin):**
- `GET /api/v1/admin/webdav-health` liefert Status + Antwortzeit.

**Optionaler Kurztest (Script):**
```bash
./src/scripts/health-check.sh https://meuse24.info/archiv
```

---

Stand: 2025-12-26
