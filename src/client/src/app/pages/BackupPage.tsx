import { Stack } from '@mui/material';

import { AdminAccess } from './admin/AdminAccess';
import { AdminBackLink } from './admin/AdminBackLink';
import { BackupPanel } from './admin/BackupPanel';

export function BackupPage() {
  return (
    <AdminAccess>
      <Stack spacing={{ xs: 2, md: 2.5 }}>
        <AdminBackLink />
        <BackupPanel headingLevel="h1" />
      </Stack>
    </AdminAccess>
  );
}
