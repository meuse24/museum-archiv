import { zodResolver } from '@hookform/resolvers/zod';
import ManageAccountsRoundedIcon from '@mui/icons-material/ManageAccountsRounded';
import PersonAddRoundedIcon from '@mui/icons-material/PersonAddRounded';
import { Alert, Button, CircularProgress, Dialog, DialogActions, DialogContent, DialogTitle, Stack, TextField, Typography } from '@mui/material';
import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { z } from 'zod';

import { useAuth } from '../auth/AuthContext';
import { createUser, deleteUser, listUsers, revealInvitationLink, sendInvitation, sendPasswordReset, updateUser } from '../api/users';
import type { User } from '../api/types';
import { ApiError } from '../../lib/api';
import { WartungsPanel } from './admin/WartungsPanel';
import { mapValidationMessage } from '../api/validationMessages';
import { useToast } from '../hooks/useToast';
import { AdminHeader } from './admin/AdminHeader';
import { UserList } from './admin/UserList';
import { UserDialog, type UserFormValues } from './admin/UserDialog';
import { DeleteUserDialog } from './admin/DeleteUserDialog';
import { AdminSection } from './admin/AdminSection';
import { BackupPanel } from './admin/BackupPanel';
import { LogsPanel } from './admin/LogsPanel';

const userSchema = z.object({
  username: z.string().min(1, 'Pflichtfeld'),
  email: z.string().email('Ungültige E-Mail-Adresse'),
  display_name: z.string().max(120, 'Maximal 120 Zeichen'),
  role: z.enum(['erfasser', 'admin']),
  active: z.boolean(),
});

type ValidatedUserFormValues = z.infer<typeof userSchema>;

export function AdminPage() {
  const { user } = useAuth();
  const qc = useQueryClient();
  const toast = useToast();
  const [selectedUser, setSelectedUser] = useState<User | null>(null);
  const [userDialogOpen, setUserDialogOpen] = useState(false);
  const [deleteDialogOpen, setDeleteDialogOpen] = useState(false);
  const [userToDelete, setUserToDelete] = useState<User | null>(null);
  const [resetUser, setResetUser] = useState<User | null>(null);
  const [invitationLink, setInvitationLink] = useState('');
  const { data, isLoading, isError, error } = useQuery({
    queryKey: ['users'],
    queryFn: listUsers,
  });

  const createMut = useMutation({
    mutationFn: createUser,
    onSuccess: (created) => {
      if (created.invitation_delivery_status === 'failed') toast.error('Benutzer erstellt – E-Mail-Versand fehlgeschlagen');
      else if (created.invitation_delivery_status === 'cooldown') toast.info('Benutzer erstellt – vor Kurzem wurde bereits eine Einladung angefordert');
      else toast.success('Benutzer erstellt und eingeladen');
      qc.invalidateQueries({ queryKey: ['users'] });
      setUserDialogOpen(false);
      form.reset({ username: '', email: '', display_name: '', role: 'erfasser', active: true });
      setSelectedUser(null);
    },
  });
  const updateMut = useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: Partial<{ email: string; display_name: string | null; role: 'erfasser' | 'admin'; active: boolean }> }) => updateUser(id, payload),
    onSuccess: () => {
      toast.success('Benutzer aktualisiert');
      qc.invalidateQueries({ queryKey: ['users'] });
      setUserDialogOpen(false);
      form.reset({ username: '', email: '', display_name: '', role: 'erfasser', active: true });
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
  const invitationMut = useMutation({
    mutationFn: sendInvitation,
    onSuccess: (result) => {
      if (result.email_sent) toast.success('E-Mail wurde versendet');
      else if (result.already_complete) toast.success('Konto ist bereits vollständig eingerichtet');
      else if (result.delivery_status === 'cooldown') toast.info('Vor Kurzem wurde bereits eine E-Mail versendet. Bitte warten Sie einige Minuten.');
      else toast.error('E-Mail konnte nicht versendet werden');
    },
    onError: () => toast.error('E-Mail konnte nicht versendet werden'),
  });
  const linkMut = useMutation({
    mutationFn: revealInvitationLink,
    onSuccess: (result) => setInvitationLink(result.invitation_url),
    onError: () => toast.error('Einladungslink konnte nicht erstellt werden'),
  });
  const resetMut = useMutation({
    mutationFn: sendPasswordReset,
    onSuccess: (result) => {
      if (result.email_sent) toast.success('Passwort-Reset wurde versendet');
      else if (result.delivery_status === 'cooldown') toast.info('Vor Kurzem wurde bereits eine Reset-E-Mail versendet. Bitte warten Sie einige Minuten.');
      else toast.error('E-Mail konnte nicht versendet werden');
      setResetUser(null);
    },
    onError: () => toast.error('Passwort-Reset konnte nicht versendet werden'),
  });

  const form = useForm<UserFormValues>({
    resolver: zodResolver(userSchema),
    defaultValues: { username: '', email: '', display_name: '', role: 'erfasser', active: true },
  });
  const { setError } = form;

  const onSubmit = async (values: ValidatedUserFormValues) => {
    try {
      if (selectedUser) {
        await updateMut.mutateAsync({
          id: selectedUser.id,
          payload: {
            display_name: values.display_name.trim() || null,
            email: values.email.trim().toLowerCase(),
            role: values.role,
            active: values.active,
          },
        });
      } else {
        await createMut.mutateAsync({
          username: values.username,
          email: values.email.trim().toLowerCase(),
          display_name: values.display_name.trim() || null,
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

  if (!user) return <Alert severity="warning">Nicht angemeldet.</Alert>;
  if (user.role !== 'admin') return <Alert severity="error">Nur für Admins sichtbar.</Alert>;

  return (
    <Stack spacing={{ xs: 2, md: 2.5 }}>
      <AdminHeader />

      <AdminSection
        id="benutzerverwaltung"
        title="Benutzerverwaltung"
        description="Konten, Rollen, E-Mail-Adressen und Zugänge verwalten."
        icon={<ManageAccountsRoundedIcon />}
        action={(
          <Button
            variant="contained"
            startIcon={<PersonAddRoundedIcon />}
            onClick={() => {
              setSelectedUser(null);
              setUserDialogOpen(true);
              form.reset({ username: '', email: '', display_name: '', role: 'erfasser', active: true });
            }}
          >
            Benutzer anlegen
          </Button>
        )}
      >
        {isLoading && (
          <Stack direction="row" spacing={1} alignItems="center">
            <CircularProgress size={20} /> <Typography variant="body2">Benutzer werden geladen …</Typography>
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
                email: userItem.email ?? '',
                display_name: userItem.display_name ?? '',
                role: userItem.role,
                active: userItem.active,
              });
            }}
            onDelete={(userItem) => {
              setUserToDelete(userItem);
              setDeleteDialogOpen(true);
            }}
            onInvitation={(userItem) => invitationMut.mutate(userItem.id)}
            onInvitationLink={(userItem) => linkMut.mutate(userItem.id)}
            onPasswordReset={(userItem) => setResetUser(userItem)}
          />
        )}
      </AdminSection>

      <BackupPanel />

      <WartungsPanel />

      <LogsPanel />

      <UserDialog
        form={form}
        onCancel={() => {
          setUserDialogOpen(false);
          setSelectedUser(null);
          form.reset({ username: '', email: '', display_name: '', role: 'erfasser', active: true });
        }}
        onSubmit={onSubmit}
        open={userDialogOpen}
        selectedUser={selectedUser}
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

      <Dialog open={resetUser !== null} onClose={() => setResetUser(null)} maxWidth="sm" fullWidth>
        <DialogTitle>Passwort-Reset versenden?</DialogTitle>
        <DialogContent>
          <Typography>Der einmalige Reset-Link wird an {resetUser?.email} gesendet. Das bestehende Passwort bleibt bis zum Einlösen gültig.</Typography>
        </DialogContent>
        <DialogActions><Button onClick={() => setResetUser(null)}>Abbrechen</Button><Button variant="contained" disabled={resetMut.isPending} onClick={() => resetUser && resetMut.mutate(resetUser.id)}>Reset senden</Button></DialogActions>
      </Dialog>

      <Dialog open={invitationLink !== ''} onClose={() => setInvitationLink('')} maxWidth="md" fullWidth>
        <DialogTitle>Einmaliger Einladungslink</DialogTitle>
        <DialogContent sx={{ display: 'grid', gap: 2 }}>
          <Alert severity="warning">Wie ein Passwort behandeln und nur persönlich übergeben. Ein neuer Link entwertet diesen Link.</Alert>
          <TextField value={invitationLink} multiline fullWidth slotProps={{ input: { readOnly: true } }} />
        </DialogContent>
        <DialogActions><Button onClick={() => void navigator.clipboard.writeText(invitationLink)}>Kopieren</Button><Button variant="contained" onClick={() => setInvitationLink('')}>Schließen</Button></DialogActions>
      </Dialog>
    </Stack>
  );
}
