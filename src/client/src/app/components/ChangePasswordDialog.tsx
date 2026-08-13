import { Box, Button, Dialog, DialogActions, DialogContent, DialogTitle, TextField, Typography } from '@mui/material';
import { useEffect } from 'react';
import { useForm, useWatch } from 'react-hook-form';

import { changePassword } from '../api/auth';
import { ApiError } from '../../lib/api';
import { useToast } from '../hooks/useToast';
import { getPasswordStrength, passwordPolicyError } from '../pages/admin/userFormUtils';
import { mapValidationMessage } from '../api/validationMessages';

type ChangePasswordForm = {
  old_password: string;
  new_password: string;
};

type ChangePasswordDialogProps = {
  open: boolean;
  onClose: () => void;
};

export function ChangePasswordDialog({ open, onClose }: ChangePasswordDialogProps) {
  const toast = useToast();
  const form = useForm<ChangePasswordForm>({
    defaultValues: {
      old_password: '',
      new_password: '',
    },
  });
  const newPassword = useWatch({ control: form.control, name: 'new_password' }) ?? '';
  const showPasswordMeter = newPassword.length > 0;
  const strength = getPasswordStrength(newPassword);
  const strengthPercent = Math.min((strength.score / 4) * 100, 100);
  const policyMessage = passwordPolicyError(newPassword, true);

  useEffect(() => {
    if (!open) {
      form.reset({ old_password: '', new_password: '' });
    }
  }, [open, form]);

  const handleSubmit = form.handleSubmit(async (values) => {
    const policyErr = passwordPolicyError(values.new_password, true);
    if (policyErr) {
      form.setError('new_password', { message: policyErr });
      return;
    }

    try {
      await changePassword(values.old_password, values.new_password);
      toast.success('Passwort aktualisiert.');
      form.reset({ old_password: '', new_password: '' });
      onClose();
    } catch (err) {
      if (err instanceof ApiError) {
        const payload = err.payload;
        const errorCode =
          payload && typeof payload === 'object' && 'error' in payload ? String(payload.error) : err.message;

        if (errorCode === 'old_password_incorrect') {
          form.setError('old_password', { message: 'Aktuelles Passwort stimmt nicht.' });
          return;
        }

        if (payload && typeof payload === 'object' && 'fields' in payload) {
          const fields = (payload as { fields?: Record<string, string> }).fields || {};
          for (const [key, value] of Object.entries(fields)) {
            if (key === 'old_password') {
              form.setError('old_password', { message: mapValidationMessage(value) });
              continue;
            }
            if (key === 'new_password') {
              form.setError('new_password', { message: mapValidationMessage(value) });
            }
          }
          return;
        }
      }
      toast.error(err instanceof Error ? err.message : 'Passwort konnte nicht ge\u00e4ndert werden.');
    }
  });

  return (
    <Dialog open={open} onClose={onClose} maxWidth="xs" fullWidth>
      <DialogTitle>{'Passwort \u00e4ndern'}</DialogTitle>
      <DialogContent>
        <Box
          component="form"
          onSubmit={handleSubmit}
          id="change-password-form"
          sx={{ display: 'grid', gap: 2, pt: 1 }}
        >
          <TextField
            label="Aktuelles Passwort"
            type="password"
            size="small"
            autoFocus
            {...form.register('old_password', { required: 'Pflichtfeld' })}
            error={Boolean(form.formState.errors.old_password)}
            helperText={form.formState.errors.old_password?.message}
          />
          <TextField
            label="Neues Passwort"
            type="password"
            size="small"
            {...form.register('new_password', { required: 'Pflichtfeld' })}
            error={Boolean(form.formState.errors.new_password)}
            helperText={form.formState.errors.new_password?.message || ''}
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
                    backgroundColor: strength.score >= 3 ? 'success.main' : strength.score >= 2 ? 'warning.main' : 'error.main',
                    transition: 'width 0.2s ease',
                  }}
                />
              </Box>
              <Typography variant="caption" color="text.secondary">
                {'Passwortst\u00e4rke: '}
                {strength.label}
              </Typography>
              {policyMessage && (
                <Typography variant="caption" color="error">
                  {policyMessage}
                </Typography>
              )}
            </Box>
          )}
        </Box>
      </DialogContent>
      <DialogActions>
        <Button onClick={onClose}>Abbrechen</Button>
        <Button
          type="submit"
          form="change-password-form"
          variant="contained"
          disabled={form.formState.isSubmitting}
        >
          Speichern
        </Button>
      </DialogActions>
    </Dialog>
  );
}
