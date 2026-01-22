import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

import { DeleteUserDialog } from '../app/pages/admin/DeleteUserDialog';

describe('DeleteUserDialog', () => {
  it('renders username and confirms deletion', async () => {
    const user = userEvent.setup();
    const onConfirm = vi.fn();

    render(<DeleteUserDialog open pending={false} username="tester" onCancel={vi.fn()} onConfirm={onConfirm} />);

    expect(screen.getByText(/tester/)).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: /L.schen/i }));

    expect(onConfirm).toHaveBeenCalledTimes(1);
  });

  it('disables delete button while pending', async () => {
    render(<DeleteUserDialog open pending username="tester" onCancel={vi.fn()} onConfirm={vi.fn()} />);

    const deleteButton = screen.getByRole('button', { name: /L.schen/i });

    await waitFor(() => {
      expect(deleteButton).toBeDisabled();
    });
    await waitFor(() => {
      expect(deleteButton).toHaveTextContent(/L.schen\.\.\./i);
    });
  });

  it('calls onCancel when cancelled', async () => {
    const user = userEvent.setup();
    const onCancel = vi.fn();

    render(<DeleteUserDialog open pending={false} username="tester" onCancel={onCancel} onConfirm={vi.fn()} />);

    await user.click(screen.getByRole('button', { name: 'Abbrechen' }));

    expect(onCancel).toHaveBeenCalledTimes(1);
  });
});
