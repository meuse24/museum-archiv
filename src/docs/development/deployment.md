# Upload-Anleitung zum Provider

Diese Anleitung beschreibt den aktuellen Build- und Upload-Prozess nach der Reorganisation (Quelle in `/src`, Deployment in `/dist`).

---

## 1) Build erstellen (lokal)

```bash
cd /var/www/museum-archiv/src/client
npm run build
```

**Ergebnis:** `/var/www/museum-archiv/dist` ist FTP-ready (Frontend + API + Lib + Config + Uploads).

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
└── uploads/
```

**FTP-Zugangsdaten:** Siehe `src/docs/development/ENVIRONMENT.md`.

---

## 3) Konfiguration auf dem Webspace

**DB-Profil:**
- `config/db.profile.php` auf `remote` setzen (via Script oder manuell).

**DB-Credentials:**
- `config/db.remote.php` enthaelt die Provider-Zugangsdaten.

---

## 4) Funktionstest (nach Upload)

1. **App-Start:**  
   `https://meuse24.info/archiv`

2. **API-Check:**  
   `https://meuse24.info/archiv/api/v1/exponate/200`  
   → Sollte genau **1 Datensatz** liefern.

3. **Login:**  
   Test-Login mit Admin-Benutzer (siehe ENVIRONMENT.md).

**Optionaler Kurztest (Script):**
```bash
./src/scripts/health-check.sh https://meuse24.info/archiv
```

---

Stand: 2025-12-26
