import { invalidateExhibitQueries } from '../api/exhibitCache';
import {
  Alert,
  Box,
  Button,
  Chip,
  CircularProgress,
  Dialog,
  DialogActions,
  DialogContent,
  DialogContentText,
  DialogTitle,
  Stack,
  Table,
  TableBody,
  TableCell,
  TableContainer,
  TableRow,
  Typography,
} from '@mui/material';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';

import { buildApiUrl } from '../../lib/api';
import { encodeExponatCode } from '../../lib/exponatCode';
import { createQrLabelCanvas, downloadCanvasPng } from '../../lib/qrLabel';
import { deleteExponat } from '../api/exponate';
import { useExponatAnsicht } from '../api/hooks';
import { useAuth } from '../auth/AuthContext';
import { useToast } from '../hooks/useToast';
import { formatEuro } from './reportUtils';

function Section({ title, rows }: { title: string; rows: [string, string | null][] }) {
  const visible = rows.filter(([, value]) => value !== null && value !== '');
  if (visible.length === 0) return null;
  return (
    <Box>
      <Typography variant="subtitle2" sx={{ mb: 1 }}>{title}</Typography>
      <TableContainer sx={{ overflowX: 'auto' }}>
        <Table size="small">
          <TableBody>
            {visible.map(([label, value]) => (
              <TableRow key={label}>
                <TableCell sx={{ width: 220, color: 'text.secondary' }}>{label}</TableCell>
                <TableCell sx={{ whiteSpace: 'pre-wrap' }}>{value}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </TableContainer>
    </Box>
  );
}

export function V2ExponatDetailPage() {
  const id = Number(useParams().id);
  const validId = Number.isInteger(id) && id > 0;
  const { user } = useAuth();
  const navigate = useNavigate();
  const toast = useToast();
  const queryClient = useQueryClient();
  const [confirmOpen, setConfirmOpen] = useState(false);
  const [qrBusy, setQrBusy] = useState(false);
  const query = useExponatAnsicht(validId ? id : undefined);
  const item = query.data;

  const remove = useMutation({
    mutationFn: () => deleteExponat(id, item?.version ?? 0),
    onSuccess: async () => {
      await invalidateExhibitQueries(queryClient, true);
      toast.success('Exponat gelöscht');
      navigate('/exponate');
    },
    onError: (error) => toast.error(error instanceof Error ? error.message : 'Unbekannter Fehler'),
  });

  // Besucheransicht und QR-Etikett: derselbe oeffentliche Code, einmal als
  // Link fuer den Erfasser, einmal als PNG zum Aufkleben an die Vitrine.
  const besucherUrl = `/exponat?code=${encodeExponatCode(id)}`;
  const qrErzeugen = async () => {
    if (!item) return;
    setQrBusy(true);
    try {
      const base = import.meta.env.BASE_URL.endsWith('/') ? import.meta.env.BASE_URL : `${import.meta.env.BASE_URL}/`;
      const oeffentlicheUrl = `${window.location.origin}${base}exponat?code=${encodeExponatCode(id)}`;
      const canvas = await createQrLabelCanvas({
        url: oeffentlicheUrl,
        title: item.bezeichnung ?? item.objektnummer,
        // Auf dem Etikett steht die Objektnummer, nicht die interne ID -
        // dieselbe Nummer, die am Objekt selbst angebracht ist.
        reference: item.objektnummer,
      });
      const ergebnis = await downloadCanvasPng(canvas, `${item.objektnummer}-qr.png`);
      if (ergebnis === 'shared') toast.success('QR-Code wurde zum Teilen geöffnet.');
      if (ergebnis === 'opened') toast.success('QR-Code in neuem Tab geöffnet. Auf iPhone/iPad zum Speichern lange drücken.');
    } catch {
      toast.error('QR-Code konnte nicht erzeugt werden.');
    } finally {
      setQrBusy(false);
    }
  };

  if (!validId) return <Alert severity="error">Ungültige Exponat-ID.</Alert>;
  if (query.isLoading) return <CircularProgress />;
  if (query.isError || !item) return <Alert severity="error">Das Exponat konnte nicht geladen werden.</Alert>;

  const standort = [item.standort, item.raum, item.ablage, item.ablage_fach].filter(Boolean).join(' → ');

  return (
    <Stack spacing={3}>
      <Stack direction={{ xs: 'column', sm: 'row' }} justifyContent="space-between" spacing={1}>
        <Box>
          <Typography variant="h5">{item.bezeichnung ?? item.objektnummer}</Typography>
          <Stack direction="row" spacing={1} alignItems="center" sx={{ mt: 0.5 }} flexWrap="wrap" useFlexGap>
            <Typography variant="body2" color="text.secondary">
              {item.objektnummer} · {item.zuordnung} / {item.detailtyp}
            </Typography>
            <Chip
              size="small"
              color={item.erfassungs_status === 'abgeschlossen' ? 'success' : 'warning'}
              label={item.erfassungs_status === 'abgeschlossen' ? 'Abgeschlossen' : 'Entwurf'}
            />
          </Stack>
        </Box>
        <Stack direction="row" spacing={1} flexWrap="wrap" useFlexGap>
          <Button component="a" href={buildApiUrl(`/exponate/${id}/print`)} target="_blank" rel="noreferrer">Druckblatt</Button>
          <Button component={Link} to={besucherUrl} target="_blank" rel="noreferrer">Besucherseite</Button>
          <Button disabled={qrBusy} onClick={qrErzeugen}>{qrBusy ? 'QR-Code…' : 'QR-Code PNG'}</Button>
          <Button component={Link} to={`/exponate/${id}/beilagen`}>Beilagen</Button>
          <Button component={Link} to={`/exponate/${id}/werte`}>Bewertungen</Button>
          {user && <Button component={Link} to={`/exponate/${id}/bearbeiten`} variant="contained">Bearbeiten</Button>}
          {user?.role === 'admin' && <Button color="error" onClick={() => setConfirmOpen(true)}>Löschen</Button>}
        </Stack>
      </Stack>

      <Section
        title="Grunddaten"
        rows={[
          ['Objektnummer', item.objektnummer],
          ['Bezeichnung', item.bezeichnung],
          ['Gruppe', item.zuordnung],
          ['Detailtyp', item.detailtyp],
          ['Modell', item.modell],
          ['Standort', standort || null],
          ['Verfügbarkeit', item.verfuegbarkeit],
          ['Herkunft', item.herkunftsart],
          ['Vorbesitzer/Geber', item.herkunft_name],
          ['Herkunftsjahr', item.herkunft_jahr === null ? null : String(item.herkunft_jahr)],
          ['Herkunftsakte', item.herkunft_akte],
          ['Zustand', item.zustand],
          ['Versichert', item.ist_versichert === null ? null : item.ist_versichert ? 'ja' : 'nein'],
          ['Beschreibung (Text Besucherseite)', item.besonderheit],
          ['Anmerkung', item.anmerkung],
        ]}
      />

      <Section
        title={`Detaildaten (${item.detailtyp})`}
        rows={item.detailfelder.map((field) => [field.label, field.wert] as [string, string])}
      />

      <Section
        title="Zuordnungen"
        rows={item.mehrfachfelder.map((field) => [field.label, field.werte.join(', ')] as [string, string])}
      />

      <Section
        title="Bewertung"
        rows={item.wert === null ? [] : [
          ['Aktueller Schätzwert', formatEuro(item.wert.betrag_eur)],
          ['Bewertungsjahr', String(item.wert.bewertungsjahr)],
          ['Schätzer', item.wert.schaetzer],
          ['Anmerkung zur Bewertung', item.wert.anmerkung],
        ]}
      />

      <Box>
        <Typography variant="subtitle2" sx={{ mb: 1 }}>Beilagen</Typography>
        {item.beilagen.length === 0 ? (
          <Typography variant="body2" color="text.secondary">Keine Beilagen vorhanden.</Typography>
        ) : (
          <Stack spacing={0.5}>
            {item.beilagen.map((attachment) => (
              <Typography key={attachment.id} variant="body2">
                {attachment.beschriftung || attachment.originalname || `Beilage ${attachment.id}`}
                {attachment.ist_titelbild ? ' · Titelbild' : ''}
                {attachment.datei_fehlt ? ' · Datei fehlt' : ''}
              </Typography>
            ))}
          </Stack>
        )}
      </Box>

      <Typography variant="caption" color="text.secondary">
        Erfasst von {item.erfasst_von ?? 'unbekannt'} am {item.created_at}, zuletzt geändert von{' '}
        {item.geaendert_von ?? 'unbekannt'} am {item.updated_at}.
      </Typography>

      <Box><Button component={Link} to="/exponate">Zur Exponatliste</Button></Box>

      <Dialog open={confirmOpen} onClose={() => setConfirmOpen(false)}>
        <DialogTitle>Exponat löschen?</DialogTitle>
        <DialogContent>
          <DialogContentText>
            {item.objektnummer} wird gelöscht markiert und verschwindet aus allen Listen. Beilagen und
            Bewertungen bleiben erhalten.
          </DialogContentText>
        </DialogContent>
        <DialogActions>
          <Button onClick={() => setConfirmOpen(false)}>Abbrechen</Button>
          <Button color="error" disabled={remove.isPending} onClick={() => { setConfirmOpen(false); remove.mutate(); }}>
            Löschen
          </Button>
        </DialogActions>
      </Dialog>
    </Stack>
  );
}
