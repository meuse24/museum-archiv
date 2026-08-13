import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useForm } from 'react-hook-form';
import { describe, expect, it, vi } from 'vitest';

import type { User } from '../app/api/types';
import { UserDialog } from '../app/pages/admin/UserDialog';

type RenderOptions = {
  selectedUser: User | null;
  onCancel?: () => void;
  onSubmit?: (values: { username: string; display_name: string; password?: string; role: 'erfasser' | 'admin'; active: boolean }) => void;
};

const renderDialog = ({ selectedUser, onCancel, onSubmit }: RenderOptions) => {
  const handleCancel = onCancel ?? vi.fn();
  const handleSubmit = onSubmit ?? vi.fn();

  const Wrapper = () => {
    const form = useForm<{ username: string; display_name: string; password?: string; role: 'erfasser' | 'admin'; active: boolean }>({
      defaultValues: {
        username: selectedUser?.username ?? '',
        display_name: selectedUser?.display_name ?? '',
        password: '',
        role: 'erfasser',
        active: selectedUser?.active ?? true,
      },
    });

    return (
      <UserDialog
        form={form}
        onCancel={handleCancel}
        onSubmit={handleSubmit}
        open
        policyMessage=""
        selectedUser={selectedUser}
        showPasswordMeter={false}
        strengthColor="green"
        strengthLabel="gut"
        strengthPercent={60}
        submitBusy={false}
      />
    );
  };

  return { ...render(<Wrapper />), handleCancel, handleSubmit };
};

describe('UserDialog', () => {
  it('submits values in create mode', async () => {
    const user = userEvent.setup();
    const { handleSubmit } = renderDialog({ selectedUser: null });

    expect(screen.getByText('Neuer Benutzer')).toBeInTheDocument();

    await user.type(screen.getByLabelText('Benutzername'), 'alice');
    await user.type(screen.getByLabelText('Passwort'), 'secret');
    await user.click(screen.getByRole('button', { name: 'Speichern' }));

    await waitFor(() => {
      expect(handleSubmit).toHaveBeenCalledWith({ username: 'alice', display_name: '', password: 'secret', role: 'erfasser', active: true });
    });
  });

  it('renders edit mode with disabled username', () => {
    renderDialog({ selectedUser: { id: 3, username: 'bob', display_name: 'Bob', role: 'admin', active: true } });

    expect(screen.getByText('Benutzer bearbeiten (#3)')).toBeInTheDocument();
    expect(screen.getByLabelText('Benutzername')).toBeDisabled();
    expect(screen.getByLabelText('Passwort (optional)')).toBeInTheDocument();
  });

  it('calls onCancel when cancelled', async () => {
    const user = userEvent.setup();
    const onCancel = vi.fn();

    renderDialog({ selectedUser: null, onCancel });

    await user.click(screen.getByRole('button', { name: 'Abbrechen' }));

    expect(onCancel).toHaveBeenCalledTimes(1);
  });
});
