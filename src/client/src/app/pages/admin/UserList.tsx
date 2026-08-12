import { Box, IconButton, Menu, MenuItem, Stack, Typography } from '@mui/material';
import MoreVertIcon from '@mui/icons-material/MoreVert';
import { useState, type MouseEvent } from 'react';

import type { User } from '../../api/types';
import { useMenu } from '../../hooks/useMenu';

type UserListProps = {
  users: User[];
  onDelete: (user: User) => void;
  onEdit: (user: User) => void;
};

export function UserList({ users, onDelete, onEdit }: UserListProps) {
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
      <Typography variant="subtitle2">Benutzer</Typography>
      <Stack component="ul" spacing={1} sx={{ listStyle: 'none', m: 0, p: 0 }}>
        {users.map((u) => (
          <Box
            key={u.id}
            sx={{ p: 1.5, border: '1px solid rgba(255,255,255,0.08)', borderRadius: 1.5, bgcolor: 'rgba(255,255,255,0.03)', display: 'flex', gap: 1, alignItems: 'center' }}
          >
            <Box sx={{ flex: 1 }}>
              <Typography variant="subtitle2">{u.display_name || u.username}</Typography>
              <Typography variant="body2" color="text.secondary">
                {u.username} • ID #{u.id} • Rolle: {u.role} • {u.active ? 'Aktiv' : 'Inaktiv'}
              </Typography>
            </Box>
            <IconButton size="small" onClick={(event) => handleUserMenuOpen(event, u)} aria-label="Benutzeraktionen" sx={{ ml: 'auto' }}>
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
