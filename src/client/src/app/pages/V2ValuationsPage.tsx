import { invalidateExhibitQueries } from '../api/exhibitCache';
import {
  Alert,
  Box,
  Button,
  Chip,
  CircularProgress,
  MenuItem,
  Stack,
  Table,
  TableBody,
  TableCell,
  TableContainer,
  TableHead,
  TableRow,
  TextField,
  Typography,
} from '@mui/material';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';

import { createValuation, listValuations } from '../api/reports';
import { listWizardCatalog } from '../api/wizard';
import { useToast } from '../hooks/useToast';
import { formatEuro } from './reportUtils';
import { CATALOG_STALE_TIME } from '../api/catalogs';

export function V2ValuationsPage() {
  const id = Number(useParams().id);
  const validId = Number.isInteger(id) && id > 0;
  const queryClient = useQueryClient();
  const toast = useToast();
  const queryKey = ['v2-valuations', id];
  const list = useQuery({ queryKey, queryFn: () => listValuations(id), enabled: validId });
  const estimators = useQuery({
    queryKey: ['v2-catalog', 'schaetzer'],
    queryFn: () => listWizardCatalog('schaetzer'),
    staleTime: CATALOG_STALE_TIME,
  });

  const [amount, setAmount] = useState('');
  const [year, setYear] = useState(String(new Date().getFullYear()));
  const [estimator, setEstimator] = useState('');
  const [note, setNote] = useState('');

  const create = useMutation({
    mutationFn: () => createValuation(id, {
      betrag_eur: Number(amount.replace(',', '.')),
      bewertungsjahr: Number(year),
      schaetzer_id: estimator === '' ? null : Number(estimator),
      anmerkung: note.trim() === '' ? null : note.trim(),
    }),
    onSuccess: async () => {
      await invalidateExhibitQueries(queryClient);
      setAmount('');
      setNote('');
      toast.success('Bewertung erfasst');
    },
    onError: (error) => toast.error(error instanceof Error ? error.message : 'Unbekannter Fehler'),
  });

  const items = list.data ?? [];
  const amountValue = Number(amount.replace(',', '.'));
  const yearValue = Number(year);
  const amountValid = amount.trim() !== '' && Number.isFinite(amountValue) && amountValue >= 0;
  const yearValid = Number.isInteger(yearValue) && yearValue >= 1900 && yearValue <= 2200;

  if (!validId) return <Alert severity="error">Ungültige Exponat-ID.</Alert>;
  return (
    <Stack spacing={3}>
      <Box>
        <Typography variant="h5">Bewertungen</Typography>
        <Typography color="text.secondary">
          Schätzwerte werden nie überschrieben, sondern als Historie geführt. Für Summen und Versicherung zählt
          immer die jüngste Bewertung.
        </Typography>
      </Box>

      <Stack
        spacing={1.5}
        sx={{ border: '1px solid', borderColor: 'divider', borderRadius: 2, p: 2 }}
        component="form"
        onSubmit={(event) => { event.preventDefault(); if (amountValid && yearValid) create.mutate(); }}
      >
        <Typography variant="subtitle2">Neue Bewertung</Typography>
        <Stack direction={{ xs: 'column', sm: 'row' }} spacing={1.5}>
          <TextField
            size="small" label="Betrag in Euro" value={amount} required
            onChange={(event) => setAmount(event.target.value)}
            error={amount.trim() !== '' && !amountValid}
            helperText={amount.trim() !== '' && !amountValid ? 'Bitte einen Betrag ab 0 eingeben' : ' '}
          />
          <TextField
            size="small" label="Bewertungsjahr" value={year} required
            onChange={(event) => setYear(event.target.value)}
            error={!yearValid}
            helperText={yearValid ? ' ' : '1900 bis 2200'}
          />
          <TextField
            size="small" select label="Schätzer" value={estimator} sx={{ minWidth: 200 }}
            onChange={(event) => setEstimator(event.target.value)} helperText=" "
          >
            <MenuItem value="">– nicht angegeben –</MenuItem>
            {(estimators.data ?? []).map((item) => (
              <MenuItem key={item.id} value={String(item.id)}>{item.bezeichnung}</MenuItem>
            ))}
          </TextField>
        </Stack>
        <TextField size="small" label="Anmerkung" value={note} onChange={(event) => setNote(event.target.value)} />
        <Stack direction="row" justifyContent="flex-end">
          <Button type="submit" variant="contained" disabled={!amountValid || !yearValid || create.isPending}>
            Bewertung hinzufügen
          </Button>
        </Stack>
      </Stack>

      {list.isLoading && <CircularProgress />}
      {list.isError && <Alert severity="error">Bewertungen konnten nicht geladen werden.</Alert>}
      {!list.isLoading && items.length === 0 && <Alert severity="info">Für dieses Exponat ist noch keine Bewertung erfasst.</Alert>}
      {items.length > 0 && (
        <TableContainer sx={{ overflowX: 'auto' }}>
          <Table size="small">
            <TableHead>
              <TableRow>
                <TableCell>Jahr</TableCell>
                <TableCell align="right">Betrag</TableCell>
                <TableCell>Schätzer</TableCell>
                <TableCell>Anmerkung</TableCell>
                <TableCell>Erfasst</TableCell>
              </TableRow>
            </TableHead>
            <TableBody>
              {items.map((item) => (
                <TableRow key={item.id} selected={item.ist_aktuell}>
                  <TableCell>
                    <Stack direction="row" spacing={1} alignItems="center">
                      <span>{item.bewertungsjahr}</span>
                      {item.ist_aktuell && <Chip size="small" color="primary" label="aktuell" />}
                    </Stack>
                  </TableCell>
                  <TableCell align="right">{formatEuro(item.betrag_eur)}</TableCell>
                  <TableCell>{item.schaetzer_bezeichnung ?? '—'}</TableCell>
                  <TableCell>{item.anmerkung ?? '—'}</TableCell>
                  <TableCell>{item.erfasser ?? '—'}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </TableContainer>
      )}
      <Button component={Link} to="/exponate">Zur Exponatliste</Button>
    </Stack>
  );
}
