import { Stack } from '@mui/material';

import { AdminAccess } from './admin/AdminAccess';
import { AdminBackLink } from './admin/AdminBackLink';
import { LogsPanel } from './admin/LogsPanel';

export function OperationsLogPage() {
  return (
    <AdminAccess>
      <Stack spacing={{ xs: 2, md: 2.5 }}>
        <AdminBackLink />
        <LogsPanel headingLevel="h1" />
      </Stack>
    </AdminAccess>
  );
}
