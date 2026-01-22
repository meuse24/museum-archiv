import { Alert, Box, Button, CircularProgress, Stack, TextField, Typography } from '@mui/material';
import type { FormEvent } from 'react';

import type { Aktenplan } from '../../api/types';
import type { FormErrors } from './referenceDataUtils';

type AktenplanSectionProps = {
  aktenplan?: Aktenplan[];
  loading: boolean;
  error: boolean;
  errorMessage: string;
  canEdit: boolean;
  aktenzahl: string;
  titel: string;
  bemerkung: string;
  errors: FormErrors;
  formError: string | null;
  pending: boolean;
  onAktenzahlChange: (value: string) => void;
  onTitelChange: (value: string) => void;
  onBemerkungChange: (value: string) => void;
  onSubmit: (event: FormEvent<HTMLFormElement>) => void;
};

export function AktenplanSection({
  aktenplan,
  loading,
  error,
  errorMessage,
  canEdit,
  aktenzahl,
  titel,
  bemerkung,
  errors,
  formError,
  pending,
  onAktenzahlChange,
  onTitelChange,
  onBemerkungChange,
  onSubmit,
}: AktenplanSectionProps) {
  return (
    <Stack spacing={2}>
      <Typography variant="subtitle1">Aktenplan</Typography>
      {loading && (
        <Stack direction="row" spacing={1} alignItems="center">
          <CircularProgress size={20} /> <Typography variant="body2">Lade Aktenplan...</Typography>
        </Stack>
      )}
      {error && <Alert severity="error">Fehler: {errorMessage}</Alert>}
      {!loading && !error && (
        <Stack component="ul" spacing={1} sx={{ listStyle: 'none', m: 0, p: 0 }}>
          {aktenplan?.map((a) => (
            <Box key={a.aktenzahl} sx={{ p: 1.5, border: '1px solid rgba(255,255,255,0.08)', borderRadius: 1.5, bgcolor: 'rgba(255,255,255,0.03)' }}>
              <Typography variant="subtitle2">{a.titel}</Typography>
              <Typography variant="body2" color="text.secondary">
                {a.aktenzahl} {a.bemerkung ? `• ${a.bemerkung}` : ''}
              </Typography>
            </Box>
          ))}
          {aktenplan?.length === 0 && <Typography variant="body2">Kein Aktenplan vorhanden.</Typography>}
        </Stack>
      )}

      {canEdit ? (
        <Box component="form" onSubmit={onSubmit} sx={{ display: 'grid', gap: 1.5, maxWidth: 420 }}>
          <Typography variant="subtitle2">Aktenplan anlegen</Typography>
          <TextField
            label="Aktenzahl"
            size="small"
            value={aktenzahl}
            onChange={(event) => onAktenzahlChange(event.target.value)}
            error={Boolean(errors.aktenzahl)}
            helperText={errors.aktenzahl}
            type="number"
          />
          <TextField
            label="Titel"
            size="small"
            value={titel}
            onChange={(event) => onTitelChange(event.target.value)}
            error={Boolean(errors.titel)}
            helperText={errors.titel}
          />
          <TextField
            label="Bemerkung"
            size="small"
            value={bemerkung}
            onChange={(event) => onBemerkungChange(event.target.value)}
            error={Boolean(errors.bemerkung)}
            helperText={errors.bemerkung}
            multiline
            minRows={2}
          />
          <Button type="submit" variant="contained" disabled={pending}>
            {pending ? 'Speichern...' : 'Speichern'}
          </Button>
          {formError && <Alert severity="error">{formError}</Alert>}
        </Box>
      ) : (
        <Alert severity="info">Zum Anlegen von Aktenplan-Einträgen bitte einloggen.</Alert>
      )}
    </Stack>
  );
}
