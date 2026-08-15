import { Box, Chip, IconButton, Menu, MenuItem, Stack, Typography } from '@mui/material';
import MoreVertIcon from '@mui/icons-material/MoreVert';
import { useState, type MouseEvent } from 'react';

import type { User } from '../../api/types';
import { useMenu } from '../../hooks/useMenu';

type UserListProps = {
  users: User[];
  onDelete: (user: User) => void;
  onEdit: (user: User) => void;
  onInvitation: (user: User) => void;
  onInvitationLink: (user: User) => void;
  onPasswordReset: (user: User) => void;
};

export function UserList({ users, onDelete, onEdit, onInvitation, onInvitationLink, onPasswordReset }: UserListProps) {
  const userMenu = useMenu();
  const [userMenuTarget, setUserMenuTarget] = useState<User | null>(null);

  const handleUserMenuOpen = (event: MouseEvent<HTMLElement>, userItem: User) => {
    userMenu.handleOpen(event);
    setUserMenuTarget(userItem);
  };

  const handleUserMenuClose = () => {
    userMenu.handleClose();
    setUserMenuTarget(null);
  };

  return (
    <Stack spacing={1}>
      <Stack component="ul" spacing={1} sx={{ listStyle: 'none', m: 0, p: 0 }}>
        {users.map((u) => (
          <Box
            key={u.id}
            sx={{
              p: { xs: 1.5, sm: 2 },
              border: 1,
              borderColor: 'divider',
              borderRadius: 2,
              bgcolor: 'action.hover',
              display: 'flex',
              gap: 1,
              alignItems: 'flex-start',
            }}
          >
            <Box sx={{ flex: 1 }}>
              <Typography variant="subtitle2">{u.display_name || u.username}</Typography>
              <Typography variant="body2" color="text.secondary" sx={{ overflowWrap: 'anywhere' }}>
                {u.username} • {u.email} • ID #{u.id} • Rolle: {u.role}
              </Typography>
              <Stack direction="row" spacing={0.75} sx={{ mt: 0.75 }}>
                <Chip size="small" label={u.active ? 'Aktiv' : 'Inaktiv'} color={u.active ? 'success' : 'default'} />
                <Chip size="small" label={!u.password_set ? 'Einladung offen' : !u.email_verified ? 'Bestätigung ausständig' : 'E-Mail bestätigt'} color={u.email_verified && u.password_set ? 'success' : 'warning'} />
              </Stack>
            </Box>
            <IconButton size="small" onClick={(event) => handleUserMenuOpen(event, u)} aria-label={`Aktionen für ${u.display_name || u.username}`} sx={{ ml: 'auto', mt: -0.5, mr: -0.5 }}>
              <MoreVertIcon fontSize="small" />
            </IconButton>
          </Box>
        ))}
      </Stack>
      <Menu anchorEl={userMenu.anchorEl} open={userMenu.open} onClose={handleUserMenuClose} autoFocus disableRestoreFocus>
        <MenuItem
          onClick={() => {
            if (!userMenuTarget) return;
            handleUserMenuClose();
            onEdit(userMenuTarget);
          }}
        >
          Bearbeiten
        </MenuItem>
        <MenuItem disabled={!userMenuTarget?.active || (userMenuTarget.email_verified && userMenuTarget.password_set)} onClick={() => {
          if (!userMenuTarget) return; const target = userMenuTarget; handleUserMenuClose(); onInvitation(target);
        }}>Einladung/Bestätigung senden</MenuItem>
        <MenuItem disabled={!userMenuTarget?.active || (userMenuTarget.email_verified && userMenuTarget.password_set)} onClick={() => {
          if (!userMenuTarget) return; const target = userMenuTarget; handleUserMenuClose(); onInvitationLink(target);
        }}>Einladungslink anzeigen</MenuItem>
        <MenuItem disabled={!userMenuTarget?.active || !userMenuTarget?.email_verified || !userMenuTarget?.password_set} onClick={() => {
          if (!userMenuTarget) return; const target = userMenuTarget; handleUserMenuClose(); onPasswordReset(target);
        }}>Passwort-Reset per E-Mail</MenuItem>
        <MenuItem
          onClick={() => {
            if (!userMenuTarget) return;
            handleUserMenuClose();
            onDelete(userMenuTarget);
          }}
          sx={{ color: 'error.main' }}
        >
          Löschen
        </MenuItem>
      </Menu>
    </Stack>
  );
}
