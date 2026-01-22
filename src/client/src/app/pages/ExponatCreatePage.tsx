import { Button, Stack, Typography } from '@mui/material';
import { useMemo } from 'react';
import { useForm, useWatch } from 'react-hook-form';
import { useNavigate } from 'react-router-dom';
import { useMutation, useQueryClient } from '@tanstack/react-query';

import { useAktenplan, useKategorien } from '../api/hooks';
import { createExponat } from '../api/exponate';
import { ApiError } from '../../lib/api';
import { useKeyboard } from '../hooks/useKeyboard';
import { useToast } from '../hooks/useToast';
import { ExponatFormFields } from './exponatFormParts/ExponatFormFields';
import { ExponatFormHeader } from './exponatFormParts/ExponatFormHeader';
import { ObjektTypChangeDialog } from './exponatFormParts/ObjektTypChangeDialog';
import {
  applyExponatFieldErrors,
  buildExponatPayload,
  createEmptyFormValues,
  DETAIL_FIELDS,
  type DetailForm,
  type FormValues,
  EMPTY_DETAIL,
  mapValidationMessage,
} from './exponatForm';
import { useDirtyFormGuard, useObjektTypChangeGuard } from './exponatFormHooks';

export function ExponatCreatePage() {
  const navigate = useNavigate();
  const qc = useQueryClient();
  const toast = useToast();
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

  const createMut = useMutation({
    mutationFn: createExponat,
    onSuccess: (created) => {
      toast.success('Exponat erstellt');
      qc.invalidateQueries({ queryKey: ['exponate'] });
      navigate(`/exponate/${created.id}`);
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
  } = useObjektTypChangeGuard(objektTyp, detailHasValues, resetDetail);

  const onSubmit = async (values: FormValues) => {
    const payload = buildExponatPayload(values);

    try {
      await createMut.mutateAsync(payload);
    } catch (err) {
      if (err instanceof ApiError) {
        const payload = err.payload;
        if (payload && typeof payload === 'object' && 'fields' in payload) {
          const fields = (payload as { fields?: Record<string, string> }).fields || {};
          applyExponatFieldErrors(fields, setError);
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

  const detailErrors = (formState.errors.detail || {}) as Partial<Record<keyof DetailForm, { message?: string }>>;

  // Keyboard shortcuts
  useKeyboard('s', () => handleSubmit(onSubmit)(), { ctrl: true });
  useKeyboard('Escape', () => confirmLeave() && navigate(-1));

  return (
    <Stack spacing={2}>
      <ExponatFormHeader
        title="Neues Exponat"
        onBack={() => confirmLeave() && navigate(-1)}
        secondaryLabel="Zur Liste"
        secondaryTo="/exponate"
        onSecondaryClick={(e) => !confirmLeave() && e.preventDefault()}
      />
      <Typography variant="body2" color="text.secondary">
        Speichert das neue Exponat und öffnet danach die Detailseite.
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
          <Button type="submit" variant="contained" disabled={!formState.isDirty || createMut.isPending}>
            {createMut.isPending ? 'Speichern...' : 'Speichern'}
          </Button>
          <Button
            type="button"
            variant="outlined"
            size="small"
            onClick={() => {
              if (!confirmLeave()) return;
              reset(createEmptyFormValues());
            }}
          >
            Zurücksetzen
          </Button>
        </Stack>
      </ExponatFormFields>

      <ObjektTypChangeDialog open={objektTypChangeDialog} onCancel={cancelChange} onConfirm={confirmChange} />
    </Stack>
  );
}
