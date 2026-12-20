import BuildCircleRoundedIcon from '@mui/icons-material/BuildCircleRounded';
import {
  Alert,
  Box,
  Button,
  Chip,
  CircularProgress,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  Divider,
  LinearProgress,
  Stack,
  Typography,
} from '@mui/material';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { Link } from 'react-router-dom';

import {
  fuehreWartungAus,
  ladeSpeicherHealth,
  ladeSpeicherstatus,
  ladeWartungsbericht,
  type WartungsLauf,
} from '../../api/wartung';
import { checkLabel } from '../reportUtils';
import { Systeminitialisierung } from './Systeminitialisierung';
import { AdminSection } from './AdminSection';
import { befundText, bewerteWartung, formatiereBytes, wartungsFehlerText } from './wartungUtils';

/**
 * Zeigt den Befund des Wartungslaufs und fuehrt ihn auf Wunsch aus.
 *
 * Das Aufraeumen war frueher der Kommandozeile vorbehalten. Ohne Cronjob und
 * ohne SSH gibt es beim Provider aber niemanden, der es anstiesse - geloeschte
 * Beilagen blieben dann fuer immer im Cloudspeicher liegen.
 */
export function WartungsPanel({ headingLevel = 'h2' }: { headingLevel?: 'h1' | 'h2' }) {
  const queryClient = useQueryClient();
  const [frageOffen, setFrageOffen] = useState(false);
  const [ergebnis, setErgebnis] = useState<WartungsLauf | null>(null);

  const { data, isLoading, isError, error, refetch, isFetching } = useQuery({
    queryKey: ['wartung'],
    queryFn: ladeWartungsbericht,
    staleTime: 60_000,
  });
  const speicher = useQuery({ queryKey: ['speicher'], queryFn: ladeSpeicherstatus, staleTime: 60_000 });
  const health = useQuery({ queryKey: ['speicher-health'], queryFn: ladeSpeicherHealth, staleTime: 60_000 });

  const aufraeumen = useMutation({
    mutationFn: () => fuehreWartungAus(data?.beilagen.pruefung?.quarantaene.loesch_token ?? null),
    onSuccess: (lauf) => {
      setErgebnis(lauf);
      setFrageOffen(false);
      void queryClient.invalidateQueries({ queryKey: ['wartung'] });
      void queryClient.invalidateQueries({ queryKey: ['speicher'] });
    },
  });

  const offeneBefunde = data?.beilagen.fehler ? 0 : (data?.beilagen.befunde ?? 0);
  // Der Knopf haengt nicht daran, dass die Anzeige fertig wurde. Gerade wenn
  // die Pruefung ihr Budget ausschoepft oder der Speicher zwischendurch nicht
  // antwortet, gibt es am ehesten etwas aufzuraeumen - waere er dann
  // ausgeblendet, koennte niemand mehr eingreifen.
  const quarantaene = data?.beilagen.pruefung?.quarantaene;
  const kannAufraeumen = Boolean(data) && (offeneBefunde > 0 || (quarantaene?.abgelaufen ?? 0) > 0 || Boolean(data?.beilagen.abgebrochen) || Boolean(data?.beilagen.fehler));

  return (
    <AdminSection
      id="wartung"
      title="Wartung"
      description="Datenqualität, Speicher und Erreichbarkeit kontrollieren."
      icon={<BuildCircleRoundedIcon />}
      headingLevel={headingLevel}
      action={(
        <Button
          variant="outlined"
          size="small"
          onClick={() => {
            void queryClient.invalidateQueries({ queryKey: ['systemprofil'] });
            void refetch();
            void speicher.refetch();
            void health.refetch();
          }}
          disabled={isFetching || speicher.isFetching || health.isFetching}
        >
          Neu prüfen
        </Button>
      )}
    >

      {isLoading && (
        <Stack direction="row" spacing={1} alignItems="center">
          <CircularProgress size={18} />
          <Typography variant="body2">Pruefe...</Typography>
        </Stack>
      )}

      {isError && (
        <Alert severity="error">
          {error instanceof Error ? error.message : 'Der Wartungsbericht konnte nicht geladen werden'}
        </Alert>
      )}

      {data && (
        <Stack spacing={1.5}>
          <Alert severity={bewerteWartung(data).severity}>{bewerteWartung(data).text}</Alert>

          <Box>
            <Typography variant="body2" color="text.secondary" sx={{ mb: 0.5 }}>
              Beilagenspeicher
            </Typography>
            {speicher.isLoading && <LinearProgress />}
            {speicher.isError && <Alert severity="error">Die Speicherbelegung konnte nicht geladen werden.</Alert>}
            {speicher.data && (
              <Stack spacing={0.5}>
                <Typography variant="body1">
                  {formatiereBytes(speicher.data.used_bytes)} von {formatiereBytes(speicher.data.capacity_bytes)} belegt
                </Typography>
                <LinearProgress
                  variant="determinate"
                  value={Math.min(100, speicher.data.usage_ratio * 100)}
                  color={speicher.data.warning ? 'warning' : 'primary'}
                />
                <Typography variant="caption" color="text.secondary">
                  {speicher.data.source === 'webdav_quota'
                    ? 'Direkte Quota-Angabe des WebDAV-Speichers.'
                    : 'Geschaetzt aus den in der Datenbank erfassten Dateigroessen.'}
                </Typography>
                {speicher.data.warning && <Alert severity="warning">Der Beilagenspeicher ist zu mindestens 80 % belegt.</Alert>}
              </Stack>
            )}
            {health.data && (
              <Alert severity={health.data.ok ? 'success' : 'error'} sx={{ mt: 1 }}>
                {health.data.mode === 'local'
                  ? 'Lokale Ablage ist aktiv.'
                  : health.data.ok
                    ? `WebDAV ist erreichbar${health.data.duration_ms === undefined ? '.' : ` (${health.data.duration_ms} ms).`}`
                    : `WebDAV ist nicht erreichbar${health.data.status ? ` (Status ${health.data.status})` : ''}.`}
              </Alert>
            )}
            {health.isError && <Alert severity="error" sx={{ mt: 1 }}>Der Speicher-Healthcheck ist fehlgeschlagen.</Alert>}
          </Box>

          <Box>
            <Typography variant="body2" color="text.secondary">
              Abgeschlossene Datensaetze mit Luecken
            </Typography>
            <Stack direction="row" spacing={1} alignItems="center">
              <Typography variant="body1">{data.unvollstaendig.datensaetze}</Typography>
              {data.unvollstaendig.datensaetze > 0 && (
                <Button size="small" component={Link} to="/berichte/pruefungen">
                  In den Prueflisten ansehen
                </Button>
              )}
            </Stack>
            <Typography variant="caption" color="text.secondary">
              Als abgeschlossen markiert, aber es fehlen Pflichtangaben. Entwuerfe sind hier nicht
              mitgezaehlt.
            </Typography>
          </Box>

          {data.beilagen.pruefung && (
            <Box>
              <Typography variant="body2" color="text.secondary">
                Beilagenpruefung
              </Typography>
              <Typography variant="caption" color="text.secondary">
                {data.beilagen.pruefung.metadaten_geprueft} Dateien per Groesse und{' '}
                {data.beilagen.pruefung.pruefsummen_geprueft} per SHA-256 geprueft.
              </Typography>
            </Box>
          )}

          {quarantaene && (quarantaene.dateien > 0 || !quarantaene.vollstaendig) && (
            <Box>
              <Typography variant="body2" color="text.secondary">Quarantaene</Typography>
              <Typography variant="caption" color="text.secondary">
                {quarantaene.dateien} Dateien ({formatiereBytes(quarantaene.bytes)}), davon {quarantaene.abgelaufen}{' '}
                nach {quarantaene.aufbewahrung_tage} Tagen zur Loeschung freigegeben
                {quarantaene.abgelaufen > 0 ? ` (${formatiereBytes(quarantaene.abgelaufene_bytes)})` : ''}.
                {!quarantaene.vollstaendig && ' Die Bestandsaufnahme wird beim naechsten Lauf fortgesetzt.'}
              </Typography>
            </Box>
          )}

          {data.konsistenz.befunde > 0 && (
            <>
              <Divider />
              <Box>
                <Typography variant="body2" color="text.secondary" sx={{ mb: 0.5 }}>
                  Widersprueche in den Daten
                </Typography>
                <Stack spacing={0.5}>
                  {data.konsistenz.items.map((item) => (
                    <Stack
                      key={`${item.exponat_id}-${item.pruefung}`}
                      direction="row"
                      spacing={1}
                      alignItems="baseline"
                      flexWrap="wrap"
                      useFlexGap
                    >
                      <Button
                        size="small"
                        component={Link}
                        to={`/exponate/${item.exponat_id}`}
                        sx={{ minWidth: 0, p: 0 }}
                      >
                        {item.objektnummer ?? `#${item.exponat_id}`}
                      </Button>
                      <Typography variant="body2">{checkLabel(item.pruefung)}</Typography>
                      <Typography variant="caption" color="text.secondary">
                        {item.befund}
                      </Typography>
                    </Stack>
                  ))}
                </Stack>
                {data.konsistenz.abgeschnitten && (
                  <Typography variant="caption" color="text.secondary">
                    Nur die ersten {data.konsistenz.items.length} von {data.konsistenz.befunde} sind
                    aufgelistet.
                  </Typography>
                )}
              </Box>
            </>
          )}

          {kannAufraeumen && (
            <>
              <Divider />
              <Box>
                <Typography variant="body2" color="text.secondary" sx={{ mb: 0.5 }}>
                  Beilagen
                </Typography>
                <Stack direction="row" spacing={1} flexWrap="wrap" useFlexGap sx={{ mb: 1 }}>
                  {Object.entries(data.beilagen.nach_typ ?? {}).map(([typ, anzahl]) => (
                    <Chip key={typ} size="small" label={`${befundText(typ)}: ${anzahl}`} />
                  ))}
                </Stack>
                {data.beilagen.abgebrochen && (
                  <Typography variant="body2" color="warning.main" sx={{ mb: 1 }}>
                    Die Pruefung war nicht zu Ende - es kann mehr geben als hier steht.
                  </Typography>
                )}
                <Button
                  size="small"
                  variant="outlined"
                  onClick={() => setFrageOffen(true)}
                  disabled={aufraeumen.isPending}
                >
                  {aufraeumen.isPending ? 'Raeume auf...' : 'Aufraeumen ausfuehren'}
                </Button>
                <Typography variant="caption" color="text.secondary" display="block" sx={{ mt: 0.5 }}>
                  Entfernt abgelaufene Beilagen und uebriggebliebene Zwischendateien aus dem
                  Speicher. Ohne diesen Lauf wird dort nie Platz frei.
                </Typography>
              </Box>
            </>
          )}

          {aufraeumen.isError && (
            <Alert severity="error" onClose={() => aufraeumen.reset()}>
              {wartungsFehlerText(aufraeumen.error)}
            </Alert>
          )}

          {ergebnis && (
            <Alert
              severity={ergebnis.abgebrochen ? 'warning' : 'success'}
              onClose={() => setErgebnis(null)}
            >
              {ergebnis.befunde === 0
                ? 'Es gab nichts aufzuraeumen.'
                : `${ergebnis.befunde} ${ergebnis.befunde === 1 ? 'Befund' : 'Befunde'} bearbeitet.`}
              {ergebnis.abgebrochen &&
                ' Die Zeit hat nicht fuer alles gereicht - bitte noch einmal ausfuehren.'}
              {ergebnis.items.some((item) => item.typ === 'quarantaene_abgelaufen' && item.aktion === 'bestaetigen') &&
                ' Der Quarantaenebestand hat sich geaendert; bitte neu pruefen und erneut bestaetigen.'}
            </Alert>
          )}

          <Typography variant="caption" color="text.secondary">
            Stand: {new Date(data.geprueft_am).toLocaleString('de-AT')}
          </Typography>
        </Stack>
      )}

      <Systeminitialisierung gesperrt={aufraeumen.isPending} nachReset={() => setErgebnis(null)} />

      <Dialog open={frageOffen} onClose={() => setFrageOffen(false)} maxWidth="xs" fullWidth>
        <DialogTitle>Aufraeumen ausfuehren?</DialogTitle>
        <DialogContent>
          <Typography variant="body2">Der Lauf fuehrt diese Arbeiten aus:</Typography>
          <Typography variant="body2" component="ul" sx={{ pl: 2.5, my: 1 }}>
            <li>Beilagen, die laenger als 30 Tage geloescht sind, endgueltig entfernen</li>
            <li>Zwischendateien abgebrochener Uploads entfernen</li>
            <li>Dateien ohne Eintrag zuordnen oder in die Quarantaene verschieben</li>
            <li>Zuvor angezeigte Quarantaenedateien nach Ablauf der Aufbewahrungsfrist entfernen</li>
            <li>Eintraege ohne Datei als fehlend markieren</li>
          </Typography>
          <Typography variant="body2" color="warning.main">
            Geloeschte Dateien lassen sich nicht zurueckholen.
          </Typography>
        </DialogContent>
        <DialogActions>
          <Button onClick={() => setFrageOffen(false)} autoFocus>
            Abbrechen
          </Button>
          <Button
            onClick={() => aufraeumen.mutate()}
            color="warning"
            variant="contained"
            disabled={aufraeumen.isPending}
          >
            {aufraeumen.isPending ? 'Raeume auf...' : 'Ausfuehren'}
          </Button>
        </DialogActions>
      </Dialog>
    </AdminSection>
  );
}
