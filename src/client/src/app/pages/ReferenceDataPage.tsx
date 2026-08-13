import { Box, Stack, Typography } from '@mui/material';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';

import { useAktenplan } from '../api/hooks';
import { createAktenplan } from '../api/reference';
import { ApiError } from '../../lib/api';
import { useAuth } from '../auth/AuthContext';
import { AktenplanSection } from './referenceData/AktenplanSection';
import { parseFieldErrors, type FormErrors } from './referenceData/referenceDataUtils';

/**
 * Der Aktenplan ist kein Katalog im Sinne der Katalogverwaltung: sein
 * Primärschlüssel ist die fachliche Aktenzahl der Bundesgendarmerie. Er wird
 * deshalb hier gepflegt und nicht unter /kataloge.
 */
export function ReferenceDataPage() {
  const { user } = useAuth();
  const qc = useQueryClient();
  const { data: aktenplan, isLoading: aktenplanLoading, isError: aktenplanError, error: aktenplanErrorValue } = useAktenplan();

  const [aktenzahl, setAktenzahl] = useState('');
  const [aktenTitel, setAktenTitel] = useState('');
  const [aktenBemerkung, setAktenBemerkung] = useState('');
  const [aktenErrors, setAktenErrors] = useState<FormErrors>({});
  const [aktenFormError, setAktenFormError] = useState<string | null>(null);

  const createAktenplanMut = useMutation({
    mutationFn: createAktenplan,
    onSuccess: () => {
      setAktenzahl('');
      setAktenTitel('');
      setAktenBemerkung('');
      setAktenErrors({});
      setAktenFormError(null);
      qc.invalidateQueries({ queryKey: ['aktenplan'] });
    },
  });

  const handleAktenplanSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setAktenErrors({});
    setAktenFormError(null);

    const trimmedAktenzahl = aktenzahl.trim();
    const parsedAktenzahl = trimmedAktenzahl === '' ? null : Number(trimmedAktenzahl);

    if (parsedAktenzahl === null || Number.isNaN(parsedAktenzahl)) {
      setAktenErrors({ aktenzahl: 'Pflichtfeld' });
      return;
    }
    if (aktenTitel.trim() === '') {
      setAktenErrors({ titel: 'Pflichtfeld' });
      return;
    }

    try {
      await createAktenplanMut.mutateAsync({
        aktenzahl: parsedAktenzahl,
        titel: aktenTitel.trim(),
        bemerkung: aktenBemerkung.trim() === '' ? null : aktenBemerkung.trim(),
      });
    } catch (err) {
      if (err instanceof ApiError) {
        const fields = parseFieldErrors(err.payload);
        if (fields) {
          setAktenErrors(fields);
          setAktenFormError('Validierungsfehler.');
          return;
        }
        if (err.payload && typeof err.payload === 'object' && 'error' in err.payload) {
          const code = String((err.payload as { error?: string }).error || 'Fehler');
          if (code === 'duplicate_aktenzahl') {
            setAktenErrors({ aktenzahl: 'Bereits vorhanden' });
            setAktenFormError('Aktenzahl existiert bereits.');
            return;
          }
        }
      }
      setAktenFormError(err instanceof Error ? err.message : 'Speichern fehlgeschlagen.');
    }
  };

  return (
    <Stack spacing={3}>
      <Typography variant="h5">Aktenplan</Typography>
      <Typography variant="body2" color="text.secondary">
        {'Kanzleiordnung der Bundesgendarmerie. Der Bestand wird nacherfasst; alle übrigen Auswahllisten stehen unter Kataloge.'}
      </Typography>

      <Box sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', lg: '1fr 1fr' }, gap: 2 }}>
        <AktenplanSection
          aktenplan={aktenplan}
          loading={aktenplanLoading}
          error={aktenplanError}
          errorMessage={aktenplanErrorValue instanceof Error ? aktenplanErrorValue.message : 'Unbekannt'}
          canEdit={Boolean(user)}
          aktenzahl={aktenzahl}
          titel={aktenTitel}
          bemerkung={aktenBemerkung}
          errors={aktenErrors}
          formError={aktenFormError}
          pending={createAktenplanMut.isPending}
          onAktenzahlChange={setAktenzahl}
          onTitelChange={setAktenTitel}
          onBemerkungChange={setAktenBemerkung}
          onSubmit={handleAktenplanSubmit}
        />
      </Box>
    </Stack>
  );
}
