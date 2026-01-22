import { Box, Divider, MenuItem, Stack, TextField, Typography } from '@mui/material';
import type { FormEventHandler, ReactNode } from 'react';
import { Controller, type Control, type FormState, type UseFormRegister } from 'react-hook-form';

import { EPOCHEN, OBJ_TYP_OPTIONS, ZUSTAND_OPTIONS } from '../../constants/exponat';
import type { DetailField, DetailForm, FormValues } from '../exponatForm';

type ExponatFormFieldsProps = {
  aktenplan?: Array<{ aktenzahl: number | string; titel: string }>;
  control: Control<FormValues>;
  detailErrors: Partial<Record<keyof DetailForm, { message?: string }>>;
  detailFields: DetailField[];
  formState: FormState<FormValues>;
  kategorien?: Array<{ id: number; name: string }>;
  objektTyp: string;
  onObjektTypChange: (next: string, onChange: (value: string) => void) => void;
  onSubmit?: FormEventHandler<HTMLFormElement>;
  register: UseFormRegister<FormValues>;
  children?: ReactNode;
};

export function ExponatFormFields({
  aktenplan,
  control,
  detailErrors,
  detailFields,
  formState,
  kategorien,
  objektTyp,
  onObjektTypChange,
  onSubmit,
  register,
  children,
}: ExponatFormFieldsProps) {
  return (
    <Box component="form" onSubmit={onSubmit} sx={{ display: 'grid', gap: 2 }}>
      <Stack spacing={1}>
        <Typography variant="subtitle2">Basis</Typography>
        <Box sx={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 1.5 }}>
          <TextField
            label="Titel"
            size="small"
            {...register('titel', { required: 'Pflichtfeld' })}
            error={Boolean(formState.errors.titel)}
            helperText={formState.errors.titel?.message}
          />
          <TextField
            label="Inventarnummer"
            size="small"
            {...register('inventarnummer')}
            error={Boolean(formState.errors.inventarnummer)}
            helperText={formState.errors.inventarnummer?.message}
          />
          <Controller
            name="objekt_typ"
            control={control}
            rules={{ required: 'Pflichtfeld' }}
            render={({ field, fieldState }) => (
              <TextField
                label="Objekt-Typ"
                size="small"
                select
                value={field.value}
                onChange={(event) => onObjektTypChange(event.target.value, field.onChange)}
                error={Boolean(fieldState.error)}
                helperText={fieldState.error?.message}
              >
                {OBJ_TYP_OPTIONS.map((opt) => (
                  <MenuItem key={opt} value={opt}>
                    {opt}
                  </MenuItem>
                ))}
              </TextField>
            )}
          />
          <Controller
            name="kategorie_id"
            control={control}
            render={({ field, fieldState }) => (
              <TextField
                label="Kategorie"
                size="small"
                select
                value={field.value ?? ''}
                onChange={(event) => field.onChange(String(event.target.value))}
                error={Boolean(fieldState.error)}
                helperText={fieldState.error?.message}
              >
                <MenuItem value="">(keine)</MenuItem>
                {kategorien?.map((k) => (
                  <MenuItem key={k.id} value={String(k.id)}>
                    {k.name}
                  </MenuItem>
                ))}
              </TextField>
            )}
          />
          <Controller
            name="aktenzahl"
            control={control}
            render={({ field, fieldState }) => (
              <TextField
                label="Aktenzahl"
                size="small"
                select
                value={field.value ?? ''}
                onChange={(event) => field.onChange(String(event.target.value))}
                error={Boolean(fieldState.error)}
                helperText={fieldState.error?.message}
              >
                <MenuItem value="">(keine)</MenuItem>
                {aktenplan?.map((a) => (
                  <MenuItem key={a.aktenzahl} value={String(a.aktenzahl)}>
                    {`${a.aktenzahl} - ${a.titel}`}
                  </MenuItem>
                ))}
              </TextField>
            )}
          />
          <Controller
            name="epoche"
            control={control}
            render={({ field }) => (
              <TextField
                label="Epoche"
                size="small"
                select
                value={field.value ?? ''}
                onChange={(event) => field.onChange(String(event.target.value))}
              >
                <MenuItem value="">(keine)</MenuItem>
                {EPOCHEN.map((opt) => (
                  <MenuItem key={opt} value={opt}>
                    {opt}
                  </MenuItem>
                ))}
              </TextField>
            )}
          />
          <Controller
            name="zustand"
            control={control}
            render={({ field }) => (
              <TextField
                label="Zustand"
                size="small"
                select
                value={field.value ?? ''}
                onChange={(event) => field.onChange(String(event.target.value))}
              >
                <MenuItem value="">(keiner)</MenuItem>
                {ZUSTAND_OPTIONS.map((opt) => (
                  <MenuItem key={opt} value={opt}>
                    {opt}
                  </MenuItem>
                ))}
              </TextField>
            )}
          />
        </Box>
      </Stack>

      <Stack spacing={1}>
        <Typography variant="subtitle2">Beschreibung</Typography>
        <TextField label="Beschreibung" size="small" multiline minRows={3} {...register('beschreibung')} />
      </Stack>

      <Stack spacing={1}>
        <Typography variant="subtitle2">Herkunft</Typography>
        <Box sx={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 1.5 }}>
          <TextField label="Herkunft" size="small" {...register('herkunft')} />
          <TextField
            label="Herkunft-Jahr"
            size="small"
            {...register('herkunft_jahr', {
              validate: (value) => value === '' || /^\d{4}$/.test(value) || 'Jahr im Format YYYY',
            })}
            error={Boolean(formState.errors.herkunft_jahr)}
            helperText={formState.errors.herkunft_jahr?.message}
          />
          <TextField label="Herkunft-Notiz" size="small" {...register('herkunft_notiz')} />
        </Box>
      </Stack>

      <Stack spacing={1}>
        <Typography variant="subtitle2">Standort</Typography>
        <Box sx={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 1.5 }}>
          <TextField label="Standort" size="small" {...register('standort')} />
          <TextField label="Raum" size="small" {...register('raum')} />
          <TextField label="Raum-Detail" size="small" {...register('raum_detail')} />
        </Box>
      </Stack>

      <Stack spacing={1}>
        <Typography variant="subtitle2">Zustand</Typography>
        <TextField label="Zustand-Notiz" size="small" {...register('zustand_notiz')} />
      </Stack>

      <Stack spacing={1}>
        <Typography variant="subtitle2">Wert</Typography>
        <Box sx={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 1.5 }}>
          <TextField
            label="Wert"
            size="small"
            {...register('wert', {
              validate: (value) => value === '' || /^-?\d+(?:[.,]\d+)?$/.test(value) || 'Nur Zahl (Punkt oder Komma)',
            })}
            error={Boolean(formState.errors.wert)}
            helperText={formState.errors.wert?.message}
          />
          <TextField
            label="Wert-Jahr"
            size="small"
            {...register('wert_jahr', {
              validate: (value) => value === '' || /^\d{4}$/.test(value) || 'Jahr im Format YYYY',
            })}
            error={Boolean(formState.errors.wert_jahr)}
            helperText={formState.errors.wert_jahr?.message}
          />
          <TextField label="Wert-Sch\u00e4tzer" size="small" {...register('wert_schaetzer')} />
          <TextField label="Wert-Notiz" size="small" {...register('wert_notiz')} />
          <TextField label="Wert-Versicherung" size="small" {...register('wert_versicherung')} />
        </Box>
      </Stack>

      <Divider />

      <Stack spacing={1}>
        <Typography variant="subtitle2">Detail ({objektTyp || '-'})</Typography>
        {detailFields.length === 0 && <Typography variant="body2">Keine Detailfelder.</Typography>}
        {detailFields.length > 0 && (
          <Box sx={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 1.5 }}>
            {detailFields.map((field) => {
              const fieldName = `detail.${field.name}` as const;
              const err = detailErrors[field.name];
              if (field.kind === 'bool') {
                return (
                  <TextField
                    key={field.name}
                    label={field.label}
                    size="small"
                    select
                    {...register(fieldName)}
                    error={Boolean(err)}
                    helperText={err?.message}
                  >
                    <MenuItem value="">(unbekannt)</MenuItem>
                    <MenuItem value="true">ja</MenuItem>
                    <MenuItem value="false">nein</MenuItem>
                  </TextField>
                );
              }
              return (
                <TextField
                  key={field.name}
                  label={field.label}
                  size="small"
                  multiline={field.kind === 'textarea'}
                  minRows={field.kind === 'textarea' ? 2 : undefined}
                  {...register(fieldName)}
                  error={Boolean(err)}
                  helperText={err?.message}
                />
              );
            })}
          </Box>
        )}
      </Stack>

      {children}
    </Box>
  );
}
