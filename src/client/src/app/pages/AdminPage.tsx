import { zodResolver } from '@hookform/resolvers/zod';
import { Alert, CircularProgress, Stack, Typography } from '@mui/material';
import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm, useWatch } from 'react-hook-form';
import { z } from 'zod';

import { useAuth } from '../auth/AuthContext';
import { createUser, deleteUser, listUsers, updateUser } from '../api/users';
import type { User } from '../api/types';
import { buildApiUrl } from '../../lib/api';
import { ApiError } from '../../lib/api';
import { mapValidationMessage } from '../api/validationMessages';
import { useToast } from '../hooks/useToast';
import { AdminHeader } from './admin/AdminHeader';
import { UserList } from './admin/UserList';
import { UserDialog } from './admin/UserDialog';
import { DeleteUserDialog } from './admin/DeleteUserDialog';
import { getPasswordStrength, passwordPolicyError } from './admin/userFormUtils';

const userSchema = z.object({
  username: z.string().min(1, 'Pflichtfeld'),
  display_name: z.string().max(120, 'Maximal 120 Zeichen'),
  password: z.string().optional(),
  role: z.enum(['erfasser', 'admin']),
  active: z.boolean(),
});

type UserFormValues = z.infer<typeof userSchema>;

export function AdminPage() {
  const { user } = useAuth();
  const qc = useQueryClient();
  const toast = useToast();
  const [backupHint, setBackupHint] = useState<{ message: string; severity: 'info' | 'success' | 'error' } | null>(null);
  const [backupBusy, setBackupBusy] = useState(false);
  const [selectedUser, setSelectedUser] = useState<User | null>(null);
  const [userDialogOpen, setUserDialogOpen] = useState(false);
  const [deleteDialogOpen, setDeleteDialogOpen] = useState(false);
  const [userToDelete, setUserToDelete] = useState<User | null>(null);
  const { data, isLoading, isError, error } = useQuery({
    queryKey: ['users'],
    queryFn: listUsers,
  });

  const createMut = useMutation({
    mutationFn: createUser,
    onSuccess: () => {
      toast.success('Benutzer erstellt');
      qc.invalidateQueries({ queryKey: ['users'] });
      setUserDialogOpen(false);
      form.reset({ username: '', display_name: '', password: '', role: 'erfasser', active: true });
      setSelectedUser(null);
    },
  });
  const updateMut = useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: Partial<{ display_name: string | null; password: string; role: 'erfasser' | 'admin'; active: boolean }> }) => updateUser(id, payload),
    onSuccess: () => {
      toast.success('Benutzer aktualisiert');
      qc.invalidateQueries({ queryKey: ['users'] });
      setUserDialogOpen(false);
      form.reset({ username: '', display_name: '', password: '', role: 'erfasser', active: true });
      setSelectedUser(null);
    },
  });
  const deleteMut = useMutation({
    mutationFn: deleteUser,
    onSuccess: () => {
      toast.success('Benutzer gelöscht');
      qc.invalidateQueries({ queryKey: ['users'] });
      setDeleteDialogOpen(false);
      setUserToDelete(null);
    },
    onError: () => {
      toast.error('Fehler beim Löschen');
    },
  });

  const form = useForm<UserFormValues>({
    resolver: zodResolver(userSchema),
    defaultValues: { username: '', display_name: '', password: '', role: 'erfasser', active: true },
  });
  const { control, setError } = form;
  const passwordValue = useWatch({ control, name: 'password' }) ?? '';
  const showPasswordMeter = !selectedUser || passwordValue.length > 0;
  const policyMessage = passwordPolicyError(passwordValue, !selectedUser);
  const strength = getPasswordStrength(passwordValue);
  const strengthPercent = [0, 25, 50, 75, 100][strength.score] ?? 0;
  const strengthColor = strength.score <= 1 ? 'error.main' : strength.score <= 3 ? 'warning.main' : 'success.main';

  const onSubmit = async (values: UserFormValues) => {
    if (!selectedUser && !values.password) {
      setError('password', { message: 'Pflichtfeld' });
      return;
    }

    const policyErr = passwordPolicyError(values.password || '', !selectedUser);
    if (policyErr) {
      setError('password', { message: policyErr });
      return;
    }

    try {
      if (selectedUser) {
        await updateMut.mutateAsync({
          id: selectedUser.id,
          payload: {
            display_name: values.display_name.trim() || null,
            role: values.role,
            active: values.active,
            ...(values.password ? { password: values.password } : {}),
          },
        });
      } else {
        await createMut.mutateAsync({
          username: values.username,
          display_name: values.display_name.trim() || null,
          password: values.password || '',
          role: values.role,
        });
      }
    } catch (err) {
      if (err instanceof ApiError) {
        const payload = err.payload;
        if (payload && typeof payload === 'object' && 'fields' in payload) {
          const fields = (payload as { fields?: Record<string, string> }).fields || {};
          Object.entries(fields).forEach(([key, value]) => {
            setError(key as keyof UserFormValues, { message: mapValidationMessage(value) });
          });
          toast.error('Validierungsfehler - bitte prüfen Sie die markierten Felder');
          return;
        }
        if (payload && typeof payload === 'object' && 'error' in payload) {
          toast.error(mapValidationMessage(String((payload as { error?: string }).error || 'Fehler')));
          return;
        }
      }
      toast.error(err instanceof Error ? err.message : 'Speichern fehlgeschlagen');
    }
  };

  const triggerBackup = (path: string, startMessage: string, doneMessage: string, delay = 0) => {
    setBackupHint({ message: startMessage, severity: 'info' });
    setBackupBusy(true);
    const popup = window.open(buildApiUrl(path), '_blank', 'noopener');
    if (!popup || popup.closed || typeof popup.closed === 'undefined') {
      setBackupHint({ message: 'Popup blockiert', severity: 'error' });
      setBackupBusy(false);
      return;
    }
    if (delay > 0) {
      window.setTimeout(() => {
        setBackupHint({ message: doneMessage, severity: 'success' });
        setBackupBusy(false);
      }, delay);
    } else {
      setBackupHint({ message: doneMessage, severity: 'success' });
      setBackupBusy(false);
    }
  };

  if (!user) return <Alert severity="warning">Nicht angemeldet.</Alert>;
  if (user.role !== 'admin') return <Alert severity="error">Nur für Admins sichtbar.</Alert>;

  return (
    <Stack spacing={2}>
      <AdminHeader
        backupBusy={backupBusy}
        onNewUser={() => {
          setSelectedUser(null);
          setUserDialogOpen(true);
          form.reset({ username: '', display_name: '', password: '', role: 'erfasser', active: true });
        }}
        onSqlBackup={() => {
          triggerBackup('/admin/db-export', 'SQL-Export wird erstellt...', 'Download gestartet');
        }}
        onFullBackup={() => {
          triggerBackup('/admin/full-backup', 'Vollbackup wird erstellt...', 'Download gestartet (kann mehrere Sekunden dauern)', 500);
        }}
      />
      {backupHint && <Alert severity={backupHint.severity}>{backupHint.message}</Alert>}
      <Typography variant="body2" color="text.secondary">
        Hier verwalten Sie Benutzerkonten und Rollen. Aenderungen werden sofort wirksam.
      </Typography>

      {isLoading && (
        <Stack direction="row" spacing={1} alignItems="center">
          <CircularProgress size={20} /> <Typography variant="body2">Lade Benutzer...</Typography>
        </Stack>
      )}
      {isError && <Alert severity="error">Fehler: {error instanceof Error ? error.message : 'Unbekannt'}</Alert>}

      {!isLoading && !isError && data && (
        <UserList
          users={data}
          onEdit={(userItem) => {
            setSelectedUser(userItem);
            setUserDialogOpen(true);
            form.reset({
              username: userItem.username ?? '',
              display_name: userItem.display_name ?? '',
              password: '',
              role: userItem.role,
              active: userItem.active,
            });
          }}
          onDelete={(userItem) => {
            setUserToDelete(userItem);
            setDeleteDialogOpen(true);
          }}
        />
      )}

      <UserDialog
        form={form}
        onCancel={() => {
          setUserDialogOpen(false);
          setSelectedUser(null);
          form.reset({ username: '', display_name: '', password: '', role: 'erfasser', active: true });
        }}
        onSubmit={onSubmit}
        open={userDialogOpen}
        policyMessage={policyMessage}
        selectedUser={selectedUser}
        showPasswordMeter={showPasswordMeter}
        strengthColor={strengthColor}
        strengthLabel={strength.label}
        strengthPercent={strengthPercent}
        submitBusy={createMut.isPending || updateMut.isPending}
      />

      <DeleteUserDialog
        onCancel={() => setDeleteDialogOpen(false)}
        onConfirm={() => {
          if (userToDelete) {
            deleteMut.mutate(userToDelete.id);
          }
        }}
        open={deleteDialogOpen}
        pending={deleteMut.isPending}
        username={userToDelete?.username}
      />
    </Stack>
  );
}
