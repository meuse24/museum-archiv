import { Box, IconButton, Menu, MenuItem, Typography } from '@mui/material';
import MoreVertIcon from '@mui/icons-material/MoreVert';
import { Link } from 'react-router-dom';

import { MenuCard } from '../../components/MenuCard';
import { useMenu } from '../../hooks/useMenu';

type ExponateHeaderProps = {
  exportBusy: boolean;
  onExport: () => void;
  printUrl: string;
  showCreate: boolean;
};

export function ExponateHeader({ exportBusy, onExport, printUrl, showCreate }: ExponateHeaderProps) {
  const actionMenu = useMenu();

  return (
    <Box sx={{ display: 'grid', gridTemplateColumns: 'minmax(0, 1fr) auto', alignItems: 'center', columnGap: 1 }}>
      <Typography variant="h5" sx={{ minWidth: 0 }}>
        Exponate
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
          <IconButton size="small" onClick={actionMenu.handleOpen} aria-label="Aktionen">
            <MoreVertIcon fontSize="small" />
          </IconButton>
        </Box>
        <Menu anchorEl={actionMenu.anchorEl} open={actionMenu.open} onClose={actionMenu.handleClose} autoFocus disableRestoreFocus>
          <MenuItem component={Link} to={printUrl} target="_blank" rel="noreferrer" onClick={actionMenu.handleClose}>
            Druckliste
          </MenuItem>
          <MenuItem
            onClick={() => {
              actionMenu.handleClose();
              onExport();
            }}
            disabled={exportBusy}
          >
            {exportBusy ? 'CSV...' : 'CSV Export'}
          </MenuItem>
          {showCreate && (
            <MenuItem component={Link} to="/exponate/neu" onClick={actionMenu.handleClose}>
              Neues Exponat
            </MenuItem>
          )}
        </Menu>
      </MenuCard>
    </Box>
  );
}
