# Legacy Flows

Status: UI-Code (ui/app.js) gelesen, Kernflüsse notiert; Screenshots fehlen noch.

## Navigation & Views
- Views: Liste (`viewList`), Exponat (`viewExponat`), Auth (`viewAuth`), Admin (`viewUsers`), Hilfe (`viewHelp`).
- Menü-Buttons: Suche & Liste, Neues Exponat, Admin (hidden bis Login als admin), Hilfe, Login.
- QR-Code: `showQrCode` erstellt PNG mit Code-URL (`exponat.html?code=...`); `viewExponatPage` öffnet Detailseite mit Code.
- Print: `printExponat` (einzelne Detail-Print-Route), `printList` Button (nicht im Code gesehen; nur Einzel-Print).

## Auth
- Login-Form (username/password), Submit oder Button → `/auth/login/` (PATH_INFO).
- Nach Login: CSRF wird geholt, Liste geladen, Admin-Tab freigeschaltet (`role === 'admin'`).
- Logout: `/auth/logout/` (CSRF nötig), Cache wird geleert.
- Passwort ändern (Self-Service): Formular mit Strength-Meter, POST `/auth/password/` (CSRF).
- Fehleranzeige: Toast + Hint; bekannte Errors aus `ERROR_MESSAGES`.

## Suche & Liste
- Filter: `q`, `objekt_typ`, `kategorie_id`, `aktenzahl`, `epoche`, `zustand`, `exponat_id` (direkt).
- Pagination: page/pageSize (Dropdown 10/20/50/100), Debounce bei `q`.
- Caching: Referenzen (Kategorien/Aktenplan) 24h, Listen 5 min (localStorage).
- Sortierung: Klick auf Spalten-Header (id, titel, objekt_typ, kategorie).
- Selektionsfluss: Klick/Enter/Space auf Zeile → lädt Detail, wechselt View, Dirty-Check vor Wechsel.
- Empty/Error: Meta-Text zeigt „lade…/Fehler/0 Treffer“, Toast bei Fehlern.

## Exponat-Formular
- Stammdaten + detail-sektionsabhängig per Objektart (`lastObjektTyp` merkt letzte Auswahl).
- Objektart-Wechsel: Warn-Dialog (confirmDiscardChanges), Detaildaten werden gelöscht/neu initialisiert.
- Pflichtfelder: Titel; Validation-Errors vom Backend werden feldnah angezeigt.
- Dirty-Tracking: Änderungen markieren Pill „ungespeichert“, Warnung bei Wechsel/Logout/List-Reload.
- Speichern: PUT/POST je nach `selectedId`; CSRF vorausgesetzt; nach Save wird Liste neu geladen.
- Löschen: Delete-Dialog, danach Liste reload, Auswahl zurücksetzen.
- View Exponat (öffnen): `exponat.html?code=...` Link.

## Medien
- Panel nur aktiv, wenn Exponat gespeichert.
- Modi: add/edit/none; Upload-Button nur im add, Save im edit.
- Upload: multipart, Felder titel/beschreibung/ist_titelbild/sortierung; Fortschritt-Anzeige (progress); non-images zeigen Platzhalter; Link „öffnen“ führt zur Datei.
- Update: PATCH erlaubt Titel/Beschreibung/Titelbild/Sortierung.
- Löschung: Button je Karte; nach Delete Reload.
- Titelbild-Regel im UI: API lässt mehrere Titelbilder zu; UI zeigt mehrere als „Titelbild“ (keine Enforce-Logik).

## Admin
- Backup: Buttons öffnen `/admin/full-backup` bzw. `/admin/db-export` in neuem Tab; Hint bei Popup-Blocker.
- Benutzerverwaltung: Liste laden (GET /users), neuer Nutzer, speichern (POST/PATCH), löschen (DELETE). Selbst-Löschen/Rolle-ändern wird serverseitig geblockt (Error-Mapping vorhanden).
- Passwort-Strength-Anzeige auch hier beim Eingeben.

## Hilfe
- `help.html` im iframe im Hilfe-Tab; Navigation über Menü.

## Offene Punkte
- Screenshots/visuelle States fehlen.
- Fehler- und Loading-States pro View manuell klicken und dokumentieren.
- Check: Druckliste-Flow (aktuell nur Einzel-Print-Button im Code sichtbar).
