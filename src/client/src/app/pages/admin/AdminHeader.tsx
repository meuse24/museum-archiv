import { Box, Divider, IconButton, Menu, MenuItem, Typography } from '@mui/material';
import MoreVertIcon from '@mui/icons-material/MoreVert';
import { Link } from 'react-router-dom';

import { MenuCard } from '../../components/MenuCard';
import { useMenu } from '../../hooks/useMenu';

type AdminHeaderProps = {
  backupBusy: boolean;
  onFullBackup: () => void;
  onNewUser: () => void;
  onSqlBackup: () => void;
};

export function AdminHeader({ backupBusy, onFullBackup, onNewUser, onSqlBackup }: AdminHeaderProps) {
  const adminMenu = useMenu();

  return (
    <Box sx={{ display: 'grid', gridTemplateColumns: 'minmax(0, 1fr) auto', alignItems: 'center', columnGap: 1 }}>
      <Typography variant="h5" sx={{ minWidth: 0 }}>
        Admin
      </Typography>
      <MenuCard
        sx={{
          display: 'flex',
          justifyContent: 'flex-end',
          alignItems: 'center',
          flexShrink: 0,
        }}
      >
        <Box sx={{ width: '100%', display: 'flex', justifyContent: 'flex-end' }}>
          <IconButton size="small" onClick={adminMenu.handleOpen} aria-label="Admin-Aktionen">
            <MoreVertIcon fontSize="small" />
          </IconButton>
        </Box>
        <Menu anchorEl={adminMenu.anchorEl} open={adminMenu.open} onClose={adminMenu.handleClose} autoFocus disableRestoreFocus>
          <MenuItem component={Link} to="/referenzdaten" onClick={adminMenu.handleClose}>
            Referenzdaten
          </MenuItem>
          <MenuItem
            onClick={() => {
              adminMenu.handleClose();
              onNewUser();
            }}
          >
            Neuer Benutzer
          </MenuItem>
          <Divider />
          <MenuItem
            onClick={() => {
              adminMenu.handleClose();
              onSqlBackup();
            }}
            disabled={backupBusy}
          >
            SQL-Backup
          </MenuItem>
          <MenuItem
            onClick={() => {
              adminMenu.handleClose();
              onFullBackup();
            }}
            disabled={backupBusy}
          >
            Vollbackup
          </MenuItem>
        </Menu>
      </MenuCard>
    </Box>
  );
}
