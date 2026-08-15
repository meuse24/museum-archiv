import { Box, Button, Dialog, DialogActions, DialogContent, DialogTitle, MenuItem, TextField, Typography } from '@mui/material';
import { Controller, type UseFormReturn } from 'react-hook-form';

import type { User } from '../../api/types';

export type UserFormValues = {
  username: string;
  email: string;
  display_name: string;
  role: 'erfasser' | 'admin';
  active: boolean;
};

type UserDialogProps = {
  form: UseFormReturn<UserFormValues>;
  onCancel: () => void;
  onSubmit: (values: UserFormValues) => void;
  open: boolean;
  selectedUser: User | null;
  submitBusy: boolean;
};

export function UserDialog({ form, onCancel, onSubmit, open, selectedUser, submitBusy }: UserDialogProps) {
  return (
    <Dialog open={open} onClose={onCancel} maxWidth="sm" fullWidth>
      <DialogTitle>{selectedUser ? `Benutzer bearbeiten (#${selectedUser.id})` : 'Neuer Benutzer'}</DialogTitle>
      <DialogContent>
        <Box component="form" onSubmit={form.handleSubmit(async (values) => onSubmit(values))} id="user-form" sx={{ display: 'grid', gap: 2, pt: 1 }}>
          <TextField label="Anzeigename" size="small" {...form.register('display_name')} error={Boolean(form.formState.errors.display_name)} helperText={form.formState.errors.display_name?.message} />
          <TextField label="Benutzername" size="small" {...form.register('username')} error={Boolean(form.formState.errors.username)} helperText={form.formState.errors.username?.message} disabled={selectedUser !== null} autoFocus={!selectedUser} autoComplete="username" />
          <TextField label="E-Mail-Adresse" type="email" size="small" {...form.register('email')} error={Boolean(form.formState.errors.email)} helperText={form.formState.errors.email?.message} autoFocus={!!selectedUser} autoComplete="email" />
          {selectedUser && selectedUser.email !== form.watch('email').trim().toLowerCase() && (
            <Typography variant="caption" color="warning.main">
              Nach einer Adressänderung muss die neue E-Mail bestätigt werden, bevor eine neue Anmeldung möglich ist.
            </Typography>
          )}
          <Controller name="role" control={form.control} render={({ field, fieldState }) => (
            <TextField label="Rolle" select size="small" value={field.value ?? 'erfasser'} onChange={(event) => field.onChange(event.target.value)} error={Boolean(fieldState.error)} helperText={fieldState.error?.message}>
              <MenuItem value="erfasser">Erfasser</MenuItem><MenuItem value="admin">Admin</MenuItem>
            </TextField>
          )} />
          {selectedUser && <Controller name="active" control={form.control} render={({ field }) => (
            <TextField label="Status" select size="small" value={field.value ? 'active' : 'inactive'} onChange={(event) => field.onChange(event.target.value === 'active')}>
              <MenuItem value="active">Aktiv</MenuItem><MenuItem value="inactive">Inaktiv</MenuItem>
            </TextField>
          )} />}
        </Box>
      </DialogContent>
      <DialogActions><Button onClick={onCancel}>Abbrechen</Button><Button type="submit" form="user-form" variant="contained" disabled={form.formState.isSubmitting || submitBusy}>Speichern</Button></DialogActions>
    </Dialog>
  );
}
