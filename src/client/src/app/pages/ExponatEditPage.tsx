import { Alert, Button, CircularProgress, Stack, Typography } from '@mui/material';
import { useEffect, useMemo } from 'react';
import { useForm, useWatch } from 'react-hook-form';
import { useNavigate, useParams } from 'react-router-dom';
import { useMutation, useQueryClient } from '@tanstack/react-query';

import { useAktenplan, useExponat, useKategorien } from '../api/hooks';
import { updateExponat } from '../api/exponate';
import { ApiError } from '../../lib/api';
import { useKeyboard } from '../hooks/useKeyboard';
import { useToast } from '../hooks/useToast';
import { ExponatFormFields } from './exponatFormParts/ExponatFormFields';
import { ExponatFormHeader } from './exponatFormParts/ExponatFormHeader';
import { ObjektTypChangeDialog } from './exponatFormParts/ObjektTypChangeDialog';
import {
  applyExponatFieldErrors,
  buildDefaults,
  buildExponatPayload,
  createEmptyFormValues,
  DETAIL_FIELDS,
  type DetailForm,
  type FormValues,
  EMPTY_DETAIL,
  mapValidationMessage,
} from './exponatForm';
import { useDirtyFormGuard, useObjektTypChangeGuard } from './exponatFormHooks';

export function ExponatEditPage() {
  const { id } = useParams<{ id: string }>();
  const navigate = useNavigate();
  const qc = useQueryClient();
  const toast = useToast();
  const { data, isLoading, isError, error } = useExponat(id);
  const { data: kategorien } = useKategorien();
  const { data: aktenplan } = useAktenplan();
  const form = useForm<FormValues>({
    defaultValues: createEmptyFormValues(),
    mode: 'onBlur',
  });

  const {
    register,
    control,
    handleSubmit,
    setError,
    formState,
    reset,
    getValues,
    setValue,
  } = form;

  const objektTyp = useWatch({ control, name: 'objekt_typ' }) ?? '';
  useDirtyFormGuard(formState.isDirty);

  const updateMut = useMutation({
    mutationFn: (payload: ReturnType<typeof buildExponatPayload>) => updateExponat(id as string, payload),
    onSuccess: (updated) => {
      toast.success('Exponat gespeichert');
      reset(buildDefaults(updated));
      qc.invalidateQueries({ queryKey: ['exponat', id] });
      qc.invalidateQueries({ queryKey: ['exponate'] });
    },
  });

  const detailFields = useMemo(() => DETAIL_FIELDS[objektTyp] || [], [objektTyp]);

  const detailHasValues = () => {
    const detail = getValues('detail');
    return Object.values(detail).some((value) => value !== '' && value !== null && value !== undefined);
  };

  const confirmLeave = () => {
    if (!formState.isDirty) return true;
    return window.confirm('Ungespeicherte Aenderungen verwerfen?');
  };

  const resetDetail = () => setValue('detail', { ...EMPTY_DETAIL }, { shouldDirty: true });
  const {
    cancelChange,
    confirmChange,
    dialogOpen: objektTypChangeDialog,
    handleObjektTypChange,
    setInitialObjektTyp,
  } = useObjektTypChangeGuard(objektTyp, detailHasValues, resetDetail);

  useEffect(() => {
    if (data) {
      reset(buildDefaults(data));
      setInitialObjektTyp(data.objekt_typ);
    }
  }, [data, reset, setInitialObjektTyp]);

  const onSubmit = async (values: FormValues) => {
    if (!id) return;

    const payload = buildExponatPayload(values);

    try {
      await updateMut.mutateAsync(payload);
    } catch (err) {
      if (err instanceof ApiError) {
        const payload = err.payload;
        if (payload && typeof payload === 'object' && 'fields' in payload) {
          const fields = (payload as { fields?: Record<string, string> }).fields || {};
          applyExponatFieldErrors(fields, setError, { ignoreKeys: ['body'] });
          toast.error('Validierungsfehler - bitte prüfen Sie die markierten Felder');
          return;
        }
        if (typeof payload === 'object' && payload && 'error' in payload) {
          toast.error(mapValidationMessage(String((payload as { error?: string }).error || 'Fehler')));
          return;
        }
      }
      toast.error(err instanceof Error ? err.message : 'Speichern fehlgeschlagen');
    }
  };

  // Keyboard shortcuts - must be before early returns (Rules of Hooks)
  useKeyboard('s', () => handleSubmit(onSubmit)(), { ctrl: true });
  useKeyboard('Escape', () => confirmLeave() && navigate(-1));

  if (isLoading) {
    return (
      <Stack direction="row" spacing={1} alignItems="center">
        <CircularProgress size={20} /> <Typography variant="body2">Lade Exponat...</Typography>
      </Stack>
    );
  }

  if (isError) {
    return <Alert severity="error">Fehler: {error instanceof Error ? error.message : 'Unbekannt'}</Alert>;
  }

  if (!data) {
    return <Alert severity="info">Kein Exponat gefunden.</Alert>;
  }

  const detailErrors = (formState.errors.detail || {}) as Partial<Record<keyof DetailForm, { message?: string }>>;

  return (
    <Stack spacing={2}>
      <ExponatFormHeader
        title="Exponat bearbeiten"
        onBack={() => confirmLeave() && navigate(-1)}
        secondaryLabel="Detail"
        secondaryTo={`/exponate/${data.id}`}
        onSecondaryClick={(e) => !confirmLeave() && e.preventDefault()}
      />
      <Typography variant="body2" color="text.secondary">
        Änderungen werden beim Klick auf 'Speichern' übernommen.
      </Typography>

      <ExponatFormFields
        aktenplan={aktenplan}
        control={control}
        detailErrors={detailErrors}
        detailFields={detailFields}
        formState={formState}
        kategorien={kategorien}
        objektTyp={objektTyp}
        onObjektTypChange={handleObjektTypChange}
        onSubmit={handleSubmit(onSubmit)}
        register={register}
      >
        <Stack direction="row" spacing={1} alignItems="center">
          <Button type="submit" variant="contained" disabled={!formState.isDirty || updateMut.isPending}>
            {updateMut.isPending ? 'Speichern...' : 'Speichern'}
          </Button>
          <Button
            type="button"
            variant="text"
            onClick={() => {
              if (!data) return;
              if (!confirmLeave()) return;
              reset(buildDefaults(data));
            }}
          >
            Reset
          </Button>
        </Stack>
      </ExponatFormFields>

      <ObjektTypChangeDialog open={objektTypChangeDialog} onCancel={cancelChange} onConfirm={confirmChange} />
    </Stack>
  );
}
