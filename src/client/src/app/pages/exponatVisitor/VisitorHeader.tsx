import { Box, IconButton, Menu, MenuItem, Stack, Typography } from '@mui/material';
import MoreVertIcon from '@mui/icons-material/MoreVert';

import { MenuCard } from '../../components/MenuCard';
import { useMenu } from '../../hooks/useMenu';

type VisitorHeaderProps = {
  logoUrl: string;
  onOpenSpeechSettings: () => void;
  onOpenQr: () => void;
};

export function VisitorHeader({ logoUrl, onOpenSpeechSettings, onOpenQr }: VisitorHeaderProps) {
  const settingsMenu = useMenu();

  return (
    <Box
      sx={{
        mb: 3,
        p: 2,
        border: '1px solid rgba(255,255,255,0.08)',
        borderRadius: 2,
        bgcolor: 'background.paper',
        boxShadow: 3,
        display: 'grid',
        gridTemplateColumns: 'minmax(0, 1fr) auto',
        alignItems: 'center',
        columnGap: 1.5,
      }}
    >
      <Stack direction="row" spacing={1.5} alignItems="center" sx={{ minWidth: 0, flex: 1 }}>
        <Box
          component="img"
          src={logoUrl}
          alt="Museum-Archiv Logo"
          sx={{ width: 36, height: 36, objectFit: 'contain', flexShrink: 0 }}
        />
        <Typography
          variant="h6"
          component="div"
          sx={{
            color: '#decd9c',
            fontSize: { xs: '1.125rem', md: '1.25rem' },
          }}
        >
          Museum-Archiv
        </Typography>
      </Stack>

      <MenuCard
        sx={{
          display: 'flex',
          justifyContent: 'flex-end',
          alignItems: 'center',
          flexShrink: 0,
        }}
      >
        <Box sx={{ width: '100%', display: 'flex', justifyContent: 'flex-end' }}>
          <IconButton size="small" onClick={settingsMenu.handleOpen} aria-label="Einstellungen">
            <MoreVertIcon fontSize="small" />
          </IconButton>
        </Box>
        <Menu
          anchorEl={settingsMenu.anchorEl}
          open={settingsMenu.open}
          onClose={settingsMenu.handleClose}
          autoFocus
          disableRestoreFocus
        >
          <MenuItem
            onClick={() => {
              settingsMenu.handleClose();
              onOpenSpeechSettings();
            }}
          >
            Spracheinstellungen
          </MenuItem>
          <MenuItem
            onClick={() => {
              settingsMenu.handleClose();
              onOpenQr();
            }}
          >
            QR-Code & Link
          </MenuItem>
        </Menu>
      </MenuCard>
    </Box>
  );
}
