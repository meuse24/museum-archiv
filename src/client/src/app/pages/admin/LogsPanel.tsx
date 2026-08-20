import ContentCopyRoundedIcon from '@mui/icons-material/ContentCopyRounded';
import ReceiptLongRoundedIcon from '@mui/icons-material/ReceiptLongRounded';
import {
  Alert,
  Button,
  Chip,
  CircularProgress,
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

function levelColor(level: LogEvent['level']): 'default' | 'info' | 'warning' | 'error' {
  if (level === 'critical' || level === 'error') return 'error';
  if (level === 'warning') return 'warning';
  if (level === 'info') return 'info';
  return 'default';
}

export function LogsPanel() {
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
                <TableHead><TableRow><TableCell>Zeitpunkt</TableCell><TableCell>Level</TableCell><TableCell>Ereignis</TableCell><TableCell>Route / Status</TableCell><TableCell>Request-ID</TableCell></TableRow></TableHead>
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
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </TableContainer>
          )}
        </Stack>
      )}
    </AdminSection>
  );
}
