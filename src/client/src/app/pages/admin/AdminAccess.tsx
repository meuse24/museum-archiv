import { Alert } from '@mui/material';
import type { ReactNode } from 'react';

import { useAuth } from '../../auth/AuthContext';

export function AdminAccess({ children }: { children: ReactNode }) {
  const { user } = useAuth();

  if (!user) return <Alert severity="warning">Nicht angemeldet.</Alert>;
  if (user.role !== 'admin') return <Alert severity="error">Nur für Admins sichtbar.</Alert>;

  return children;
}
