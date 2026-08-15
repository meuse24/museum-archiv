import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { EmailVerificationPage, ForgotPasswordPage, InitialPasswordPage, PasswordResetPage } from '../app/pages/AuthRecoveryPages';
import { confirmEmailVerification, confirmInitialPassword, confirmPasswordReset, requestPasswordReset } from '../app/api/auth';
import { ApiError } from '../lib/api';

vi.mock('../app/api/auth', () => ({
  confirmEmailVerification: vi.fn(),
  confirmInitialPassword: vi.fn(),
  confirmPasswordReset: vi.fn(),
  requestEmailVerification: vi.fn(),
  requestPasswordReset: vi.fn(),
}));

describe('Auth recovery pages', () => {
  beforeEach(() => {
    vi.mocked(confirmInitialPassword).mockReset();
    vi.mocked(confirmPasswordReset).mockReset();
    vi.mocked(confirmEmailVerification).mockReset();
    vi.mocked(requestPasswordReset).mockReset();
  });

  it('requests a reset with a neutral success message', async () => {
    vi.mocked(requestPasswordReset).mockResolvedValue({ accepted: true });
    const user = userEvent.setup();
    render(<MemoryRouter><ForgotPasswordPage /></MemoryRouter>);
    await user.type(screen.getByLabelText(/^E-Mail-Adresse/), 'user@example.at');
    await user.click(screen.getByRole('button', { name: 'E-Mail anfordern' }));
    expect(requestPasswordReset).toHaveBeenCalledWith('user@example.at');
    expect(await screen.findByText(/Falls ein passendes Konto existiert/)).toBeInTheDocument();
  });

  it('shows request errors and allows another attempt', async () => {
    vi.mocked(requestPasswordReset)
      .mockRejectedValueOnce(new ApiError('rate_limited', 429, { error: 'rate_limited' }))
      .mockResolvedValueOnce({ accepted: true });
    const user = userEvent.setup();
    render(<MemoryRouter><ForgotPasswordPage /></MemoryRouter>);
    await user.type(screen.getByLabelText(/^E-Mail-Adresse/), 'user@example.at');
    await user.click(screen.getByRole('button', { name: 'E-Mail anfordern' }));
    expect(await screen.findByText(/Zu viele Anfragen/)).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'E-Mail anfordern' }));
    expect(await screen.findByText(/Falls ein passendes Konto existiert/)).toBeInTheDocument();
  });

  it('consumes the fragment token and sets the initial password', async () => {
    window.location.hash = '#token=einmalig&username=neuer.benutzer';
    vi.mocked(confirmInitialPassword).mockResolvedValue(undefined);
    const user = userEvent.setup();
    render(<MemoryRouter><InitialPasswordPage /></MemoryRouter>);
    expect(window.location.hash).toBe('');
    expect(screen.getByText(/Ihr Benutzername lautet/)).toHaveTextContent('neuer.benutzer');
    expect(screen.getByText(/Bewahren Sie Ihre Zugangsdaten sicher auf/)).toBeInTheDocument();
    await user.type(screen.getByLabelText(/^Neues Passwort/), 'abc12345');
    await user.type(screen.getByLabelText(/^Passwort wiederholen/), 'abc12345');
    await user.click(screen.getByRole('button', { name: 'Passwort speichern' }));
    await waitFor(() => expect(confirmInitialPassword).toHaveBeenCalledWith('einmalig', 'abc12345'));
    expect(await screen.findByText(/Passwort wurde gespeichert/)).toBeInTheDocument();
    expect(screen.getByText(/Passwort wurde gespeichert/)).toHaveTextContent('neuer.benutzer');
  });

  it('keeps a token after a transient confirmation error and retries it', async () => {
    window.location.hash = '#token=bleibt-im-state';
    vi.mocked(confirmInitialPassword)
      .mockRejectedValueOnce(new ApiError('rate_limited', 429, { error: 'rate_limited' }))
      .mockResolvedValueOnce(undefined);
    const user = userEvent.setup();
    render(<MemoryRouter><InitialPasswordPage /></MemoryRouter>);
    await user.type(screen.getByLabelText(/^Neues Passwort/), 'abc12345');
    await user.type(screen.getByLabelText(/^Passwort wiederholen/), 'abc12345');
    await user.click(screen.getByRole('button', { name: 'Passwort speichern' }));
    expect(await screen.findByText(/Zu viele Anfragen/)).toBeInTheDocument();
    expect(screen.getByLabelText(/^Neues Passwort/)).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Passwort speichern' }));
    await waitFor(() => expect(confirmInitialPassword).toHaveBeenLastCalledWith('bleibt-im-state', 'abc12345'));
    expect(await screen.findByText(/Passwort wurde gespeichert/)).toBeInTheDocument();
  });

  it('shows the username while resetting a password and after completion', async () => {
    window.location.hash = '#token=reset-token&username=bekannter.benutzer';
    vi.mocked(confirmPasswordReset).mockResolvedValue(undefined);
    const user = userEvent.setup();
    render(<MemoryRouter><PasswordResetPage /></MemoryRouter>);
    expect(screen.getByText(/Ihr Benutzername lautet/)).toHaveTextContent('bekannter.benutzer');
    await user.type(screen.getByLabelText(/^Neues Passwort/), 'abc12345');
    await user.type(screen.getByLabelText(/^Passwort wiederholen/), 'abc12345');
    await user.click(screen.getByRole('button', { name: 'Passwort speichern' }));
    await waitFor(() => expect(confirmPasswordReset).toHaveBeenCalledWith('reset-token', 'abc12345'));
    expect(await screen.findByText(/Passwort wurde gespeichert/)).toHaveTextContent('bekannter.benutzer');
  });

  it('shows the username after confirming an email address', async () => {
    window.location.hash = '#token=verify-token&username=bekannter.benutzer';
    vi.mocked(confirmEmailVerification).mockResolvedValue(undefined);
    render(<MemoryRouter><EmailVerificationPage /></MemoryRouter>);
    expect(await screen.findByText(/E-Mail-Adresse wurde bestätigt/)).toHaveTextContent('bekannter.benutzer');
    expect(screen.getByText(/Bewahren Sie Ihre Zugangsdaten sicher auf/)).toBeInTheDocument();
  });
});
