import {
  Alert, Box, Button, Chip, Dialog, DialogActions, DialogContent, DialogTitle, Divider,
  LinearProgress, MenuItem, Stack, TextField, Typography,
} from '@mui/material';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { z } from 'zod';

import { ApiError, apiFetch, TIMEOUT_UPLOAD } from '../../../lib/api';
import { formatiereBytes } from './wartungUtils';

const betriebsarten = {
  development: 'Lokal',
  staging: 'Live-Testbetrieb',
  production: 'Echtbetrieb',
} as const;

const gruende: Record<string, string> = {
  echtbetrieb: 'Im Echtbetrieb sind Reset, Demo-Daten und JSON-Import gesperrt. Datensicherung und Wartung bleiben verfügbar.',
  freigabe: 'Die Freigabe für Reset und verpflichtende Sicherung fehlt im Serverprofil.',
  docker: 'Das lokale Profil erfordert die Docker-Entwicklungsumgebung.',
  sicherungsordner: 'Für die Vollsicherung fehlt ein sicherer, beschreibbarer Ordner außerhalb des Webverzeichnisses.',
  deaktiviert: 'Die Systeminitialisierung wurde in der Umgebung deaktiviert.',
  grunddaten: 'Die Grunddaten für die Initialisierung fehlen auf diesem System.',
};

const profilSchema = z.object({
  speicher: z.enum(['local', 'remote']),
  umgebung: z.enum(['development', 'staging', 'production']),
  aktiv: z.boolean(), demo: z.boolean(), sperrgrund: z.string().nullable(),
});

function profilText(profil: z.infer<typeof profilSchema>) {
  if (profil.umgebung === 'production') return gruende.echtbetrieb;
  if (!profil.aktiv) return gruende[profil.sperrgrund ?? ''] ?? 'Die Systeminitialisierung ist gesperrt.';
  return profil.demo
    ? 'Leeres Archiv, Demo-Archiv, JSON-Import und Werkseinstellungen sind freigegeben.'
    : 'Leeres Archiv und Werkseinstellungen sind freigegeben. Demo-Daten und JSON-Import sind gesperrt.';
}

const vorschauSchema = z.discriminatedUnion('aktiv', [
  profilSchema.extend({ aktiv: z.literal(false) }),
  profilSchema.extend({
    aktiv: z.literal(true), token: z.string(), umgebung: z.enum(['development', 'staging']),
    bestand: z.object({
      exponate: z.number(), geloescht: z.number(), beilagen: z.number(), bewertungen: z.number(),
      historie: z.number(), konten: z.number(), kataloge: z.number(), tokens: z.number(),
    }),
    sicherungen: z.object({ anzahl: z.number(), bytes: z.number() }),
  }),
]);
const ergebnisSchema = z.object({ backup: z.string(), exponate: z.number(), offen: z.number() });

const varianten = {
  leer: 'Leeres Archiv',
  demo: 'Demo-Archiv',
  json: 'Individuelle Initialisierung aus JSON',
  werk: 'Werkseinstellungen',
};
type Modus = keyof typeof varianten;
const beispiel = JSON.stringify([{
  bezeichnung: 'Streifenwagenmodell 1975', detailtyp: 'dt_fahrzeug', modell: 'Modell 1:43',
  standort: 'st_bregenz', epoche: 'ep_1945_2005', zustand: 'zu_2', herkunft: 'hk_schenkung',
  beschreibung: 'Modell für die Verkehrserziehung', anmerkung: 'Demo',
  betrag_eur: 125, bewertungsjahr: 2025, versichert: true,
}], null, 2);

function fehlertext(error: unknown) {
  if (error instanceof ApiError) {
    const info = z.object({ hinweis: z.string() }).safeParse(error.payload);
    if (info.success) return info.data.hinweis;
    if (error.status === 409) return 'Die Vorschau ist abgelaufen. Bitte erneut prüfen.';
    if (error.status === 403) return 'Keine Berechtigung oder Sitzung abgelaufen. Bitte neu anmelden.';
  }
  return 'Das Ergebnis ist unklar. Bitte vor einem neuen Versuch den Bestand und das Sicherungsverzeichnis prüfen.';
}

export function Systeminitialisierung({ gesperrt, nachReset }: { gesperrt: boolean; nachReset: () => void }) {
  const client = useQueryClient();
  const status = useQuery({
    queryKey: ['systemprofil'],
    queryFn: () => apiFetch('/admin/systemprofil', { schema: profilSchema, timeoutMs: 15000 }),
    staleTime: 0,
    retry: false,
  });
  const profil = status.isError ? undefined : status.data;
  const erlaubt = profil?.aktiv && profil.umgebung !== 'production';
  const [offen, setOffen] = useState(false);
  const [modus, setModus] = useState<Modus>('leer');
  const [wort, setWort] = useState('');
  const [daten, setDaten] = useState<unknown[]>([]);
  const [dateifehler, setDateifehler] = useState('');
  const [liest, setLiest] = useState(false);
  const preview = useMutation({
    mutationFn: () => apiFetch('/admin/systeminitialisierung', { schema: vorschauSchema, timeoutMs: 30000 }),
    retry: false,
  });
  const reset = useMutation({
    retry: false,
    mutationFn: (token: string) => apiFetch('/admin/systeminitialisierung-ausfuehren', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ modus, token, bestaetigung: wort, daten: modus === 'json' ? daten : undefined }),
      schema: ergebnisSchema, timeoutMs: TIMEOUT_UPLOAD,
    }),
    onSuccess: async () => {
      setOffen(false);
      setWort('');
      setDaten([]);
      nachReset();
      client.removeQueries({ type: 'inactive' });
      await client.invalidateQueries();
    },
  });
  const passt = erlaubt && preview.data?.aktiv && preview.data.umgebung === profil.umgebung
    && preview.data.demo === profil.demo && preview.data.speicher === profil.speicher;
  const info = passt && preview.data?.aktiv ? preview.data.bestand : null;
  const sicherungen = passt && preview.data?.aktiv ? preview.data.sicherungen : null;
  const bereit = !!info && wort === 'RESET' && !gesperrt && !liest && !reset.isPending && !reset.isError
    && !preview.isPending && (modus !== 'json' || daten.length > 0);

  function pruefen() {
    setWort('');
    reset.reset();
    preview.mutate();
  }

  async function dateiLesen(file?: File) {
    setWort('');
    setDaten([]);
    setDateifehler('');
    if (!file) return;
    setLiest(true);
    try {
      if (file.size > 1024 * 1024) throw new Error();
      const liste: unknown = JSON.parse(await file.text());
      if (!Array.isArray(liste) || !liste.length || liste.length > 500) throw new Error();
      setDaten(liste);
    } catch {
      setDateifehler('Bitte eine gültige JSON-Liste mit 1 bis 500 Exponaten und maximal 1 MB wählen.');
    } finally {
      setLiest(false);
    }
  }

  return (
    <Stack spacing={2} sx={{ mt: 3 }}>
      <Divider />
      <Stack direction={{ xs: 'column', sm: 'row' }} gap={2} justifyContent="space-between" alignItems={{ sm: 'center' }}>
        <Box>
          <Stack direction="row" alignItems="center" gap={1} flexWrap="wrap" sx={{ mb: 0.75 }}>
            <Typography variant="h6" component="h2">Systeminitialisierung</Typography>
            {profil && <Chip size="small" variant="outlined" label={betriebsarten[profil.umgebung]}
              color={profil.umgebung === 'staging' ? 'warning' : profil.umgebung === 'production' ? 'success' : 'primary'} />}
          </Stack>
          {status.isPending && <LinearProgress aria-label="Betriebsart wird geprüft" />}
          {status.isError && <Alert severity="error" action={<Button onClick={() => void status.refetch()}>Erneut prüfen</Button>}>
            Betriebsart konnte nicht ermittelt werden. Die Initialisierung bleibt gesperrt.
          </Alert>}
          {profil && <Typography variant="body2" color="text.secondary">{profilText(profil)}</Typography>}
        </Box>
        {erlaubt && <Button variant="outlined" color="warning" disabled={gesperrt || reset.isPending} sx={{ flexShrink: 0 }}
          onClick={() => {
            setModus('leer'); setDaten([]); setDateifehler(''); setOffen(true); pruefen();
          }}>Initialisierung prüfen</Button>}
      </Stack>
      <Box component="details">
        <Typography component="summary" variant="body2" color="primary" sx={{ cursor: 'pointer' }}>Betriebsarten vergleichen</Typography>
        <Stack spacing={0.75} sx={{ mt: 1 }}>
          <Typography variant="body2"><strong>Lokal</strong> · Für Entwicklung und Tests in Docker.</Typography>
          <Typography variant="body2"><strong>Live-Testbetrieb</strong> · Reset und Beispieldaten brauchen eine ausdrückliche Freigabe auf dem Server.</Typography>
          <Typography variant="body2"><strong>Echtbetrieb</strong> · Die Sammlung ist gegen Initialisierung gesperrt.</Typography>
          <Typography variant="body2">Datensicherung, Wartung und Datenbankmigrationen sind in allen drei Betriebsarten möglich.</Typography>
          <Typography variant="caption" color="text.secondary">
            Die Installation legt die Betriebsart über config/system.profile.php fest. Jede Initialisierung erfordert eine geprüfte Vollsicherung.
          </Typography>
        </Stack>
      </Box>
      {reset.data && (
        <Alert severity={reset.data.offen ? 'warning' : 'success'} sx={{ overflowWrap: 'anywhere' }}>
          {varianten[modus]} abgeschlossen. Neuer Bestand mit {reset.data.exponate} {reset.data.exponate === 1 ? 'Exponat' : 'Exponaten'}.
          <br />Im Sicherungsverzeichnis unter <strong>systeminitialisierung/{reset.data.backup}</strong>
          {reset.data.offen > 0 && <div>Bitte {reset.data.offen} verbliebene Dateien über die Wartung prüfen.</div>}
        </Alert>
      )}
      <Dialog open={offen} fullWidth maxWidth="sm" aria-labelledby="init-titel"
        onClose={() => { if (!reset.isPending && !liest) setOffen(false); }}>
        <DialogTitle id="init-titel">Systeminitialisierung</DialogTitle>
        <DialogContent dividers>
          <Stack spacing={2}>
            {preview.isPending && <LinearProgress aria-label="Bestand wird ermittelt" />}
            {preview.isError && <Alert severity="error">Vorschau konnte nicht geladen werden.</Alert>}
            {preview.data && !passt && <Alert severity="warning">
              Die Freigabe hat sich geändert. Bitte den Dialog schließen und die Wartungsseite neu laden.
            </Alert>}
            {info && (
              <>
                {profil?.umgebung === 'staging'
                  ? <Alert severity="warning"><strong>Live-Testbetrieb</strong> · Diese Änderung betrifft den Datenbestand auf dem Server.</Alert>
                  : <Typography variant="subtitle2">Lokal · Docker</Typography>}
                {profil?.speicher === 'remote' && <Alert severity="info">
                  Die Vollsicherung lädt die zugehörigen Beilagen aus WebDAV. Gesicherte Dateien werden nach erfolgreichem Reset aus WebDAV entfernt.
                </Alert>}
                <TextField select label="Variante" value={modus} disabled={reset.isPending || liest}
                  onChange={(e) => {
                    setModus(e.target.value as Modus); setWort(''); setDaten([]); setDateifehler('');
                  }}>
                  {Object.entries(varianten).filter(([id]) => id === 'leer' || id === 'werk' || (preview.data?.aktiv && preview.data.demo)).map(([id, name]) => <MenuItem key={id} value={id}>{name}</MenuItem>)}
                </TextField>
                <Alert severity={modus === 'werk' ? 'error' : 'warning'}>
                  Endgültig entfernt werden {info.exponate} Exponate (davon {info.geloescht} bereits gelöscht),
                  {' '}{info.beilagen} Beilagen, {info.bewertungen} Bewertungen und {info.historie} Historieneinträge.
                  Die Objektnummern beginnen wieder bei 1.
                  <br />
                  {modus === 'werk'
                    ? `Auch ${info.konten} weitere Konten und ${info.tokens} Anmeldetoken werden gelöscht. ${info.kataloge} Katalog- und Referenzeinträge werden durch die Grunddaten ersetzt. Nur dein Konto bleibt erhalten.`
                    : modus === 'demo'
                      ? `${info.kataloge} Katalog- und Referenzeinträge werden durch die Grunddaten ersetzt. Benutzerkonten bleiben erhalten.`
                      : 'Benutzerkonten und Kataloge bleiben erhalten.'}
                </Alert>
                {modus === 'demo' && <Typography variant="body2">
                  100 fiktive Exponate aus acht Zuordnungen mit 140 Bewertungen, je einem Titelbild und einem PDF-Übergabeprotokoll.
                  Zehn Exponate bleiben als Entwurf offen.
                </Typography>}
                {modus === 'json' && (
                  <Stack spacing={1}>
                    <Typography variant="body2">JSON-Liste mit 1 bis 500 Entwürfen. Nur die Bezeichnung ist Pflicht. Verwende für Katalogwerte die aktiven Codes.</Typography>
                    <Box><Button component="a" download="archiv-beispiel.json"
                      href={`data:application/json;charset=utf-8,${encodeURIComponent(beispiel)}`}>Beispieldatei herunterladen</Button></Box>
                    <input type="file" aria-label="JSON-Datei" accept=".json,application/json" disabled={reset.isPending || liest}
                      onChange={(e) => void dateiLesen(e.target.files?.[0])} />
                    {dateifehler && <Alert severity="error">{dateifehler}</Alert>}
                    {daten.length > 0 && <Typography variant="body2">{daten.length} {daten.length === 1 ? 'Eintrag' : 'Einträge'} ausgewählt</Typography>}
                  </Stack>
                )}
                <Typography variant="body2">
                  Schließe andere Archivfenster. Eine Wiederherstellung aus dem ZIP im Sicherungsordner
                  {' '}<strong>systeminitialisierung</strong> ist nur manuell möglich.
                </Typography>
                {sicherungen && sicherungen.anzahl > 0 && <Alert severity="info">
                  Dort liegen bereits {sicherungen.anzahl} {sicherungen.anzahl === 1 ? 'Sicherung' : 'Sicherungen'}
                  {' '}({formatiereBytes(sicherungen.bytes)}) mit Benutzer- und Sammlungsdaten. Nicht mehr benötigte
                  Sicherungen bitte von Hand löschen oder geschützt archivieren.
                </Alert>}
                <TextField label="Zur Bestätigung RESET eingeben" value={wort} autoComplete="off"
                  disabled={reset.isPending || reset.isError || liest} onChange={(e) => setWort(e.target.value)} />
                {reset.isPending && <><LinearProgress /><Typography variant="body2">Sicherung und Initialisierung laufen. Fenster geöffnet lassen.</Typography></>}
                {reset.isError && <Alert severity="error">{fehlertext(reset.error)}</Alert>}
              </>
            )}
          </Stack>
        </DialogContent>
        <DialogActions sx={{ flexWrap: 'wrap' }}>
          <Button autoFocus disabled={reset.isPending || liest} onClick={() => setOffen(false)}>Abbrechen</Button>
          {(preview.isError || reset.isError) && <Button onClick={pruefen}>Erneut prüfen</Button>}
          {info && !reset.isError && <Button color="error" variant="contained" disabled={!bereit}
            onClick={() => { if (bereit && preview.data?.aktiv) reset.mutate(preview.data.token); }}>
            Archiv neu initialisieren
          </Button>}
        </DialogActions>
      </Dialog>
    </Stack>
  );
}
