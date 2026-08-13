import { Box, Button, Dialog, DialogActions, DialogContent, DialogTitle, MenuItem, TextField, Typography } from '@mui/material';
import { Controller, type UseFormReturn } from 'react-hook-form';

import type { User } from '../../api/types';

type UserDialogProps = {
  form: UseFormReturn<{ username: string; display_name: string; password?: string; role: 'erfasser' | 'admin'; active: boolean }>;
  onCancel: () => void;
  onSubmit: (values: { username: string; display_name: string; password?: string; role: 'erfasser' | 'admin'; active: boolean }) => void;
  open: boolean;
  policyMessage: string;
  selectedUser: User | null;
  showPasswordMeter: boolean;
  strengthColor: string;
  strengthLabel: string;
  strengthPercent: number;
  submitBusy: boolean;
};

export function UserDialog({
  form,
  onCancel,
  onSubmit,
  open,
  policyMessage,
  selectedUser,
  showPasswordMeter,
  strengthColor,
  strengthLabel,
  strengthPercent,
  submitBusy,
}: UserDialogProps) {
  return (
    <Dialog open={open} onClose={onCancel} maxWidth="sm" fullWidth>
      <DialogTitle>{selectedUser ? `Benutzer bearbeiten (#${selectedUser.id})` : 'Neuer Benutzer'}</DialogTitle>
      <DialogContent>
        <Box component="form" onSubmit={form.handleSubmit(async (vals) => onSubmit(vals))} id="user-form" sx={{ display: 'grid', gap: 2, pt: 1 }}>
          <TextField
            label="Anzeigename"
            size="small"
            {...form.register('display_name')}
            error={Boolean(form.formState.errors.display_name)}
            helperText={form.formState.errors.display_name?.message}
          />
          <TextField
            label="Benutzername"
            size="small"
            {...form.register('username')}
            error={Boolean(form.formState.errors.username)}
            helperText={form.formState.errors.username?.message}
            disabled={selectedUser !== null}
            autoFocus={!selectedUser}
          />
          <TextField
            label={selectedUser ? 'Passwort (optional)' : 'Passwort'}
            type="password"
            size="small"
            {...form.register('password')}
            error={Boolean(form.formState.errors.password)}
            helperText={form.formState.errors.password?.message || (selectedUser ? 'Leer lassen, um Passwort unverändert zu lassen.' : '')}
            autoFocus={!!selectedUser}
          />
          {showPasswordMeter && (
            <Box sx={{ display: 'grid', gap: 0.5 }}>
              <Box
                sx={{
                  height: 6,
                  borderRadius: 999,
                  backgroundColor: 'rgba(255,255,255,0.12)',
                  overflow: 'hidden',
                }}
              >
                <Box
                  sx={{
                    width: `${strengthPercent}%`,
                    height: '100%',
                    backgroundColor: strengthColor,
                    transition: 'width 0.2s ease',
                  }}
                />
              </Box>
              <Typography variant="caption" color="text.secondary">
                Passwortstärke: {strengthLabel}
              </Typography>
              {policyMessage && (
                <Typography variant="caption" color="error">
                  {policyMessage}
                </Typography>
              )}
            </Box>
          )}
          <Controller
            name="role"
            control={form.control}
            render={({ field, fieldState }) => (
              <TextField
                label="Rolle"
                select
                size="small"
                value={field.value ?? 'erfasser'}
                onChange={(event) => field.onChange(event.target.value)}
                error={Boolean(fieldState.error)}
                helperText={fieldState.error?.message}
              >
                <MenuItem value="erfasser">Erfasser</MenuItem>
                <MenuItem value="admin">admin</MenuItem>
              </TextField>
            )}
          />
          {selectedUser && (
            <Controller
              name="active"
              control={form.control}
              render={({ field }) => (
                <TextField
                  label="Status"
                  select
                  size="small"
                  value={field.value ? 'active' : 'inactive'}
                  onChange={(event) => field.onChange(event.target.value === 'active')}
                >
                  <MenuItem value="active">Aktiv</MenuItem>
                  <MenuItem value="inactive">Inaktiv</MenuItem>
                </TextField>
              )}
            />
          )}
        </Box>
      </DialogContent>
      <DialogActions>
        <Button onClick={onCancel}>Abbrechen</Button>
        <Button type="submit" form="user-form" variant="contained" disabled={form.formState.isSubmitting || submitBusy}>
          Speichern
        </Button>
      </DialogActions>
    </Dialog>
  );
}
