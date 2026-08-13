import {
  Alert,
  Box,
  Checkbox,
  CircularProgress,
  FormControlLabel,
  MenuItem,
  Stack,
  Table,
  TableBody,
  TableCell,
  TableContainer,
  TableFooter,
  TableHead,
  TableRow,
  TextField,
  Typography,
} from '@mui/material';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';

import { getInsuranceReport } from '../api/reports';
import { listWizardCatalog } from '../api/wizard';
import { formatEuro } from './reportUtils';
import { CATALOG_STALE_TIME } from '../api/catalogs';

export function V2InsuranceReportPage() {
  const [insuredOnly, setInsuredOnly] = useState(false);
  const [location, setLocation] = useState('');

  const locations = useQuery({
    queryKey: ['v2-catalog', 'standorte'],
    queryFn: () => listWizardCatalog('standorte'),
    staleTime: CATALOG_STALE_TIME,
  });
  const report = useQuery({
    queryKey: ['v2-report', 'versicherung', insuredOnly, location],
    queryFn: () => getInsuranceReport({
      nur_versichert: insuredOnly,
      standort_id: location === '' ? null : Number(location),
    }),
  });

  const rows = report.data?.standorte ?? [];
  const total = report.data?.gesamt;

  return (
    <Stack spacing={3}>
      <Box>
        <Typography variant="h5">Versicherungsreport</Typography>
        <Typography color="text.secondary">
          Summe der Schätzwerte je Standort. Gezählt wird für jedes Exponat ausschließlich die jüngste Bewertung.
        </Typography>
      </Box>

      <Stack direction={{ xs: 'column', sm: 'row' }} spacing={2} alignItems={{ sm: 'center' }}>
        <TextField
          size="small" select label="Standort" value={location} sx={{ minWidth: 220 }}
          onChange={(event) => setLocation(event.target.value)}
        >
          <MenuItem value="">Alle Standorte</MenuItem>
          {(locations.data ?? []).map((item) => (
            <MenuItem key={item.id} value={String(item.id)}>{item.bezeichnung}</MenuItem>
          ))}
        </TextField>
        <FormControlLabel
          control={<Checkbox checked={insuredOnly} onChange={(event) => setInsuredOnly(event.target.checked)} />}
          label="Nur versicherte Exponate"
        />
      </Stack>

      {report.isLoading && <CircularProgress />}
      {report.isError && <Alert severity="error">Der Report konnte nicht geladen werden.</Alert>}

      {total !== undefined && total.anzahl_ohne_bewertung > 0 && (
        <Alert severity="warning">
          {total.anzahl_ohne_bewertung} von {total.anzahl} Exponaten haben noch keine Bewertung. Die Summe ist
          daher zu niedrig und für die Versicherung erst nach Nacherfassung belastbar.
        </Alert>
      )}

      {rows.length > 0 && (
        <TableContainer sx={{ overflowX: 'auto' }}>
          <Table size="small">
            <TableHead>
              <TableRow>
                <TableCell>Standort</TableCell>
                <TableCell align="right">Exponate</TableCell>
                <TableCell align="right">davon bewertet</TableCell>
                <TableCell align="right">Summe</TableCell>
                <TableCell align="right">davon versichert</TableCell>
                <TableCell align="right">Bewertungsjahre</TableCell>
              </TableRow>
            </TableHead>
            <TableBody>
              {rows.map((row) => (
                <TableRow key={row.standort_id ?? 'ohne'}>
                  <TableCell>{row.standort_bezeichnung ?? 'ohne Standort'}</TableCell>
                  <TableCell align="right">{row.anzahl}</TableCell>
                  <TableCell align="right">{row.anzahl_bewertet}</TableCell>
                  <TableCell align="right">{formatEuro(row.summe_eur)}</TableCell>
                  <TableCell align="right">{formatEuro(row.summe_versichert_eur)}</TableCell>
                  <TableCell align="right">
                    {row.aeltestes_bewertungsjahr === null
                      ? '—'
                      : row.aeltestes_bewertungsjahr === row.neuestes_bewertungsjahr
                        ? String(row.neuestes_bewertungsjahr)
                        : `${row.aeltestes_bewertungsjahr}–${row.neuestes_bewertungsjahr}`}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
            {total !== undefined && (
              <TableFooter>
                <TableRow>
                  <TableCell sx={{ fontWeight: 600 }}>Gesamt</TableCell>
                  <TableCell align="right" sx={{ fontWeight: 600 }}>{total.anzahl}</TableCell>
                  <TableCell align="right" sx={{ fontWeight: 600 }}>{total.anzahl_bewertet}</TableCell>
                  <TableCell align="right" sx={{ fontWeight: 600 }}>{formatEuro(total.summe_eur)}</TableCell>
                  <TableCell align="right" sx={{ fontWeight: 600 }}>{formatEuro(total.summe_versichert_eur)}</TableCell>
                  <TableCell />
                </TableRow>
              </TableFooter>
            )}
          </Table>
        </TableContainer>
      )}

      {!report.isLoading && rows.length === 0 && <Alert severity="info">Es sind noch keine Exponate erfasst.</Alert>}
    </Stack>
  );
}
