import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it, vi } from 'vitest';

import { AdminHeader } from '../app/pages/admin/AdminHeader';

const renderHeader = (props: { backupBusy: boolean; onFullBackup: () => void; onNewUser: () => void; onSqlBackup: () => void }) =>
  render(
    <MemoryRouter>
      <AdminHeader {...props} />
    </MemoryRouter>
  );

describe('AdminHeader', () => {
  it('calls onNewUser from the menu', async () => {
    const user = userEvent.setup();
    const onNewUser = vi.fn();

    renderHeader({
      backupBusy: false,
      onFullBackup: vi.fn(),
      onNewUser,
      onSqlBackup: vi.fn(),
    });

    await user.click(screen.getByLabelText('Admin-Aktionen'));
    await user.click(await screen.findByText('Neuer Benutzer'));

    expect(onNewUser).toHaveBeenCalledTimes(1);
  });

  it('disables backup actions while busy', async () => {
    const user = userEvent.setup();

    renderHeader({
      backupBusy: true,
      onFullBackup: vi.fn(),
      onNewUser: vi.fn(),
      onSqlBackup: vi.fn(),
    });

    await user.click(screen.getByLabelText('Admin-Aktionen'));
    const sqlBackup = await screen.findByText('SQL-Backup');
    const fullBackup = await screen.findByText('Vollbackup');

    expect(sqlBackup).toHaveAttribute('aria-disabled', 'true');
    expect(fullBackup).toHaveAttribute('aria-disabled', 'true');
  });
});
