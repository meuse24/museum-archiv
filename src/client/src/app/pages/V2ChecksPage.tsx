import {
  Alert,
  Box,
  Chip,
  CircularProgress,
  Stack,
  Table,
  TableBody,
  TableCell,
  TableContainer,
  TableHead,
  TableRow,
  Tab,
  Tabs,
  Typography,
} from '@mui/material';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { Link } from 'react-router-dom';

import { getConsistencyReport, getIncompleteReport } from '../api/reports';
import { checkLabel } from './reportUtils';

function IncompleteTable() {
  const query = useQuery({ queryKey: ['v2-report', 'unvollstaendig'], queryFn: getIncompleteReport });
  const items = query.data?.items ?? [];

  if (query.isLoading) return <CircularProgress />;
  if (query.isError) return <Alert severity="error">Die Prüfliste konnte nicht geladen werden.</Alert>;
  if (items.length === 0) {
    return <Alert severity="success">Alle abgeschlossenen Exponate sind vollständig.</Alert>;
  }

  return (
    <Stack spacing={2}>
      <Typography variant="body2" color="text.secondary">
        {query.data?.totalItems ?? items.length} abgeschlossene Exponate haben Lücken. Entwürfe erscheinen hier
        bewusst nicht — sie dürfen unvollständig sein.
      </Typography>
      {query.data?.abgeschnitten && (
        <Alert severity="info">
          Angezeigt werden die ersten {items.length} von {query.data.totalItems} Datensätzen.
        </Alert>
      )}
      <TableContainer sx={{ overflowX: 'auto' }}>
        <Table size="small">
          <TableHead>
            <TableRow>
              <TableCell>Objektnummer</TableCell>
              <TableCell>Bezeichnung</TableCell>
              <TableCell>Detailtyp</TableCell>
              <TableCell>Fehlt</TableCell>
              <TableCell>Empfohlen</TableCell>
            </TableRow>
          </TableHead>
          <TableBody>
            {items.map((row) => (
              <TableRow key={row.id}>
                <TableCell>
                  <Link to={`/exponate/${row.id}`}>{row.objektnummer}</Link>
                </TableCell>
                <TableCell>{row.bezeichnung ?? '—'}</TableCell>
                <TableCell>{row.detailtyp}</TableCell>
                <TableCell>
                  <Stack direction="row" spacing={0.5} flexWrap="wrap" useFlexGap>
                    {row.fehlende_felder.length === 0
                      ? '—'
                      : row.fehlende_felder.map((field) => (
                        <Chip key={field} size="small" color="error" label={field} />
                      ))}
                  </Stack>
                </TableCell>
                <TableCell>
                  <Stack direction="row" spacing={0.5} flexWrap="wrap" useFlexGap>
                    {row.hinweise.length === 0
                      ? '—'
                      : row.hinweise.map((hint) => <Chip key={hint} size="small" label={hint} />)}
                  </Stack>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </TableContainer>
    </Stack>
  );
}

function ConsistencyTable() {
  const query = useQuery({ queryKey: ['v2-report', 'konsistenz'], queryFn: getConsistencyReport });
  const items = query.data?.items ?? [];
  const groups = query.data?.nach_pruefung ?? [];

  if (query.isLoading) return <CircularProgress />;
  if (query.isError) return <Alert severity="error">Die Konsistenzprüfung konnte nicht geladen werden.</Alert>;
  if (items.length === 0) {
    return <Alert severity="success">Keine Beanstandung. Das ist der Normalzustand.</Alert>;
  }

  return (
    <Stack spacing={2}>
      <Alert severity="warning">
        {query.data?.totalItems ?? items.length} Befunde. Diese Liste muss im Normalbetrieb leer sein.
      </Alert>
      {query.data?.abgeschnitten && (
        <Alert severity="info">
          Angezeigt werden die ersten {items.length} von {query.data.totalItems} Befunden.
        </Alert>
      )}
      <Stack direction="row" spacing={1} flexWrap="wrap" useFlexGap>
        {groups.map((group) => (
          <Chip key={group.pruefung} label={`${checkLabel(group.pruefung)}: ${group.anzahl}`} />
        ))}
      </Stack>
      <TableContainer sx={{ overflowX: 'auto' }}>
        <Table size="small">
          <TableHead>
            <TableRow>
              <TableCell>Objektnummer</TableCell>
              <TableCell>Befund</TableCell>
              <TableCell>Technische Angabe</TableCell>
            </TableRow>
          </TableHead>
          <TableBody>
            {items.map((row, index) => (
              <TableRow key={`${row.exponat_id}-${row.pruefung}-${index}`}>
                <TableCell>
                  <Link to={`/exponate/${row.exponat_id}`}>{row.objektnummer}</Link>
                </TableCell>
                <TableCell>{checkLabel(row.pruefung)}</TableCell>
                <TableCell>{row.befund ?? '—'}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </TableContainer>
    </Stack>
  );
}

export function V2ChecksPage() {
  const [tab, setTab] = useState(0);

  return (
    <Stack spacing={3}>
      <Box>
        <Typography variant="h5">Prüflisten</Typography>
        <Typography color="text.secondary">
          Zwei Sichten auf den Bestand: fachliche Lücken in abgeschlossenen Datensätzen und Widersprüche, die
          keine Datenbankregel abfangen kann.
        </Typography>
      </Box>
      <Tabs value={tab} onChange={(_, next) => setTab(next as number)}>
        <Tab label="Unvollständig" />
        <Tab label="Konsistenz" />
      </Tabs>
      {tab === 0 ? <IncompleteTable /> : <ConsistencyTable />}
    </Stack>
  );
}
