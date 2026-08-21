import ContentCopyRoundedIcon from '@mui/icons-material/ContentCopyRounded';
import ReceiptLongRoundedIcon from '@mui/icons-material/ReceiptLongRounded';
import {
  Alert,
  Button,
  Chip,
  CircularProgress,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  IconButton,
  Stack,
  Table,
  TableBody,
  TableCell,
  TableContainer,
  TableHead,
  TableRow,
  Tooltip,
  Typography,
} from '@mui/material';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';

import { ladeBetriebsprotokoll, type LogEvent } from '../../api/wartung';
import { AdminSection } from './AdminSection';
import { formatiereBytes } from './wartungUtils';

const ereignisNamen: Record<string, string> = {
  auth_login: 'Anmeldung',
  auth_logout: 'Abmeldung',
  db_error: 'Datenbankfehler',
  internal_server_error: 'Interner Serverfehler',
  unhandled_exception: 'Unbehandelte Ausnahme',
  php_fatal_error: 'Schwerer PHP-Fehler',
  rate_limited: 'Anfragebegrenzung erreicht',
  wartung_abgebrochen: 'Wartung abgebrochen',
  wartung_ausgefuehrt: 'Wartung ausgeführt',
  full_backup_started: 'Vollsicherung gestartet',
  full_backup_completed: 'Vollsicherung abgeschlossen',
};

const fehlerHinweise: Record<string, { beschreibung: string; empfehlung: string }> = {
  internal_server_error: {
    beschreibung: 'Die angeforderte Aktion ist durch einen unerwarteten internen Fehler abgebrochen.',
    empfehlung: 'Aktion einmal wiederholen. Tritt der Fehler erneut auf, Zeitpunkt und Request-ID an die technische Betreuung weitergeben.',
  },
  unhandled_exception: {
    beschreibung: 'Im Backend ist eine nicht abgefangene Ausnahme aufgetreten.',
    empfehlung: 'Nicht mehrfach weiterarbeiten. Zeitpunkt, Route und Request-ID für die technische Diagnose weitergeben.',
  },
  php_fatal_error: {
    beschreibung: 'PHP musste die Verarbeitung wegen eines schweren Programmfehlers beenden.',
    empfehlung: 'Die betroffene Aktion nicht wiederholen, bis die technische Betreuung den Fehler geprüft hat.',
  },
  db_error: {
    beschreibung: 'Die Datenbank konnte die angeforderte Operation nicht erfolgreich abschließen.',
    empfehlung: 'Verbindung kurz abwarten und einmal erneut versuchen. Bei Wiederholung die Request-ID weitergeben.',
  },
  auth_mail_failed: {
    beschreibung: 'Eine Einladungs-, Bestätigungs- oder Passwort-E-Mail konnte nicht versendet werden.',
    empfehlung: 'E-Mail-Adresse prüfen und den Versand später erneut auslösen. Das bestehende Konto bleibt erhalten.',
  },
  backup_incomplete: {
    beschreibung: 'Die erzeugte Sicherung war unvollständig und wurde deshalb nicht ausgeliefert.',
    empfehlung: 'Keine ältere oder teilweise Datei als neue Sicherung behandeln. Request-ID an die technische Betreuung weitergeben.',
  },
  wartung_abgebrochen: {
    beschreibung: 'Der Wartungslauf konnte wegen eines nicht erreichbaren Speichers nicht abgeschlossen werden.',
    empfehlung: 'Erreichbarkeit des Speichers prüfen und den Wartungslauf anschließend erneut starten.',
  },
  rate_limited: {
    beschreibung: 'Zu viele Anfragen wurden innerhalb kurzer Zeit gestellt.',
    empfehlung: 'Kurz warten und die Aktion danach einmal erneut ausführen.',
  },
  csrf_missing_token: {
    beschreibung: 'Die Sicherheitsbestätigung der Sitzung fehlte bei einer schreibenden Aktion.',
    empfehlung: 'Seite neu laden und die Aktion erneut ausführen. Bei Wiederholung neu anmelden.',
  },
  csrf_invalid_token: {
    beschreibung: 'Die Sicherheitsbestätigung passte nicht zur aktuellen Sitzung.',
    empfehlung: 'Seite neu laden oder neu anmelden und die Aktion danach erneut ausführen.',
  },
};

function fehlerHinweis(event: LogEvent) {
  return fehlerHinweise[event.event] ?? {
    beschreibung: event.level === 'warning'
      ? 'Die Anwendung hat einen ungewöhnlichen oder abgewiesenen Vorgang erkannt.'
      : 'Die angeforderte Verarbeitung konnte nicht erfolgreich abgeschlossen werden.',
    empfehlung: 'Bei wiederholtem Auftreten Zeitpunkt, Ereignis und Request-ID an die technische Betreuung weitergeben.',
  };
}

function hatFehlerdetails(event: LogEvent): boolean {
  return event.level === 'warning' || event.level === 'error' || event.level === 'critical';
}

function levelColor(level: LogEvent['level']): 'default' | 'info' | 'warning' | 'error' {
  if (level === 'critical' || level === 'error') return 'error';
  if (level === 'warning') return 'warning';
  if (level === 'info') return 'info';
  return 'default';
}

export function LogsPanel({ headingLevel = 'h2' }: { headingLevel?: 'h1' | 'h2' }) {
  const [detailEvent, setDetailEvent] = useState<LogEvent | null>(null);
  const query = useQuery({
    queryKey: ['betriebsprotokoll'],
    queryFn: ladeBetriebsprotokoll,
    staleTime: 30_000,
  });
  const status = query.data?.logging;
  const statusFehler = status?.last_write_failed || (status?.enabled && (!status.readable || !status.writable));

  return (
    <AdminSection
      id="betriebsprotokoll"
      title="Betriebsprotokoll"
      description="Loggerstatus und die letzten bereinigten Ereignisse."
      icon={<ReceiptLongRoundedIcon />}
      headingLevel={headingLevel}
      action={<Button variant="outlined" size="small" disabled={query.isFetching} onClick={() => void query.refetch()}>Neu laden</Button>}
    >
      {query.isLoading && <Stack direction="row" spacing={1} alignItems="center"><CircularProgress size={18} /><Typography variant="body2">Protokoll wird geladen …</Typography></Stack>}
      {query.isError && <Alert severity="error">Das Betriebsprotokoll konnte nicht geladen werden. Der übrige Adminbereich bleibt verfügbar.</Alert>}
      {status && (
        <Stack spacing={2}>
          <Alert severity={!status.enabled ? 'info' : statusFehler ? 'error' : 'success'}>
            {!status.enabled
              ? 'Logging ist deaktiviert.'
              : statusFehler
                ? 'Logging ist konfiguriert, aber nicht vollständig funktionsfähig.'
                : 'Logging ist aktiv, lesbar und beschreibbar.'}
          </Alert>
          <Stack direction="row" spacing={1} flexWrap="wrap" useFlexGap>
            <Chip size="small" label={`Lesbar: ${status.readable ? 'ja' : 'nein'}`} />
            <Chip size="small" label={`Beschreibbar: ${status.writable ? 'ja' : 'nein'}`} />
            <Chip size="small" label={`Größe: ${formatiereBytes(status.size_bytes)}`} />
            <Chip size="small" label={`Aufbewahrung: ${status.retention_days} Tage`} />
            <Chip size="small" label={`Letzter Eintrag: ${status.last_event_at ? new Date(status.last_event_at).toLocaleString('de-AT') : 'keiner'}`} />
          </Stack>
          <Typography variant="caption" color="text.secondary">
            Tiefe Diagnose und Stacktraces sind aus Sicherheitsgründen nur per SSH verfügbar.
          </Typography>

          {query.data && query.data.events.length === 0 ? (
            <Alert severity="info">Keine protokollierten Ereignisse</Alert>
          ) : (
            <TableContainer>
              <Table size="small" aria-label="Letzte Betriebsereignisse">
                <TableHead><TableRow><TableCell>Zeitpunkt</TableCell><TableCell>Level</TableCell><TableCell>Ereignis</TableCell><TableCell>Route / Status</TableCell><TableCell>Request-ID</TableCell><TableCell>Aktion</TableCell></TableRow></TableHead>
                <TableBody>
                  {query.data?.events.map((event) => (
                    <TableRow key={`${event.ts}-${event.request_id}-${event.event}`}>
                      <TableCell>{new Date(event.ts).toLocaleString('de-AT')}</TableCell>
                      <TableCell><Chip size="small" color={levelColor(event.level)} label={event.level} /></TableCell>
                      <TableCell>{ereignisNamen[event.event] ?? event.event.replaceAll('_', ' ')}</TableCell>
                      <TableCell>{[event.method, event.route, event.status].filter((part) => part !== undefined).join(' · ') || '—'}</TableCell>
                      <TableCell>
                        <Stack direction="row" spacing={0.5} alignItems="center">
                          <Typography component="code" variant="caption">{event.request_id.slice(0, 12)}</Typography>
                          <Tooltip title="Request-ID kopieren"><IconButton size="small" aria-label="Request-ID kopieren" onClick={() => void navigator.clipboard.writeText(event.request_id)}><ContentCopyRoundedIcon fontSize="inherit" /></IconButton></Tooltip>
                        </Stack>
                      </TableCell>
                      <TableCell>
                        {hatFehlerdetails(event) && <Button size="small" onClick={() => setDetailEvent(event)}>Details</Button>}
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </TableContainer>
          )}
        </Stack>
      )}
      <Dialog open={detailEvent !== null} onClose={() => setDetailEvent(null)} maxWidth="sm" fullWidth>
        <DialogTitle>Fehlerdetails</DialogTitle>
        {detailEvent && (
          <DialogContent>
            <Stack spacing={2}>
              <Alert severity={levelColor(detailEvent.level) === 'error' ? 'error' : 'warning'}>
                {ereignisNamen[detailEvent.event] ?? detailEvent.event.replaceAll('_', ' ')}
              </Alert>
              <div>
                <Typography variant="subtitle2">Was ist passiert?</Typography>
                <Typography variant="body2">{fehlerHinweis(detailEvent).beschreibung}</Typography>
              </div>
              <div>
                <Typography variant="subtitle2">Was ist zu tun?</Typography>
                <Typography variant="body2">{fehlerHinweis(detailEvent).empfehlung}</Typography>
              </div>
              <Stack spacing={0.5}>
                <Typography variant="body2"><strong>Zeitpunkt:</strong> {new Date(detailEvent.ts).toLocaleString('de-AT')}</Typography>
                <Typography variant="body2"><strong>Route / Status:</strong> {[detailEvent.method, detailEvent.route, detailEvent.status].filter((part) => part !== undefined).join(' · ') || 'nicht verfügbar'}</Typography>
                <Typography variant="body2" sx={{ overflowWrap: 'anywhere' }}><strong>Request-ID:</strong> <code>{detailEvent.request_id}</code></Typography>
              </Stack>
              <Alert severity="info">Technische Rohmeldungen, Dateipfade, SQL-Texte und Stacktraces bleiben ausschließlich per SSH verfügbar.</Alert>
            </Stack>
          </DialogContent>
        )}
        <DialogActions>
          {detailEvent && <Button startIcon={<ContentCopyRoundedIcon />} onClick={() => void navigator.clipboard.writeText(detailEvent.request_id)}>Request-ID kopieren</Button>}
          <Button variant="contained" onClick={() => setDetailEvent(null)}>Schließen</Button>
        </DialogActions>
      </Dialog>
    </AdminSection>
  );
}
