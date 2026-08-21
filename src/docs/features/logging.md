# Produktivlogging und Betriebsprotokoll

Stand: 21. August 2026

## Zweck und Grenzen

Das Betriebsprotokoll hilft Administratoren bei technischen Fehlern, ohne
Provider-Access-Logs oder eine SSH-Sitzung für jede erste Diagnose zu
benötigen. Es ist kein Benutzeraktivitäts-, Zugriffs- oder Fachjournal.
World4You-Access-Logs und das Beilagenjournal bleiben getrennt.

Die Anwendung protokolliert keine IP-Adressen, Querystrings, Passwörter,
Tokens, Cookies, Authorization-Header, E-Mail-Adressen oder Request-Bodies.
Kontext wird rekursiv bereinigt sowie in Tiefe, Anzahl und Stringlänge
begrenzt. Benutzer erscheinen höchstens über ihre interne numerische ID.

## Aktivierung

Ohne Konfiguration bleibt das Dateilogging deaktiviert und die Anwendung läuft
normal weiter. Die Auflösung erfolgt in dieser Reihenfolge:

1. Umgebungsvariable `MUSEUM_LOG_FILE`;
2. nicht deployte `config/log.php` mit `return ['file' => '/absoluter/pfad'];`;
3. deaktiviert.

Die Vorlage `config/log.remote.example.php` zeigt die Produktionsform. Der
Zielpfad muss außerhalb des Webverzeichnisses und innerhalb der für Web-PHP
erlaubten `open_basedir`-Pfade liegen. Bei World4You ist dafür
`/home/.sites/128/site639/tmp/museum-archiv-logs/` vorgesehen. Empfohlen sind
`0750` für das Verzeichnis und `0640` für Log- und Lockdatei.

## Format, Rotation und Fehler

Jede Zeile ist ein eigenständiges JSON-Objekt der Version 1 mit Zeitpunkt,
Level, Event-Name und Request-ID. Methode, normalisierte Route, HTTP-Status,
Akteur-ID und bereinigter Kontext sind optional.

Rotation und Append verwenden dieselbe stabile Lockdatei. Rotiert wird beim
UTC-Tageswechsel oder ab 10 MiB. Nur exakt passende Archive werden nach 30
Tagen entfernt. Ein Loggerfehler darf die API-Antwort nicht beschädigen: Er
fällt auf das PHP-Serverlog zurück und wird für den Adminstatus markiert.
Unbehandelte Exceptions und erfassbare Fatals erzeugen strukturierte Events.

## Adminanzeige und Diagnose

`GET /api/v1/admin/index.php?_path=logs` ist nur für Admins erreichbar. Die
Antwort liest höchstens 256 KiB aus der aktuellen Datei und dem neuesten
passenden Archiv und liefert maximal 100 Ereignisse. Unvollständige oder
kaputte Zeilen werden übersprungen. Clientparameter können keinen Dateipfad
oder Leseumfang verändern.

Der Browser erhält niemals Exceptionmeldungen, Dateipfade, SQL-Texte oder
Stacktraces. Warnungen und Fehler bieten einen Detaildialog mit einer aus dem
kontrollierten Ereigniscode abgeleiteten Beschreibung, einer sicheren
Handlungsempfehlung, Route, Status und vollständiger Request-ID. Es wird dabei
kein Rohtext aus der Logdatei nachgeladen. Für die Tiefendiagnose per SSH
dienen Zeitpunkt und Request-ID als Suchschlüssel.

## Abnahme und Rückfall

Nach der Aktivierung:

1. im Adminbereich `aktiv`, `lesbar` und `beschreibbar` prüfen;
2. regulär ab- und anmelden und ein `auth_login`-Event nachweisen;
3. sicherstellen, dass die Logdatei per HTTP nicht erreichbar ist;
4. nach dem Tageswechsel Archivname und Rechte prüfen.

Zum Abschalten `config/log.php` entfernen oder `MUSEUM_LOG_FILE` zurücknehmen.
Die Anwendung arbeitet weiter und zeigt den Logger als deaktiviert an.
