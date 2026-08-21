import SettingsSuggestRoundedIcon from '@mui/icons-material/SettingsSuggestRounded';
import { Button, Stack, Typography } from '@mui/material';
import { Link } from 'react-router-dom';

export function AdminHeader() {
  return (
    <Stack
      direction={{ xs: 'column', sm: 'row' }}
      alignItems={{ xs: 'stretch', sm: 'flex-start' }}
      justifyContent="space-between"
      gap={1.5}
    >
      <Stack spacing={0.5}>
        <Typography variant="h4" component="h1">Administration</Typography>
        <Typography variant="body2" color="text.secondary">
          Wählen Sie den Administrationsbereich für Ihre aktuelle Aufgabe.
        </Typography>
      </Stack>
      <Button
        component={Link}
        to="/referenzdaten"
        variant="outlined"
        startIcon={<SettingsSuggestRoundedIcon />}
      >
        Referenzdaten
      </Button>
    </Stack>
  );
}
