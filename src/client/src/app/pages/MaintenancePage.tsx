import { Stack } from '@mui/material';

import { AdminAccess } from './admin/AdminAccess';
import { AdminBackLink } from './admin/AdminBackLink';
import { WartungsPanel } from './admin/WartungsPanel';

export function MaintenancePage() {
  return (
    <AdminAccess>
      <Stack spacing={{ xs: 2, md: 2.5 }}>
        <AdminBackLink />
        <WartungsPanel headingLevel="h1" />
      </Stack>
    </AdminAccess>
  );
}
