import { Box, IconButton, Menu, MenuItem, Typography } from '@mui/material';
import MoreVertIcon from '@mui/icons-material/MoreVert';
import { Link } from 'react-router-dom';

import { MenuCard } from '../../components/MenuCard';
import { useMenu } from '../../hooks/useMenu';

type DetailHeaderProps = {
  deletePending: boolean;
  onDelete: () => void;
  onDownloadQr: () => void;
  qrBusy: boolean;
  showEditorActions: boolean;
  title: string;
  visitorUrl: string;
  exponatId: number;
};

export function DetailHeader({
  deletePending,
  onDelete,
  onDownloadQr,
  qrBusy,
  showEditorActions,
  title,
  visitorUrl,
  exponatId,
}: DetailHeaderProps) {
  const actionMenu = useMenu();

  return (
    <Box sx={{ display: 'grid', gridTemplateColumns: 'minmax(0, 1fr) auto', alignItems: 'center', columnGap: 1 }}>
      <Typography variant="h5" sx={{ minWidth: 0 }}>
        {title}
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
          <MenuItem component={Link} to="/exponate" onClick={actionMenu.handleClose}>
            Zur Liste
          </MenuItem>
          <MenuItem component={Link} to={`/exponate/${exponatId}/print`} target="_blank" rel="noreferrer" onClick={actionMenu.handleClose}>
            Drucken
          </MenuItem>
          <MenuItem
            onClick={() => {
              actionMenu.handleClose();
              onDownloadQr();
            }}
            disabled={qrBusy}
          >
            {qrBusy ? 'QR-Code...' : 'QR-Code PNG'}
          </MenuItem>
          <MenuItem component={Link} to={visitorUrl} target="_blank" rel="noreferrer" onClick={actionMenu.handleClose}>
            Besucherseite
          </MenuItem>
          {showEditorActions && (
            <MenuItem component={Link} to={`/exponate/${exponatId}/bearbeiten`} onClick={actionMenu.handleClose}>
              Bearbeiten
            </MenuItem>
          )}
          {showEditorActions && (
            <MenuItem
              onClick={() => {
                actionMenu.handleClose();
                onDelete();
              }}
              disabled={deletePending}
              sx={{ color: 'error.main' }}
            >
              {'L\u00f6schen'}
            </MenuItem>
          )}
        </Menu>
      </MenuCard>
    </Box>
  );
}
