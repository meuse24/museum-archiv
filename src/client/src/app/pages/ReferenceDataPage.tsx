import { Box, Stack, Typography } from '@mui/material';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';

import { useAktenplan, useKategorien } from '../api/hooks';
import { createAktenplan, createKategorie } from '../api/reference';
import { ApiError } from '../../lib/api';
import { useAuth } from '../auth/AuthContext';
import { AktenplanSection } from './referenceData/AktenplanSection';
import { KategorienSection } from './referenceData/KategorienSection';
import { parseFieldErrors, type FormErrors } from './referenceData/referenceDataUtils';

export function ReferenceDataPage() {
  const { user } = useAuth();
  const qc = useQueryClient();
  const { data: kategorien, isLoading: kategorienLoading, isError: kategorienError, error: kategorienErrorValue } = useKategorien();
  const { data: aktenplan, isLoading: aktenplanLoading, isError: aktenplanError, error: aktenplanErrorValue } = useAktenplan();

  const [kategorieName, setKategorieName] = useState('');
  const [kategorieBeschreibung, setKategorieBeschreibung] = useState('');
  const [kategorieErrors, setKategorieErrors] = useState<FormErrors>({});
  const [kategorieFormError, setKategorieFormError] = useState<string | null>(null);

  const [aktenzahl, setAktenzahl] = useState('');
  const [aktenTitel, setAktenTitel] = useState('');
  const [aktenBemerkung, setAktenBemerkung] = useState('');
  const [aktenErrors, setAktenErrors] = useState<FormErrors>({});
  const [aktenFormError, setAktenFormError] = useState<string | null>(null);

  const createKategorieMut = useMutation({
    mutationFn: createKategorie,
    onSuccess: () => {
      setKategorieName('');
      setKategorieBeschreibung('');
      setKategorieErrors({});
      setKategorieFormError(null);
      qc.invalidateQueries({ queryKey: ['kategorien'] });
    },
  });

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

  const handleKategorieSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setKategorieErrors({});
    setKategorieFormError(null);

    if (kategorieName.trim() === '') {
      setKategorieErrors({ name: 'Pflichtfeld' });
      return;
    }

    try {
      await createKategorieMut.mutateAsync({
        name: kategorieName.trim(),
        beschreibung: kategorieBeschreibung.trim() === '' ? null : kategorieBeschreibung.trim(),
      });
    } catch (err) {
      if (err instanceof ApiError) {
        const fields = parseFieldErrors(err.payload);
        if (fields) {
          setKategorieErrors(fields);
          setKategorieFormError('Validierungsfehler.');
          return;
        }
        if (err.payload && typeof err.payload === 'object' && 'error' in err.payload) {
          const code = String((err.payload as { error?: string }).error || 'Fehler');
          if (code === 'duplicate_name') {
            setKategorieErrors({ name: 'Bereits vorhanden' });
            setKategorieFormError('Kategorie existiert bereits.');
            return;
          }
        }
      }
      setKategorieFormError(err instanceof Error ? err.message : 'Speichern fehlgeschlagen.');
    }
  };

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
      <Typography variant="h5">Referenzdaten</Typography>
      <Typography variant="body2" color="text.secondary">
        {'Kategorien und Aktenplan werden selten ge\u00e4ndert; Listen werden gecacht und bei Bedarf erweitert.'}
      </Typography>

      <Box sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', lg: '1fr 1fr' }, gap: 2 }}>
        <KategorienSection
          kategorien={kategorien}
          loading={kategorienLoading}
          error={kategorienError}
          errorMessage={kategorienErrorValue instanceof Error ? kategorienErrorValue.message : 'Unbekannt'}
          canEdit={Boolean(user)}
          name={kategorieName}
          description={kategorieBeschreibung}
          errors={kategorieErrors}
          formError={kategorieFormError}
          pending={createKategorieMut.isPending}
          onNameChange={setKategorieName}
          onDescriptionChange={setKategorieBeschreibung}
          onSubmit={handleKategorieSubmit}
        />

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
