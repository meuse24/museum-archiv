import BackupRoundedIcon from '@mui/icons-material/BackupRounded';
import BuildRoundedIcon from '@mui/icons-material/BuildRounded';
import ChevronRightRoundedIcon from '@mui/icons-material/ChevronRightRounded';
import ManageAccountsRoundedIcon from '@mui/icons-material/ManageAccountsRounded';
import ReceiptLongRoundedIcon from '@mui/icons-material/ReceiptLongRounded';
import { Box, Card, CardActionArea, CardContent, Stack, Typography } from '@mui/material';
import type { ReactNode } from 'react';
import { Link, Navigate, useLocation } from 'react-router-dom';

import { AdminAccess } from './admin/AdminAccess';
import { AdminHeader } from './admin/AdminHeader';

const adminAreas: Array<{ title: string; description: string; to: string; icon: ReactNode }> = [
  {
    title: 'Benutzerverwaltung',
    description: 'Konten, Rollen, E-Mail-Adressen und Zugänge verwalten.',
    to: '/admin/benutzer',
    icon: <ManageAccountsRoundedIcon />,
  },
  {
    title: 'Datensicherung',
    description: 'Datenbank und Beilagen als geprüfte Sicherung herunterladen.',
    to: '/admin/datensicherung',
    icon: <BackupRoundedIcon />,
  },
  {
    title: 'Wartung',
    description: 'Speicher und Daten prüfen, aufräumen oder das Archiv neu initialisieren.',
    to: '/admin/wartung',
    icon: <BuildRoundedIcon />,
  },
  {
    title: 'Betriebsprotokoll',
    description: 'Loggerstatus und bereinigte technische Ereignisse einsehen.',
    to: '/admin/betriebsprotokoll',
    icon: <ReceiptLongRoundedIcon />,
  },
];

export function AdminPage() {
  const { hash } = useLocation();
  const legacyTarget: Record<string, string> = {
    '#benutzerverwaltung': '/admin/benutzer',
    '#datensicherung': '/admin/datensicherung',
    '#wartung': '/admin/wartung',
    '#betriebsprotokoll': '/admin/betriebsprotokoll',
  };

  if (legacyTarget[hash]) return <Navigate to={legacyTarget[hash]} replace />;

  return (
    <AdminAccess>
      <Stack spacing={{ xs: 2, md: 2.5 }}>
        <AdminHeader />
        <Box
          component="nav"
          aria-label="Administrationsbereiche"
          sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', md: 'repeat(2, minmax(0, 1fr))' }, gap: 2 }}
        >
          {adminAreas.map((area) => (
            <Card key={area.to} variant="outlined">
              <CardActionArea component={Link} to={area.to} sx={{ height: '100%' }}>
                <CardContent sx={{ display: 'flex', alignItems: 'flex-start', gap: 2, minHeight: 128 }}>
                  <Box
                    aria-hidden="true"
                    sx={{ width: 44, height: 44, borderRadius: 2, display: 'grid', placeItems: 'center', flexShrink: 0, color: 'primary.contrastText', bgcolor: 'primary.main' }}
                  >
                    {area.icon}
                  </Box>
                  <Box sx={{ minWidth: 0, flex: 1 }}>
                    <Typography variant="h6" component="h2">{area.title}</Typography>
                    <Typography variant="body2" color="text.secondary" sx={{ mt: 0.5 }}>{area.description}</Typography>
                  </Box>
                  <ChevronRightRoundedIcon color="action" aria-hidden="true" />
                </CardContent>
              </CardActionArea>
            </Card>
          ))}
        </Box>
      </Stack>
    </AdminAccess>
  );
}
