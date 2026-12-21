import type { ReactNode } from 'react';
import { Link, Typography } from '@mui/material';

export type HelpTocItem = {
  id: string;
  label: string;
};

export type HelpSection = {
  id: string;
  title: string;
  body: ReactNode;
};

export const tocItems: HelpTocItem[] = [
  { id: 'start', label: '1. Einstieg' },
  { id: 'login', label: '2. Login und Rollen' },
  { id: 'suche', label: '3. Suche und Liste' },
  { id: 'pagination', label: '4. Seiten' },
  { id: 'exponat', label: '5. Exponat erfassen' },
  { id: 'details', label: '6. Detaildaten je Detailtyp' },
  { id: 'bearbeiten', label: '7. Bearbeiten und Löschen' },
  { id: 'beilagen', label: '8. Beilagen (Fotos und PDF)' },
  { id: 'bewertungen', label: '9. Bewertungen' },
  { id: 'druck', label: '10. Drucken' },
  { id: 'csv', label: '11. CSV-Export' },
  { id: 'kataloge', label: '12. Kataloge und Aktenplan' },
  { id: 'berichte', label: '13. Versicherungsreport und Prüflisten' },
  { id: 'benutzer', label: '14. Benutzerverwaltung (Admin)' },
  { id: 'sicherung', label: '15. Datensicherung (Admin)' },
  { id: 'wartung', label: '16. Wartung (Admin)' },
  { id: 'betriebsprotokoll', label: '17. Betriebsprotokoll (Admin)' },
  { id: 'besuch', label: '18. Besucherseite (QR-Code/Vorlesen)' },
  { id: 'info', label: '19. Info' },
  { id: 'danksagung', label: '20. Danksagung' },
];

export const helpSections: HelpSection[] = [
  {
    id: 'start',
    title: '1. Einstieg',
    body: (
      <>
        <Typography variant="body2" color="text.secondary" sx={{ mt: 1 }}>
          Die Anwendung verwaltet die Exponate des Polizeimuseums Vorarlberg: erfassen, suchen, bebildern,
          bewerten, drucken und über einen QR-Code für Besucher zugänglich machen.
        </Typography>
        <ul>
          <li>Navigation über das Hamburger-Menü oben rechts.</li>
          <li>Ohne Anmeldung sind Login, Hilfe, Break &amp; Play sowie Einladung, E-Mail-Bestätigung und Passwort-Wiederherstellung erreichbar.</li>
          <li>Nach der Anmeldung: Exponate, Versicherungsreport und Prüflisten — für Admins zusätzlich Kataloge sowie die Administration.</li>
          <li>Die Besucherseite ist der einzige öffentlich erreichbare Bereich mit bewusst freigegebenen Exponatdaten.</li>
          <li>
            <strong>Mehrfachauswahlfelder</strong> (z. B. Ausrüstungsarten, Epochen) bleiben nach jedem Klick
            bewusst offen, damit mehrere Einträge nacheinander gewählt werden können. Ganz unten in der Liste
            steht dafür hervorgehoben <strong>Auswahl beenden</strong> — ein Klick darauf schließt das Feld,
            ohne selbst als Auswahl übernommen zu werden. Alternativ schließen Esc, Tab oder ein Klick daneben.
          </li>
        </ul>
      </>
    ),
  },
  {
    id: 'login',
    title: '2. Login und Rollen',
    body: (
      <>
        <ul>
          <li>Zwei Rollen: <strong>Erfasser</strong> und <strong>Admin</strong>.</li>
          <li>Erfasser dürfen alles anlegen, ändern und bebildern.</li>
          <li>Nur Admins dürfen Exponate löschen, Kataloge pflegen und Benutzer verwalten.</li>
          <li>Passwort ändern über das Menü. Regeln: mindestens 8 Zeichen, Buchstaben und Ziffern.</li>
          <li>Wird ein Konto stillgelegt, endet auch eine offene Sitzung beim nächsten Zugriff.</li>
        </ul>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>Einladung, Bestätigung und vergessenes Passwort</Typography>
        <ol>
          <li>Neue Benutzer erhalten ihren Benutzernamen in der Einladung. Beim Öffnen des Links wird er nochmals über den Passwortfeldern angezeigt. Das selbst gewählte Passwort bestätigt zugleich die E-Mail-Adresse.</li>
          <li>Wer sein Passwort vergessen hat, wählt auf der Login-Seite <strong>Passwort vergessen?</strong> und gibt die hinterlegte E-Mail-Adresse ein.</li>
          <li>Die Reset-Mail nennt den Benutzernamen. Nach dem Speichern erfolgt die Anmeldung mit diesem Namen und dem neuen Passwort.</li>
          <li>Ist die Einladung oder Bestätigungsmail nicht mehr auffindbar, führt <strong>Bestätigungs-E-Mail erneut senden</strong> mit Benutzername oder E-Mail-Adresse zu einem neuen Link.</li>
          <li>Auch die Bestätigungsmail nach einer Adressänderung nennt den Benutzernamen und führt zurück zur Anmeldung.</li>
          <li>Einladungslinks gelten 7 Tage, Bestätigungslinks 24 Stunden und Reset-Links 30 Minuten. Jeder Link funktioniert nur einmal; eine Neuanforderung entwertet den vorherigen Link.</li>
          <li>Die Anforderungsseite bestätigt aus Sicherheitsgründen immer nur, dass gegebenenfalls eine E-Mail versendet wurde. Auch bei einer unbekannten Adresse erscheint dieselbe Meldung.</li>
          <li>Benutzername und Passwort sicher verwahren, nicht gemeinsam ungeschützt notieren und niemals weitergeben.</li>
        </ol>
        <Typography variant="body2" color="text.secondary">
          Kommt keine Nachricht an, Spam-Ordner und eingegebene Adresse prüfen und frühestens nach zehn Minuten erneut anfordern. Danach einen Admin bitten, die hinterlegte Adresse und den Kontostatus zu kontrollieren.
        </Typography>
      </>
    ),
  },
  {
    id: 'suche',
    title: '3. Suche und Liste',
    body: (
      <>
        <ul>
          <li>Die Volltextsuche durchsucht <strong>Bezeichnung, Modell, Beschreibung (Text Besucherseite) und interne Anmerkung</strong>.</li>
          <li>Sie findet auch Wortteile: <code>Mantel</code> findet <code>Dienstmantel</code>.</li>
          <li>Filter: Gruppe, Detailtyp, Standort → Raum → Ablage, Epoche, Zustand, Erfassungsstatus.</li>
          <li>Die Filter bauen aufeinander auf: ein Raum lässt sich erst nach Wahl des Standorts auswählen.</li>
          <li>Suche und Filter stehen in der Adresszeile — die Trefferliste lässt sich als Lesezeichen ablegen oder weitergeben.</li>
          <li>Ein Klick auf einen Eintrag öffnet die Detailansicht.</li>
          <li>Gelöschte Exponate erscheinen in keiner Liste und in keinem Bericht.</li>
        </ul>
        <Typography variant="body2" color="text.secondary">
          Über der Liste: <code>Druckliste</code> und <code>CSV-Export</code> übernehmen die aktuell gesetzten Filter.
        </Typography>
      </>
    ),
  },
  {
    id: 'pagination',
    title: '4. Seiten',
    body: (
      <ul>
        <li>Seitengröße wählbar; Navigation über Zurück/Weiter unter der Liste.</li>
        <li>Angezeigt werden aktuelle Seite, Gesamtseiten und Trefferzahl.</li>
        <li>Sortierung nach Objektnummer, Bezeichnung, Detailtyp, Standort, Zustand, Status oder Änderungsdatum.</li>
      </ul>
    ),
  },
  {
    id: 'exponat',
    title: '5. Exponat erfassen',
    body: (
      <>
        <Typography variant="body2" color="text.secondary" sx={{ mt: 1 }}>
          Die Erfassung läuft in drei Schritten. Über <strong>Neues Exponat</strong> in der Liste.
        </Typography>
        <ol>
          <li>
            <strong>Zuordnung und Detailtyp.</strong> Erst die Gruppe (z. B. Papier/Daten), dann die Objektart
            (z. B. Foto). Hat eine Gruppe nur eine Objektart, wird sie automatisch gewählt. Mit
            <code>Entwurf anlegen und weiter</code> entsteht der Datensatz — ab hier hat er seine endgültige
            Objektnummer.
          </li>
          <li>
            <strong>Detaildaten.</strong> Nur die Felder der gewählten Objektart, siehe Abschnitt 6.
          </li>
          <li>
            <strong>Grunddaten.</strong> Epoche, Standort, Herkunft, Zustand, Wert, die beiden Textfelder und
            zuletzt die Bezeichnung. Fehlt eine Ablage, wählen Sie zuerst Standort und Raum. Admins können dann über <strong>+</strong> eine Ablage ergänzen (Abschnitt 12).
          </li>
        </ol>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>Objektnummer</Typography>
        <ul>
          <li>Wird beim Anlegen des Entwurfs vergeben (<code>EXP-2026-0001</code>) und ist sofort die echte Nummer für das Etikett am Objekt.</li>
          <li>Eine vergebene Nummer wird nie wiederverwendet — auch nicht, wenn Sie den Datensatz löschen.</li>
          <li>Vier Erfasser können gleichzeitig anlegen, ohne dieselbe Nummer zu erhalten.</li>
        </ul>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>Entwurf oder abgeschlossen</Typography>
        <ul>
          <li><strong>Als Entwurf speichern:</strong> jederzeit möglich, auch halb ausgefüllt. Die Erfassung lässt sich unterbrechen.</li>
          <li><strong>Speichern &amp; abschließen:</strong> prüft auf Vollständigkeit. Fehlt etwas, nennt die Meldung die fehlenden Felder und es wird nichts gespeichert.</li>
          <li>Für den Abschluss nötig: Bezeichnung, Standort, Zustand, Herkunft, Epoche und die Pflichtfelder der jeweiligen Objektart.</li>
          <li><strong>Nicht</strong> nötig: Titelbild und Bewertung. Beide erscheinen nur als Hinweis in der Prüfliste.</li>
        </ul>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>Bezeichnung und Vorschlag</Typography>
        <ul>
          <li>Die Bezeichnung ist der Name des Objekts in Trefferliste, Detailansicht, Druckblatt, CSV und auf der Besucherseite.</li>
          <li>Sie steht bewusst am Ende der Maske: Der Knopf <code>Vorschlag übernehmen</code> setzt sie aus den zuvor erfassten Fachdaten zusammen — etwa <em>Tellerkappe, Inspektor, 1945–2005</em>.</li>
          <li>Der Vorschlag steht als Hinweis unter dem Feld, noch bevor Sie klicken. Sie können ihn immer überschreiben.</li>
          <li>Der Vorschlag ist eine Kopie: Ändern Sie später ein Quellfeld, bleibt die Bezeichnung stehen. In der Bearbeitungsmaske frischt ein Klick sie auf.</li>
        </ul>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>Die beiden Textfelder</Typography>
        <ul>
          <li><strong>Beschreibung (Text Besucherseite):</strong> Was ist an diesem Stück bemerkenswert. Wird öffentlich angezeigt und vorgelesen.</li>
          <li><strong>Interne Anmerkung (nicht öffentlich):</strong> Notiz zur Erfassung. Nicht auf der Besucherseite — aber im Druckblatt und im CSV-Export.</li>
          <li>Beide Felder durchsucht die Volltextsuche.</li>
        </ul>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>Serienerfassung</Typography>
        <ul>
          <li>Nach dem Speichern: <code>Weiteres gleichartiges Exponat erfassen</code>.</li>
          <li>Übernommen werden Detailtyp, Standort, Herkunft und Epochen — für zwölf gleiche Tellerkappen aus einem Fund.</li>
          <li>Bezeichnung, Fachdaten und Bewertung bleiben leer, weil sie je Stück verschieden sind.</li>
        </ul>
      </>
    ),
  },
  {
    id: 'details',
    title: '6. Detaildaten je Detailtyp',
    body: (
      <>
        <Typography variant="body2" color="text.secondary" sx={{ mt: 1 }}>
          Es gibt 18 Objektarten. Jede zeigt nur ihre eigenen Felder — leere Felder, die niemanden betreffen,
          gibt es nicht.
        </Typography>
        <ul>
          <li><strong>Ehren/Abzeichen:</strong> Art, Material, Etui, Urkunde.</li>
          <li><strong>Uniform, Kopfbedeckung, Zubehör:</strong> Art (je Objektart gefiltert), Verwendungsgruppe und Dienstgrad.</li>
          <li><strong>Dienstgradabzeichen:</strong> Träger, Paar ja/nein, bei Einzelstück die Seite, dazu die Dienstgrade.</li>
          <li><strong>Ausrüstung:</strong> Arten (Mehrfachauswahl); die Taschenart erscheint nur, wenn eine Art mit Unterart gewählt ist.</li>
          <li><strong>Bewaffnung, Inventar, Daten/Datenträger:</strong> jeweils die Art.</li>
          <li><strong>Buch:</strong> Werktitel, Autor, Erscheinungsjahr, Auflage, Sachzuordnung.</li>
          <li><strong>Zeitung/Zeitschrift:</strong> Jahr, Ausgabe/Monat, gebunden, Sachzuordnung.</li>
          <li><strong>Chronik:</strong> Dienststelle, Band, enthaltene Beilagen, Original oder Kopie.</li>
          <li><strong>Akten:</strong> Aktenzahl aus dem Aktenplan und/oder freie Aktennummer.</li>
          <li><strong>Fotos, Karten/Pläne:</strong> Farbe oder Schwarzweiß; bei Fotos zusätzlich die Darstellung.</li>
          <li><strong>Fahrzeug, Sonstiges, Sonstiges (Papier/Daten):</strong> keine eigenen Fachfelder — die Beschreibung steht in Modell und interner Anmerkung.</li>
        </ul>
        <Typography variant="body2" color="text.secondary">
          Auswahlfelder mit drei Zuständen (ja / nein / nicht angegeben) unterscheiden bewusst zwischen
          „nein" und „noch nicht erfasst".
        </Typography>
      </>
    ),
  },
  {
    id: 'bearbeiten',
    title: '7. Bearbeiten und Löschen',
    body: (
      <>
        <ul>
          <li>Über die Detailansicht: <code>Bearbeiten</code> öffnet dieselbe Maske, beginnend bei den Detaildaten.</li>
          <li>Der Detailtyp lässt sich beim Bearbeiten nicht wechseln — daran hängen die Fachfelder.</li>
          <li>Eine bereits erfasste Bewertung wird nicht vorbelegt. Sonst entstünde bei jedem Speichern ein neuer Eintrag in der Wertehistorie.</li>
        </ul>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>Wenn zwei gleichzeitig arbeiten</Typography>
        <ul>
          <li>Hat jemand anderes den Datensatz zwischenzeitlich geändert, wird Ihr Speichern abgelehnt statt die fremde Änderung zu überschreiben.</li>
          <li>In dem Fall die Seite neu laden und die eigene Änderung erneut eintragen.</li>
        </ul>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>Löschen</Typography>
        <ul>
          <li>Nur Admins, über die Detailansicht, mit Rückfrage.</li>
          <li>Das Exponat verschwindet aus allen Listen, Suchen und Berichten.</li>
          <li>Beilagen und Bewertungen bleiben zugeordnet; die Objektnummer wird nicht frei.</li>
        </ul>
      </>
    ),
  },
  {
    id: 'beilagen',
    title: '8. Beilagen (Fotos und PDF)',
    body: (
      <>
        <ul>
          <li>Aufruf über <code>Beilagen</code> in der Detailansicht oder direkt nach dem Speichern im Wizard.</li>
          <li>Dateien per Drag &amp; Drop ablegen oder auswählen. Erlaubt sind JPEG, PNG, WebP, GIF und PDF.</li>
          <li>Je Beilage: Beschriftung, Urheber, Aufnahmedatum, Reihenfolge.</li>
          <li><strong>Genau ein Titelbild</strong> je Exponat. Es erscheint auf der Besucherseite.</li>
          <li>Dieselbe Datei zweimal hochzuladen wird erkannt und abgewiesen.</li>
          <li>Beim Herunterladen trägt die Datei die aktuelle Objektnummer im Namen.</li>
          <li>Gelöschte Beilagen sind sofort aus der Ansicht verschwunden; die Datei selbst wird erst nach 30 Tagen entfernt.</li>
        </ul>
        <Typography variant="body2" color="text.secondary">
          Wird eine Objektnummer korrigiert, bleiben alle Dateien unangetastet — sie hängen an der internen
          Kennung, nicht an der Nummer.
        </Typography>
      </>
    ),
  },
  {
    id: 'bewertungen',
    title: '9. Bewertungen',
    body: (
      <ul>
        <li>Aufruf über <code>Bewertungen</code> in der Detailansicht.</li>
        <li>Eine Bewertung wird <strong>nie überschrieben</strong>. Jede neue Schätzung kommt als weitere Zeile dazu — so bleibt die Wertentwicklung über die Jahre sichtbar.</li>
        <li>Je Bewertung: Betrag in Euro, Bewertungsjahr, optional Schätzer und Anmerkung. Admins können fehlende Schätzer direkt mit <strong>+</strong> ergänzen.</li>
        <li>Genau eine Zeile ist als <em>aktuell</em> gekennzeichnet: die mit dem jüngsten Bewertungsjahr, bei Gleichstand die zuletzt erfasste.</li>
        <li>Nur diese aktuelle Bewertung zählt im Versicherungsreport.</li>
        <li>Eine erste Bewertung lässt sich auch schon bei der Erfassung in Schritt 3 eintragen.</li>
      </ul>
    ),
  },
  {
    id: 'druck',
    title: '10. Drucken',
    body: (
      <ul>
        <li><strong>Einzelblatt:</strong> <code>Druckblatt</code> in der Detailansicht. Enthält alle Grunddaten, die Fachfelder der Objektart, Zuordnungen, die aktuelle Bewertung und die Beilagen.</li>
        <li><strong>Liste:</strong> <code>Druckliste</code> über der Trefferliste, mit den aktuell gesetzten Filtern.</li>
        <li>Die Liste ist eine Übersicht mit zehn Spalten. Zeigt sie nicht alle Treffer, steht das im Kopf.</li>
        <li>Beide öffnen sich in einem neuen Tab mit Druckknopf und druckfertigem Layout.</li>
      </ul>
    ),
  },
  {
    id: 'csv',
    title: '11. CSV-Export',
    body: (
      <ul>
        <li><code>CSV-Export</code> über der Trefferliste, mit den aktuell gesetzten Filtern.</li>
        <li>Exportiert <strong>alle</strong> Treffer, nicht nur die angezeigte Seite — und bricht nicht bei einer Obergrenze ab.</li>
        <li>Enthält alle Grunddaten inklusive Verfügbarkeit, Herkunft und Versicherungsstatus.</li>
        <li>Semikolon-getrennt und für Excel vorbereitet; Umlaute erscheinen korrekt.</li>
        <li>Fachfelder je Objektart stehen nicht im Export, sondern auf dem Einzelblatt.</li>
      </ul>
    ),
  },
  {
    id: 'kataloge',
    title: '12. Kataloge und Aktenplan',
    body: (
      <>
        <Typography variant="body2" color="text.secondary" sx={{ mt: 1 }}>
          Fehlt ein Auswahlwert? Prüfen Sie zuerst die Schreibweise und die übergeordnete Auswahl. Eine Ablage erscheint nur im zugehörigen Raum.
        </Typography>
        <ul>
          <li>Als Admin können Sie beim Erfassen und Bearbeiten über <strong>+</strong> neben dem Feld einen Wert ergänzen. Geben Sie die Bezeichnung ein und wählen Sie <strong>Anlegen und übernehmen</strong>. Bei Mehrfachauswahl bleiben bisherige Werte ausgewählt.</li>
          <li>Gibt es den Wert bereits, wählen Sie <strong>Vorhandenen übernehmen</strong>. Einen stillgelegten Wert können Sie unter <strong>Kataloge</strong> reaktivieren.</li>
          <li>Der neue Eintrag ist sofort für alle verfügbar und bleibt auch beim Abbrechen des Formulars erhalten. Speichern Sie das Exponat oder die Bewertung separat.</li>
          <li>Für Zuordnungen, Verwendungsgruppen, Dienstgrade, Zustand und Verfügbarkeit nutzen Admins die Katalogverwaltung. Ohne Adminrechte bitten Sie einen Admin um Ergänzung.</li>
          <li>Menüpunkt <code>Kataloge</code> (nur Admins): anlegen, umbenennen, sortieren, stilllegen, reaktivieren, zusammenführen.</li>
          <li><strong>Stilllegen statt löschen:</strong> Ein stillgelegter Wert verschwindet aus den Auswahlfeldern, bereits erfasste Exponate behalten ihn.</li>
          <li><strong>Zusammenführen</strong> räumt Dubletten auf: Alle Verweise wandern auf den Zielwert, der Ausgangswert wird stillgelegt. Für den Fall, dass zwei Erfasser denselben Wert unabhängig angelegt haben.</li>
          <li>Standort → Raum → Ablage hängen zusammen: Ein neuer Raum wird immer unter einem Standort angelegt.</li>
          <li>Die 18 Objektarten sind bewusst nicht änderbar — an ihnen hängt die Maskensteuerung.</li>
          <li>Der <strong>Aktenplan</strong> hat eine eigene Maske (<code>Referenzdaten</code>), weil die Aktenzahl ein fachlicher Schlüssel ist. Der echte Bestand wird nacherfasst.</li>
        </ul>
      </>
    ),
  },
  {
    id: 'berichte',
    title: '13. Versicherungsreport und Prüflisten',
    body: (
      <>
        <Typography variant="subtitle2" sx={{ mt: 1 }}>Versicherungsreport</Typography>
        <ul>
          <li>Summe der Schätzwerte je Standort, dazu die versicherte Teilsumme und der Zeitraum der Bewertungen.</li>
          <li>Gezählt wird je Exponat nur die <strong>jüngste</strong> Bewertung.</li>
          <li>Ein Warnhinweis nennt die Zahl der noch unbewerteten Exponate — die Summe ist dann zu niedrig und für die Versicherung noch nicht belastbar.</li>
          <li>Filter nach Standort und auf ausschließlich versicherte Stücke.</li>
        </ul>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>Prüflisten</Typography>
        <ul>
          <li><strong>Unvollständig:</strong> abgeschlossene Exponate mit Lücken. <em>Entwürfe erscheinen hier nicht</em> — sie dürfen unvollständig sein.</li>
          <li>Rot markierte Angaben fehlen fachlich; graue sind Empfehlungen (kein Titelbild, keine Bewertung) und verhindern den Abschluss nicht.</li>
          <li><strong>Konsistenz:</strong> Widersprüche, die keine Eingabemaske abfangen kann — etwa ein Raum, der zu einem anderen Gebäude gehört.</li>
          <li>Diese Liste sollte im Normalbetrieb leer sein. Steht etwas darin, führt ein Klick auf die Objektnummer direkt zum Datensatz.</li>
        </ul>
      </>
    ),
  },
  {
    id: 'benutzer',
    title: '14. Benutzerverwaltung (Admin)',
    body: (
      <>
        <Typography variant="body2" color="text.secondary" sx={{ mt: 1 }}>
          Der Menüpunkt <strong>Administration</strong> öffnet eine Übersicht mit vier eigenständigen Seiten:
          Benutzerverwaltung, Datensicherung, Wartung und Betriebsprotokoll. Diese zweistufige Navigation
          hält das Hamburger-Menü kurz. Referenzdaten öffnen Sie über den Knopf auf der Übersicht.
        </Typography>
        <Typography variant="subtitle2" sx={{ mt: 1 }}>Benutzer anlegen und bearbeiten</Typography>
        <ol>
          <li>Im Hamburger-Menü <code>Administration</code> öffnen, anschließend <code>Benutzerverwaltung</code> wählen und <strong>Benutzer anlegen</strong> anklicken.</li>
          <li>Das Konto wird ohne Passwort gespeichert. Die Einladung wird automatisch verschickt und nennt den festgelegten Benutzernamen; der Empfänger setzt das Passwort selbst.</li>
          <li>Über das Aktionsmenü lassen sich Stammdaten bearbeiten, Konten stilllegen oder löschen. Eine geänderte E-Mail-Adresse muss erneut bestätigt werden; bis dahin ist keine neue Anmeldung möglich.</li>
        </ol>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>Status und Aktionen</Typography>
        <ul>
          <li><strong>Einladung offen:</strong> Noch kein Passwort gesetzt. Einladung erneut senden oder den Einladungslink anzeigen.</li>
          <li><strong>Bestätigung ausständig:</strong> Passwort vorhanden, aber die aktuelle E-Mail-Adresse ist noch nicht bestätigt. Bestätigung erneut senden oder Link persönlich übergeben.</li>
          <li><strong>E-Mail bestätigt:</strong> Konto ist für den normalen Login bereit. Jetzt kann bei Bedarf <strong>Passwort-Reset per E-Mail</strong> ausgelöst werden.</li>
          <li><strong>Inaktiv:</strong> Anmeldung und Mailaktionen sind gesperrt, bis das Konto wieder aktiviert wird.</li>
        </ul>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>Sicherer Umgang mit Links</Typography>
        <ul>
          <li>Den angezeigten Einladungslink nur verwenden, wenn die E-Mail-Zustellung nicht funktioniert oder der Empfänger persönlich bekannt ist. Er ist wie ein Passwort zu behandeln und nur über einen sicheren, persönlichen Weg weiterzugeben.</li>
          <li>Nach dem Schließen lässt sich derselbe Klartext-Link nicht erneut anzeigen. Ein neuer Link entwertet den vorherigen.</li>
          <li>Reset-Links werden dem Admin niemals angezeigt. Der Empfänger erhält sie ausschließlich an seine bestätigte Adresse.</li>
          <li>Ein Reset ändert das Passwort erst beim Einlösen des Links und beendet danach bestehende Sitzungen. Das bloße Auslösen sperrt das bisherige Passwort nicht. Die Mail und der Dialog nennen den Benutzernamen.</li>
          <li>Sie können sich nicht selbst die Adminrolle entziehen, sich nicht selbst stilllegen und sich nicht selbst löschen.</li>
        </ul>
      </>
    ),
  },
  {
    id: 'sicherung',
    title: '15. Datensicherung (Admin)',
    body: (
      <>
        <p>
          Öffnen Sie im Hamburger-Menü <code>Administration</code> und auf der Übersicht die Seite <code>Datensicherung</code>.
          Dort stehen zwei Sicherungen bereit. Beide werden vor der
          Auslieferung geprüft: Fehlt etwas, bricht der Vorgang mit einer Meldung ab, statt eine
          unbrauchbare Datei zu erzeugen.
        </p>
        <ul>
          <li>
            <strong>Vollsicherung</strong> (ZIP): Datenbank und eine Anleitung zum Zurückspielen. Bei lokaler
            Ablage enthält sie zusätzlich die Beilagen. Bei WebDAV-Ablage sind die Beilagen nicht im ZIP; ihr
            Dateistand wird getrennt als versionierter Speicher-Snapshot gesichert.
          </li>
          <li><strong>Datenbanksicherung</strong> (SQL): nur die Datenbank, ohne die hochgeladenen Dateien.</li>
        </ul>
        <p>
          Die Datei landet in Ihrem Download-Ordner. <strong>Bewahren Sie sie außerhalb des
          Servers auf</strong> — eine Sicherung, die neben den Daten liegt, ist im Ernstfall mit
          ihnen verloren. Ohne Cronjob beim Webhoster gibt es keine automatische Sicherung; machen
          Sie es zur Gewohnheit, etwa nach jeder Erfassungssitzung.
        </p>
      </>
    ),
  },
  {
    id: 'wartung',
    title: '16. Wartung (Admin)',
    body: (
      <>
        <p>
          Die eigenständige Seite <code>Wartung</code> zeigt abgeschlossene Datensätze mit fehlenden Pflichtangaben,
          Speicherbelegung, Erreichbarkeit des Beilagenspeichers und Auffälligkeiten bei den Beilagen —
          etwa eine Datei ohne Eintrag oder einen Eintrag ohne Datei. Entwürfe zählen bewusst nicht als
          unvollständige Abschlüsse. <code>Neu prüfen</code> aktualisiert den Befund, ändert aber keine Fachdaten.
        </p>
        <p>
          Gibt es Befunde bei den Beilagen, erscheint der Knopf <code>Aufräumen ausführen</code>.
          Er entfernt endgültig, was seit mehr als 30 Tagen gelöscht ist, räumt liegengebliebene
          Zwischendateien abgebrochener Uploads weg und ordnet Dateien ohne Eintrag wieder zu.
          Erst dieser Schritt gibt Speicherplatz frei; das Löschen in der Beilagenliste merkt die
          Datei nur vor. Reicht die Zeit nicht für alles, sagt die Meldung es — dann noch einmal
          ausführen.
        </p>
      </>
    ),
  },
  {
    id: 'betriebsprotokoll',
    title: '17. Betriebsprotokoll (Admin)',
    body: (
      <>
        <p>
          Die eigenständige Seite <code>Betriebsprotokoll</code> zeigt, ob das technische Logging aktiv, lesbar
          und beschreibbar ist, sowie höchstens die letzten 100 bereinigten Ereignisse. Eine leere
          Liste ist normal. <code>Neu laden</code> aktualisiert den Stand, ohne selbst einen neuen
          Protokolleintrag zu erzeugen.
        </p>
        <ul>
          <li>Die Tabelle enthält Zeitpunkt, Schweregrad, Ereignis, Route, HTTP-Status und eine gekürzte, kopierbare Request-ID.</li>
          <li>IP-Adressen, Querystrings, Passwörter, Tokens, Cookies, E-Mail-Adressen und Request-Bodies werden nicht protokolliert.</li>
          <li>Fehlermeldungen, Dateipfade, SQL-Texte und Stacktraces erscheinen nie im Browser. Sie bleiben der geschützten Diagnose per SSH vorbehalten.</li>
          <li><strong>Deaktiviert</strong> ist ein zulässiger Zustand, solange kein Produktivlog konfiguriert wurde. <strong>Fehlerhaft</strong> bedeutet, dass ein Administrator die Serverkonfiguration prüfen muss.</li>
          <li>Bei Warnungen und Fehlern öffnet <code>Details</code> eine bereinigte Beschreibung mit Handlungsempfehlung, Route, Status und vollständiger Request-ID.</li>
          <li>Für eine Supportanfrage Zeitpunkt, Ereignis und vollständige Request-ID kopieren; keine Zugangsdaten oder Sicherungsdateien versenden.</li>
        </ul>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>Request-ID verwenden</Typography>
        <ol>
          <li>Beim betroffenen Fehler <code>Details</code> öffnen und die Beschreibung lesen.</li>
          <li>Die empfohlene Maßnahme höchstens einmal ausführen, sofern der Dialog eine Wiederholung empfiehlt.</li>
          <li>Bleibt der Fehler bestehen, die vollständige Request-ID zusammen mit Zeitpunkt und ausgeführter Aktion an die technische Betreuung weitergeben.</li>
        </ol>
        <p>
          Die Beschreibung wird aus einem bekannten Ereigniscode abgeleitet und enthält keine rohe
          Servermeldung. Dadurch bleibt sie hilfreich, ohne möglicherweise sensible technische
          Details offenzulegen.
        </p>
      </>
    ),
  },
  {
    id: 'besuch',
    title: '18. Besucherseite (QR-Code/Vorlesen)',
    body: (
      <ul>
        <li>Aufruf über die Detailansicht: <code>Besucherseite</code> öffnet die öffentliche Ansicht, <code>QR-Code PNG</code> erzeugt ein Etikett zum Aufkleben.</li>
        <li>Die Seite ist ohne Anmeldung erreichbar; sie zeigt Bezeichnung, Beschreibung und das Titelbild aus den Beilagen.</li>
        <li>Vorgelesen wird die <strong>Beschreibung (Text Besucherseite)</strong> — nicht die interne Anmerkung. Was Besucher hören sollen, gehört also in dieses Feld.</li>
        <li>Ist die Beschreibung leer, bleibt der Vorlese-Knopf grau.</li>
        <li>Schreiben Sie den Text zum Hören: ganze Sätze, ausgeschriebene Zahlen und Abkürzungen.</li>
        <li>Stimme und Geschwindigkeit lassen sich einstellen; auf iPhone/iPad muss der Lautlos-Schalter aus sein.</li>
        <li>Der Link enthält einen kurzen Code statt der Datenbank-ID, damit sich Nachbarnummern nicht durchprobieren lassen.</li>
      </ul>
    ),
  },
  {
    id: 'info',
    title: '19. Info',
    body: (
      <>
        <Typography variant="body2" color="text.secondary" sx={{ mt: 1 }}>
          Das Museum-Archiv ist eine speziell für das Polizeimuseum Vorarlberg entwickelte Webanwendung.
          Es unterstützt die langfristige, nachvollziehbare Erfassung und Vermittlung des Sammlungsbestands.
        </Typography>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>Funktionsumfang</Typography>
        <ul>
          <li>Strukturierte Erfassung von 18 Objektarten mit pflegbaren Fachkatalogen.</li>
          <li>Recherche, Filter, Druck, CSV-Export, Beilagen, Wertehistorie und Qualitätsprüfungen.</li>
          <li>Öffentliche Besucherseite mit QR-Code, Titelbild und Vorlesefunktion.</li>
          <li>Rollenbasierter Zugang, verifizierte E-Mail-Adressen und einmalige Einladungs-, Bestätigungs- und Reset-Links.</li>
          <li>Geprüfte Datenbank- und Vollsicherungen sowie Wartung für lokalen oder WebDAV-basierten Beilagenspeicher.</li>
          <li>Datenschutzbereinigtes Betriebsprotokoll für Administratoren mit geschützter SSH-Tiefendiagnose.</li>
        </ul>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>Datenschutz und Verantwortung</Typography>
        <ul>
          <li>Öffentlich erscheinen nur Bezeichnung, Beschreibung und freigegebenes Titelbild eines über QR-Code aufgerufenen Exponats.</li>
          <li>Interne Anmerkungen, Bewertungen, Verwaltungsdaten und Benutzerkonten bleiben angemeldeten Berechtigten vorbehalten.</li>
          <li>Das Betriebsprotokoll verzichtet auf IP-Adressen, Querystrings, E-Mail-Adressen und Zugangsdaten.</li>
          <li>Für fachliche Inhalte, Rechte an Bildern und die sichere externe Aufbewahrung von Sicherungen ist das Museum verantwortlich.</li>
          <li>Bei Fragen zu Konto, Daten oder Bedienung bitte an einen Administrator des Museum-Archivs wenden.</li>
        </ul>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>Technischer Stand</Typography>
        <ul>
          <li>Frontend: React 19, TypeScript 5.9, MUI 7, React Router 7 und TanStack Query 5.</li>
          <li>Backend: PHP 8.2 oder neuer mit REST-API und PHPMailer 6.</li>
          <li>Datenbank: MariaDB 12.1, Datenmodell v2 mit 52 Tabellen und 4 Prüf-Views.</li>
          <li>Qualitätssicherung: Vitest, React Testing Library, PHP-Integrationstests und Playwright.</li>
        </ul>
        <Typography variant="body2" color="text.secondary">Stand der Hilfe: 21. August 2026</Typography>
      </>
    ),
  },
  {
    id: 'danksagung',
    title: '20. Danksagung',
    body: (
      <>
        <Typography variant="body2" color="text.secondary" sx={{ mt: 1 }}>
          Dank gilt allen Mitarbeiterinnen und Mitarbeitern des Polizeimuseums Vorarlberg, die den Bestand
          bewahren, fachlich erschließen und ihr Wissen für die digitale Dokumentation bereitstellen.
        </Typography>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>Open-Source-Komponenten und Webstandards</Typography>
        <ul>
          <li>React, TypeScript, Vite, React Router und TanStack Query.</li>
          <li>MUI und Emotion für Oberfläche und Gestaltung.</li>
          <li>React Hook Form und Zod für Formulare und Validierung.</li>
          <li>node-qrcode für QR-Codes und die Web Speech API für die Vorlesefunktion.</li>
          <li>PHP, PHPMailer und MariaDB für API, E-Mail-Versand und Datenhaltung.</li>
          <li>Vitest, React Testing Library, ESLint, Prettier und Docker für Entwicklung und Qualitätssicherung.</li>
        </ul>
        <Typography variant="subtitle2" sx={{ mt: 2 }}>Unterstützende Entwicklungswerkzeuge</Typography>
        <ul>
          <li>OpenAI Codex</li>
          <li>Claude Code von Anthropic</li>
        </ul>
        <Typography variant="body2" color="text.secondary">
          Die Namen und Marken der genannten Projekte gehören ihren jeweiligen Rechteinhabern.
        </Typography>
        <Typography variant="body2" color="text.secondary" sx={{ mt: 1 }}>
          © 2024–2026 Günther Meusburger ·{' '}
          <Link href="https://www.meuse24.info" target="_blank" rel="noopener noreferrer">
            www.meuse24.info
          </Link>
        </Typography>
      </>
    ),
  },
];
