import BackupRoundedIcon from '@mui/icons-material/BackupRounded';
import DataObjectRoundedIcon from '@mui/icons-material/DataObjectRounded';
import FolderZipRoundedIcon from '@mui/icons-material/FolderZipRounded';
import { Alert, Box, Button, CircularProgress, Stack, Typography } from '@mui/material';
import { useState } from 'react';

import { ladeSicherung } from '../../api/wartung';
import { AdminSection } from './AdminSection';
import { formatiereBytes } from './wartungUtils';

type BackupHint = { message: string; severity: 'info' | 'success' | 'error' };

export function BackupPanel({ headingLevel = 'h2' }: { headingLevel?: 'h1' | 'h2' }) {
  const [hint, setHint] = useState<BackupHint | null>(null);
  const [busy, setBusy] = useState(false);

  const triggerBackup = async (path: string, startMessage: string, fallbackName: string) => {
    setHint({ message: startMessage, severity: 'info' });
    setBusy(true);
    try {
      const { name, bytes } = await ladeSicherung(path, fallbackName);
      setHint({
        message: `Gespeichert: ${name} (${formatiereBytes(bytes)}). Bewahren Sie die Datei außerhalb dieses Servers auf.`,
        severity: 'success',
      });
    } catch (error) {
      setHint({
        message: error instanceof Error ? error.message : 'Sicherung fehlgeschlagen',
        severity: 'error',
      });
    } finally {
      setBusy(false);
    }
  };

  return (
    <AdminSection
      id="datensicherung"
      title="Datensicherung"
      description="Datenbank und Beilagen sicher herunterladen."
      icon={<BackupRoundedIcon />}
      headingLevel={headingLevel}
    >
      <Stack spacing={2}>
        {hint && <Alert severity={hint.severity}>{hint.message}</Alert>}
        <Box
          sx={{
            display: 'grid',
            gridTemplateColumns: { xs: '1fr', md: 'repeat(2, minmax(0, 1fr))' },
            gap: 1.5,
          }}
        >
          <Box sx={{ p: 2, border: 1, borderColor: 'divider', borderRadius: 2 }}>
            <Stack spacing={1.5} height="100%">
              <Stack direction="row" spacing={1} alignItems="center">
                <FolderZipRoundedIcon color="primary" />
                <Typography variant="subtitle1" fontWeight={700}>Vollsicherung</Typography>
              </Stack>
              <Typography variant="body2" color="text.secondary" sx={{ flex: 1 }}>
                Empfohlene Sicherung mit Datenbank und – bei lokaler Ablage – allen Beilagen.
              </Typography>
              <Button
                variant="contained"
                disabled={busy}
                startIcon={busy ? <CircularProgress size={16} color="inherit" /> : <FolderZipRoundedIcon />}
                onClick={() => void triggerBackup('/admin/full-backup', 'Vollsicherung wird erstellt – das kann einen Moment dauern …', 'museum_sicherung.zip')}
              >
                Vollsicherung erstellen
              </Button>
            </Stack>
          </Box>
          <Box sx={{ p: 2, border: 1, borderColor: 'divider', borderRadius: 2 }}>
            <Stack spacing={1.5} height="100%">
              <Stack direction="row" spacing={1} alignItems="center">
                <DataObjectRoundedIcon color="primary" />
                <Typography variant="subtitle1" fontWeight={700}>Datenbanksicherung</Typography>
              </Stack>
              <Typography variant="body2" color="text.secondary" sx={{ flex: 1 }}>
                Kompakte SQL-Datei ohne hochgeladene Fotos und Dokumente.
              </Typography>
              <Button
                variant="outlined"
                disabled={busy}
                startIcon={<DataObjectRoundedIcon />}
                onClick={() => void triggerBackup('/admin/db-export', 'Datenbanksicherung wird erstellt …', 'museum_export.sql')}
              >
                SQL-Sicherung erstellen
              </Button>
            </Stack>
          </Box>
        </Box>
      </Stack>
    </AdminSection>
  );
}
