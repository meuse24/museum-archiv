import { Alert, Box, Button, CircularProgress, Stack, TextField, Typography } from '@mui/material';
import type { FormEvent } from 'react';

import type { Kategorie } from '../../api/types';
import type { FormErrors } from './referenceDataUtils';

type KategorienSectionProps = {
  kategorien?: Kategorie[];
  loading: boolean;
  error: boolean;
  errorMessage: string;
  canEdit: boolean;
  name: string;
  description: string;
  errors: FormErrors;
  formError: string | null;
  pending: boolean;
  onNameChange: (value: string) => void;
  onDescriptionChange: (value: string) => void;
  onSubmit: (event: FormEvent<HTMLFormElement>) => void;
};

export function KategorienSection({
  kategorien,
  loading,
  error,
  errorMessage,
  canEdit,
  name,
  description,
  errors,
  formError,
  pending,
  onNameChange,
  onDescriptionChange,
  onSubmit,
}: KategorienSectionProps) {
  return (
    <Stack spacing={2}>
      <Typography variant="subtitle1">Kategorien</Typography>
      {loading && (
        <Stack direction="row" spacing={1} alignItems="center">
          <CircularProgress size={20} /> <Typography variant="body2">Lade Kategorien...</Typography>
        </Stack>
      )}
      {error && <Alert severity="error">Fehler: {errorMessage}</Alert>}
      {!loading && !error && (
        <Stack component="ul" spacing={1} sx={{ listStyle: 'none', m: 0, p: 0 }}>
          {kategorien?.map((k) => (
            <Box key={k.id} sx={{ p: 1.5, border: '1px solid rgba(255,255,255,0.08)', borderRadius: 1.5, bgcolor: 'rgba(255,255,255,0.03)' }}>
              <Typography variant="subtitle2">{k.name}</Typography>
              <Typography variant="body2" color="text.secondary">
                ID #{k.id} {k.beschreibung ? `• ${k.beschreibung}` : ''}
              </Typography>
            </Box>
          ))}
          {kategorien?.length === 0 && <Typography variant="body2">Keine Kategorien vorhanden.</Typography>}
        </Stack>
      )}

      {canEdit ? (
        <Box component="form" onSubmit={onSubmit} sx={{ display: 'grid', gap: 1.5, maxWidth: 420 }}>
          <Typography variant="subtitle2">Kategorie anlegen</Typography>
          <TextField
            label="Name"
            size="small"
            value={name}
            onChange={(event) => onNameChange(event.target.value)}
            error={Boolean(errors.name)}
            helperText={errors.name}
          />
          <TextField
            label="Beschreibung"
            size="small"
            value={description}
            onChange={(event) => onDescriptionChange(event.target.value)}
            error={Boolean(errors.beschreibung)}
            helperText={errors.beschreibung}
            multiline
            minRows={2}
          />
          <Button type="submit" variant="contained" disabled={pending}>
            {pending ? 'Speichern...' : 'Speichern'}
          </Button>
          {formError && <Alert severity="error">{formError}</Alert>}
        </Box>
      ) : (
        <Alert severity="info">Zum Anlegen von Kategorien bitte einloggen.</Alert>
      )}
    </Stack>
  );
}
