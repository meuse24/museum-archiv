import ArrowBackIcon from '@mui/icons-material/ArrowBack';
import { Alert, Box, Button, Chip, Divider, Paper, Stack, Typography } from '@mui/material';
import type { ReactNode } from 'react';
import { Link as RouterLink } from 'react-router-dom';

type ChapterProps = {
  title: string;
  children: ReactNode;
};

const Chapter = ({ title, children }: ChapterProps) => (
  <Paper component="section" variant="outlined" sx={{ p: { xs: 2, sm: 2.5 } }}>
    <Typography variant="h6" component="h2">{title}</Typography>
    <Box sx={{ mt: 1 }}>{children}</Box>
  </Paper>
);

export function DataOrganizationHelpPage() {
  return (
    <Stack spacing={2}>
      <Box>
        <Button component={RouterLink} to="/hilfe" startIcon={<ArrowBackIcon />} sx={{ mb: 1 }}>
          Zur normalen Hilfe
        </Button>
        <Typography variant="overline" color="text.secondary">Spezialkapitel</Typography>
        <Typography variant="h4" component="h1">Hintergrundwissen zur Organisation der Daten</Typography>
        <Typography variant="body2" color="text.secondary" sx={{ mt: 1 }}>
          Dieses Kapitel erklärt, warum die Erfassung mehrere Ebenen hat und welche Angaben an welcher Stelle
          richtig aufgehoben sind. Für die tägliche Arbeit genügt meist die normale Hilfe.
        </Typography>
      </Box>

      <Alert severity="info">
        Leitbeispiel: Eine Dienstmütze wird als <strong>Uniformierung → Kopfbedeckung → Mütze</strong> eingeordnet.
        Die drei Begriffe erfüllen unterschiedliche Aufgaben und werden deshalb getrennt gespeichert.
      </Alert>

      <Chapter title="1. Vom Groben zum Genauen: bis zu drei fachliche Ebenen">
        <Typography variant="body2">
          Die Auswahl wird von links nach rechts genauer. Jede Ebene schränkt die nächste ein und verhindert,
          dass lange, unübersichtliche Listen angezeigt werden.
        </Typography>
        <Stack
          direction={{ xs: 'column', sm: 'row' }}
          spacing={1}
          alignItems={{ xs: 'stretch', sm: 'center' }}
          sx={{ my: 2 }}
          divider={<Typography color="text.secondary">→</Typography>}
        >
          <Paper variant="outlined" sx={{ p: 1.5, flex: 1 }}>
            <Typography variant="caption" color="text.secondary">1 · Zuordnung / Gruppe</Typography>
            <Typography fontWeight={700}>Uniformierung</Typography>
            <Typography variant="caption">Die grobe Sammlungskategorie.</Typography>
          </Paper>
          <Paper variant="outlined" sx={{ p: 1.5, flex: 1 }}>
            <Typography variant="caption" color="text.secondary">2 · Detailtyp / Objektart</Typography>
            <Typography fontWeight={700}>Kopfbedeckung</Typography>
            <Typography variant="caption">Bestimmt die passende Fachmaske.</Typography>
          </Paper>
          <Paper variant="outlined" sx={{ p: 1.5, flex: 1 }}>
            <Typography variant="caption" color="text.secondary">3 · Art</Typography>
            <Typography fontWeight={700}>Mütze</Typography>
            <Typography variant="caption">Die genaue fachliche Ausprägung.</Typography>
          </Paper>
        </Stack>
        <ul>
          <li><strong>Zuordnung/Gruppe</strong> bündelt verwandte Objekte, etwa Uniformierung. Sie hilft beim Einstieg, Filtern und Auswerten.</li>
          <li><strong>Detailtyp</strong> legt fest, welche Detailfelder erscheinen. Eine Kopfbedeckung braucht andere Angaben als ein Buch oder Fahrzeug.</li>
          <li><strong>Art</strong> bezeichnet die genaue Ausprägung innerhalb des Detailtyps. Nach Kopfbedeckung werden nur passende Arten wie Mütze oder Tellerkappe angeboten.</li>
        </ul>
        <Typography variant="body2" color="text.secondary">
          Nicht jeder Objektbereich benötigt inhaltlich alle drei Ebenen. Der Detailtyp ist jedoch immer wichtig,
          weil er die Fachmaske steuert. Die Zuordnung wird daraus eindeutig abgeleitet und bleibt damit konsistent.
        </Typography>
      </Chapter>

      <Chapter title="2. Grunddaten und Detaildaten haben verschiedene Aufgaben">
        <Typography variant="subtitle2">Grunddaten: gelten für jedes Exponat</Typography>
        <Typography variant="body2" color="text.secondary">
          Dazu gehören unter anderem Objektnummer, Bezeichnung, Epoche, Standort, Herkunft, Zustand,
          Verfügbarkeit, Modell, Beschreibung (Text Besucherseite) und interne Anmerkung. Eine Dienstmütze, ein Foto und ein Buch
          besitzen diese gemeinsame Grundlage. So können Suche, Listen, Berichte und Exporte alle Exponate
          einheitlich behandeln.
        </Typography>
        <Divider sx={{ my: 2 }} />
        <Typography variant="subtitle2">Detaildaten: gelten nur für die gewählte Objektart</Typography>
        <Typography variant="body2" color="text.secondary">
          Bei der Dienstmütze sind das die Art <strong>Mütze</strong> sowie gegebenenfalls Verwendungsgruppen und
          Dienstgrade. Bei einem Buch wären es stattdessen Werktitel, Autor, Erscheinungsjahr und Auflage. Die
          Maske zeigt nur fachlich passende Felder; dadurch bleiben die Daten verständlich und es entstehen keine
          langen Reihen bedeutungsloser Leerfelder.
        </Typography>
        <Alert severity="warning" variant="outlined" sx={{ mt: 2 }}>
          Die Ebenen sind keine Wiederholungen: <strong>Kopfbedeckung</strong> steuert die Maske, <strong>Mütze</strong>
          beschreibt das konkrete Objekt. Eine fachliche Eigenschaft gehört in das dafür vorgesehene Auswahlfeld,
          nicht ersatzweise in die interne Anmerkung.
        </Alert>
      </Chapter>

      <Chapter title="3. Das Katalogsystem: gemeinsame Begriffe statt freier Schreibweisen">
        <Typography variant="body2">
          Ein <strong>Katalog</strong> ist eine zentral gepflegte Auswahlliste. Zustände, Epochen, Standorte,
          Verwendungsgruppen, Dienstgrade und Arten werden nicht bei jedem Exponat neu eingetippt, sondern aus
          diesen gemeinsamen Listen gewählt. Der sichtbare Begriff <strong>Mütze</strong> ist beispielsweise ein
          Eintrag im Katalog <strong>Uniformarten</strong> und dort dem Detailtyp <strong>Kopfbedeckung</strong>
          zugeordnet.
        </Typography>

        <Typography variant="subtitle2" sx={{ mt: 2 }}>Was ein Katalogeintrag enthält</Typography>
        <ul>
          <li><strong>Bezeichnung:</strong> der für Benutzer sichtbare Text, etwa <em>Mütze</em>.</li>
          <li><strong>Code:</strong> ein kurzer, dauerhaft stabiler technischer Name, etwa <code>kb_muetze</code>. Er besteht aus Kleinbuchstaben, Ziffern und Unterstrichen und lässt sich nach dem Anlegen bewusst nicht mehr ändern.</li>
          <li><strong>Sortierung:</strong> bestimmt die Reihenfolge in Auswahllisten; kleinere Zahlen stehen üblicherweise weiter oben.</li>
          <li><strong>Status:</strong> aktive Werte sind auswählbar, stillgelegte Werte bleiben an bestehenden Exponaten erhalten.</li>
          <li><strong>Übergeordneter Eintrag:</strong> bei abhängigen Katalogen, etwa Detailtyp für Uniformarten, Standort für Räume oder Raum für Ablagen.</li>
        </ul>

        <Typography variant="subtitle2" sx={{ mt: 2 }}>Warum Kataloge vorteilhaft sind</Typography>
        <ul>
          <li><strong>Einheitlichkeit:</strong> Es entstehen nicht die Schreibweisen <em>Dienstmütze</em>, <em>Dienst-Mütze</em> und <em>dienst mütze</em> für denselben Begriff.</li>
          <li><strong>Wiederfinden:</strong> Filter liefern zuverlässig alle Exponate mit demselben Wert.</li>
          <li><strong>Auswertbarkeit:</strong> Bestände können gezählt und verglichen werden, ohne Freitexte nachträglich zu bereinigen.</li>
          <li><strong>Geführte Erfassung:</strong> Abhängige Kataloge zeigen nur passende Werte; bei Kopfbedeckung erscheinen keine Uniformröcke.</li>
          <li><strong>Zentrale Pflege:</strong> Eine korrigierte Bezeichnung erscheint sofort bei allen zugeordneten Exponaten, ohne jeden Datensatz einzeln zu ändern.</li>
          <li><strong>Bestandsschutz:</strong> Ein nicht mehr verwendeter Begriff kann stillgelegt werden, ohne historische Zuordnungen zu zerstören.</li>
        </ul>

        <Alert severity="info" variant="outlined" sx={{ mt: 2 }}>
          Katalogwerte beantworten wiederkehrende Fragen wie „Welche Art?“, „Welcher Zustand?“ oder „Wo liegt
          das Objekt?“. Einmalige Besonderheiten des konkreten Stücks gehören dagegen in <strong>Beschreibung (Text Besucherseite)</strong>
          oder <strong>interne Anmerkung</strong>. Die Bezeichnung bleibt der lesbare Name des einzelnen Exponats.
        </Alert>

        <Typography variant="subtitle2" sx={{ mt: 2 }}>Fehlenden Katalogwert ergänzen: Schritt für Schritt</Typography>
        <ol>
          <li><strong>Zuerst prüfen:</strong> Die vorhandene Liste nach gleichbedeutenden, anders geschriebenen oder stillgelegten Werten durchsuchen. Nur einen wirklich neuen fachlichen Begriff anlegen.</li>
          <li><strong>Erfassung sichern:</strong> Das Exponat bei Bedarf als Entwurf speichern. Die Katalogverwaltung ist nur für Admins erreichbar; Erfasser wenden sich mit dem gewünschten Begriff und seiner fachlichen Einordnung an einen Admin.</li>
          <li><strong>Passenden Katalog wählen:</strong> Im Menü <strong>Kataloge</strong> beispielsweise <strong>Uniformarten</strong> auswählen und <strong>Neuer Eintrag</strong> öffnen.</li>
          <li><strong>Eindeutig eintragen:</strong> Für eine neue Bergmütze zum Beispiel Code <code>kb_bergmuetze</code>, Bezeichnung <em>Bergmütze</em> und eine passende Sortierung vergeben.</li>
          <li><strong>Überordnung festlegen:</strong> Als Detailtyp <strong>Kopfbedeckung</strong> wählen. Ohne diese Zuordnung würde der Wert in der falschen Fachmaske oder gar nicht angeboten.</li>
          <li><strong>Anlegen und zurückkehren:</strong> Nach dem Speichern die Erfassung fortsetzen und den neuen Wert auswählen. Katalogänderungen werden von der Anwendung unmittelbar neu geladen.</li>
        </ol>

        <Typography variant="subtitle2" sx={{ mt: 2 }}>Bestehende Werte richtig pflegen</Typography>
        <ul>
          <li><strong>Bearbeiten:</strong> für Rechtschreibung oder eine bessere Bezeichnung desselben Begriffs. Der stabile Code und alle Zuordnungen bleiben erhalten.</li>
          <li><strong>Stilllegen:</strong> wenn ein Wert künftig nicht mehr gewählt werden soll. Alte Exponate behalten ihn; bei Bedarf kann er reaktiviert werden.</li>
          <li><strong>Zusammenführen:</strong> wenn zwei Einträge tatsächlich dasselbe bedeuten. Alle Verweise werden auf den gewählten Zieleintrag übertragen und der Quelleintrag wird stillgelegt.</li>
        </ul>
        <Alert severity="warning" variant="outlined" sx={{ mt: 2 }}>
          Vor dem Zusammenführen fachlich prüfen, dass es echte Dubletten sind. Ähnliche Begriffe wie
          <em> Mütze</em> und <em>Tellerkappe</em> dürfen nicht allein wegen ihrer Ähnlichkeit vereinigt werden.
          Bei abhängigen Katalogen kann nur innerhalb derselben übergeordneten Gruppe zusammengeführt werden.
        </Alert>

        <Typography variant="body2" color="text.secondary" sx={{ mt: 2 }}>
          Grundregel: Fehlt ein wiederverwendbarer Auswahlwert, wird der Katalog erweitert. Freitext ist für
          individuelles Wissen gedacht, nicht als Ersatz für einen fehlenden Katalogeintrag. Die 18 Detailtypen
          selbst sind fest vorgegeben, weil sie die technische Fachmaske bestimmen; eine neue Objektart erfordert
          daher eine geplante Anwendungserweiterung und nicht nur einen neuen Katalogwert.
        </Typography>
      </Chapter>

      <Chapter title="4. Mehrfachauswahl: ein Objekt kann mehrere gültige Zuordnungen haben">
        <Typography variant="body2">
          Manche Angaben sind keine Entweder-oder-Entscheidung. Eine Dienstmütze kann beispielsweise für mehrere
          Verwendungsgruppen oder Dienstgrade gegolten haben; auch mehrere Epochen können zutreffen. Dann werden
          alle fachlich belegten Werte am selben Exponat ausgewählt.
        </Typography>
        <Stack direction="row" spacing={1} useFlexGap flexWrap="wrap" sx={{ my: 2 }}>
          <Chip label="Inspektor" color="primary" variant="outlined" />
          <Chip label="Revierinspektor" color="primary" variant="outlined" />
          <Chip label="1945–2005" color="secondary" variant="outlined" />
        </Stack>
        <ul>
          <li>Ein Klick fügt einen Wert hinzu; weitere Werte lassen sich direkt danach auswählen.</li>
          <li>Mit <strong>Esc</strong>, <strong>Tab</strong> oder einem Klick neben die Liste wird die Auswahl geschlossen.</li>
          <li>Ein ausgewählter Wert lässt sich wieder entfernen, ohne die übrigen Angaben zu verändern.</li>
          <li>Bei abhängigen Listen werden nur passende Werte angeboten: Die Verwendungsgruppe grenzt beispielsweise die angebotenen Dienstgrade ein.</li>
        </ul>
        <Typography variant="body2" color="text.secondary">
          Mehrfachauswahl verhindert doppelte Exponat-Datensätze und bewahrt trotzdem alle fachlichen Beziehungen.
          Wählen Sie nur belegte Werte; „könnte ebenfalls passen“ ist kein Grund für eine zusätzliche Auswahl.
        </Typography>
      </Chapter>

      <Chapter title="5. Warum jedes Exponat eine Bezeichnung braucht">
        <Typography variant="body2">
          Die Einordnung allein ergibt noch keinen gut lesbaren Namen. Viele Objekte könnten denselben Pfad
          <strong> Uniformierung → Kopfbedeckung → Mütze</strong> besitzen. Die <strong>Bezeichnung</strong> macht den
          einzelnen Datensatz für Menschen erkennbar und ist deshalb beim Abschluss verpflichtend.
        </Typography>
        <ul>
          <li>Sie erscheint in Trefferliste, Detailansicht, Druckblatt, CSV-Export und auf der Besucherseite.</li>
          <li>Sie wird von der Volltextsuche durchsucht und hilft, das richtige Objekt schnell wiederzufinden.</li>
          <li>Sie darf wichtige unterscheidende Merkmale enthalten, ohne alle Katalogwerte oder internen Notizen zu wiederholen.</li>
        </ul>
        <Paper variant="outlined" sx={{ p: 2, my: 2, bgcolor: 'action.hover' }}>
          <Typography variant="caption" color="text.secondary">Beispiel eines automatisch gebildeten Vorschlags</Typography>
          <Typography variant="h6">Mütze, Inspektor/Revierinspektor, 1945–2005</Typography>
        </Paper>
        <Typography variant="subtitle2">Einfach per Vorschlag einsetzen</Typography>
        <ol>
          <li>Zuerst Art, Dienstgrade, Epoche und weitere Fachdaten erfassen.</li>
          <li>Im Schritt Grunddaten zeigt die Anwendung unter <strong>Bezeichnung</strong> einen daraus gebildeten Vorschlag.</li>
          <li>Mit <strong>Vorschlag übernehmen</strong> wird er in das Feld kopiert.</li>
          <li>Den Text bei Bedarf ergänzen oder kürzen und anschließend speichern.</li>
        </ol>
        <Alert severity="info" variant="outlined">
          Der Vorschlag bleibt vollständig bearbeitbar. Er ist eine Arbeitshilfe und keine automatische
          Klassifizierung. Ändern sich später seine Quelldaten, wird die Bezeichnung nicht stillschweigend
          überschrieben; mit <strong>Vorschlag ersetzen</strong> kann sie bewusst neu aufgebaut werden.
        </Alert>
      </Chapter>

      <Chapter title="6. Die Dienstmütze in einem vollständigen Ablauf">
        <ol>
          <li><strong>Zuordnung:</strong> Uniformierung auswählen.</li>
          <li><strong>Detailtyp:</strong> Kopfbedeckung auswählen und den Entwurf anlegen.</li>
          <li><strong>Detaildaten:</strong> als Art Mütze wählen; belegte Verwendungsgruppen und Dienstgrade ergänzen.</li>
          <li><strong>Grunddaten:</strong> Epoche, Standort, Herkunft, Zustand und weitere gemeinsame Angaben erfassen.</li>
          <li><strong>Bezeichnung:</strong> den angezeigten Vorschlag übernehmen, prüfen und gegebenenfalls präzisieren.</li>
          <li><strong>Abschluss:</strong> speichern und die Vollständigkeitsprüfung durchführen.</li>
        </ol>
        <Typography variant="body2" color="text.secondary">
          Merksatz: <strong>Die Ebenen ordnen das Objekt ein, die Detaildaten beschreiben seine Objektart, die
          Grunddaten verwalten es im Bestand und die Bezeichnung macht es für Menschen auffindbar.</strong>
        </Typography>
      </Chapter>

      <Button component={RouterLink} to="/hilfe" startIcon={<ArrowBackIcon />} sx={{ alignSelf: 'flex-start' }}>
        Zurück zur normalen Hilfe
      </Button>
    </Stack>
  );
}
