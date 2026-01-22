import { render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { NetworkStatusProvider } from '../app/components/NetworkStatusProvider';
import { NetworkStatusBanner } from '../app/components/NetworkStatusBanner';
import { apiFetch } from '../lib/api';

vi.mock('../lib/api', () => ({
  apiFetch: vi.fn(),
  ApiError: class ApiError extends Error {
    status: number;
    payload: unknown;

    constructor(message: string, status: number, payload: unknown) {
      super(message);
      this.status = status;
      this.payload = payload;
    }
  },
}));

const apiFetchMock = vi.mocked(apiFetch);
const originalOnline = navigator.onLine;

const renderBanner = () =>
  render(
    <NetworkStatusProvider>
      <NetworkStatusBanner />
    </NetworkStatusProvider>
  );

describe('NetworkStatusBanner', () => {
  beforeEach(() => {
    apiFetchMock.mockReset();
  });

  afterEach(() => {
    Object.defineProperty(navigator, 'onLine', { value: originalOnline, configurable: true });
  });

  it('shows offline message when browser is offline', () => {
    Object.defineProperty(navigator, 'onLine', { value: false, configurable: true });
    apiFetchMock.mockResolvedValue(undefined);

    renderBanner();

    expect(screen.getByText('Verbindung unterbrochen')).toBeInTheDocument();
    expect(screen.getByText(/Keine Internetverbindung/)).toBeInTheDocument();
  });

  it('shows server unreachable message when backend check fails', async () => {
    Object.defineProperty(navigator, 'onLine', { value: true, configurable: true });
    apiFetchMock.mockRejectedValue(new Error('boom'));

    renderBanner();

    await waitFor(() => {
      expect(screen.getByText(/Server nicht erreichbar/)).toBeInTheDocument();
    });
  });
});
