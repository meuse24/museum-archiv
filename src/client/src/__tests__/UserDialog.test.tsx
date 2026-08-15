import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useForm } from 'react-hook-form';
import { describe, expect, it, vi } from 'vitest';

import type { User } from '../app/api/types';
import { UserDialog, type UserFormValues } from '../app/pages/admin/UserDialog';

type RenderOptions = {
  selectedUser: User | null;
  onCancel?: () => void;
  onSubmit?: (values: UserFormValues) => void;
};

const renderDialog = ({ selectedUser, onCancel, onSubmit }: RenderOptions) => {
  const handleCancel = onCancel ?? vi.fn();
  const handleSubmit = onSubmit ?? vi.fn();

  const Wrapper = () => {
    const form = useForm<UserFormValues>({
      defaultValues: {
        username: selectedUser?.username ?? '',
        email: selectedUser?.email ?? '',
        display_name: selectedUser?.display_name ?? '',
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
        selectedUser={selectedUser}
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
    await user.type(screen.getByLabelText('E-Mail-Adresse'), 'alice@example.at');
    await user.click(screen.getByRole('button', { name: 'Speichern' }));

    await waitFor(() => {
      expect(handleSubmit).toHaveBeenCalledWith({ username: 'alice', email: 'alice@example.at', display_name: '', role: 'erfasser', active: true });
    });
  });

  it('renders edit mode with disabled username', () => {
    renderDialog({ selectedUser: { id: 3, username: 'bob', email: 'bob@example.at', display_name: 'Bob', role: 'admin', active: true, email_verified: true, password_set: true } });

    expect(screen.getByText('Benutzer bearbeiten (#3)')).toBeInTheDocument();
    expect(screen.getByLabelText('Benutzername')).toBeDisabled();
    expect(screen.getByLabelText('E-Mail-Adresse')).toHaveValue('bob@example.at');
    expect(screen.queryByLabelText(/Passwort/)).not.toBeInTheDocument();
  });

  it('calls onCancel when cancelled', async () => {
    const user = userEvent.setup();
    const onCancel = vi.fn();

    renderDialog({ selectedUser: null, onCancel });

    await user.click(screen.getByRole('button', { name: 'Abbrechen' }));

    expect(onCancel).toHaveBeenCalledTimes(1);
  });
});
