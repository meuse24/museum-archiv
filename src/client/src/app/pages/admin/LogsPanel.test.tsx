import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { ladeBetriebsprotokoll } from '../../api/wartung';
import { LogsPanel } from './LogsPanel';

vi.mock('../../api/wartung', async (importOriginal) => {
  const original = await importOriginal<typeof import('../../api/wartung')>();
  return { ...original, ladeBetriebsprotokoll: vi.fn() };
});

function renderPanel() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(<QueryClientProvider client={client}><LogsPanel /></QueryClientProvider>);
}

describe('LogsPanel', () => {
  beforeEach(() => vi.clearAllMocks());

  it('zeigt den deaktivierten Leerzustand als normalen Zustand', async () => {
    vi.mocked(ladeBetriebsprotokoll).mockResolvedValue({
      logging: { enabled: false, readable: false, writable: false, size_bytes: 0, last_event_at: null, retention_days: 30, last_write_failed: false },
      events: [],
    });
    renderPanel();
    expect(await screen.findByText('Logging ist deaktiviert.')).toBeInTheDocument();
    expect(screen.getByText('Keine protokollierten Ereignisse')).toBeInTheDocument();
  });

  it('zeigt bereinigte Ereignisse und kopiert die Request-ID', async () => {
    const writeText = vi.fn().mockResolvedValue(undefined);
    Object.defineProperty(navigator, 'clipboard', { configurable: true, value: { writeText } });
    vi.mocked(ladeBetriebsprotokoll).mockResolvedValue({
      logging: { enabled: true, readable: true, writable: true, size_bytes: 1234, last_event_at: '2026-08-21T12:34:56Z', retention_days: 30, last_write_failed: false },
      events: [
        { ts: '2026-08-21T12:34:56Z', level: 'error', event: 'internal_server_error', request_id: 'abcdefghijklmnop', method: 'POST', route: '/api/v1/exponate', status: 500 },
        { ts: '2026-08-21T12:35:56Z', level: 'info', event: 'future_maintenance_event', request_id: 'future-event' },
      ],
    });
    renderPanel();
    expect(await screen.findByText('Interner Serverfehler')).toBeInTheDocument();
    expect(screen.getByText('future maintenance event')).toBeInTheDocument();
    expect(screen.queryByText(/Stacktrace/i)).toBeInTheDocument();
    await userEvent.click(screen.getAllByRole('button', { name: 'Request-ID kopieren' })[0]);
    expect(writeText).toHaveBeenCalledWith('abcdefghijklmnop');

    await userEvent.click(screen.getByRole('button', { name: 'Details' }));
    const dialog = screen.getByRole('dialog', { name: 'Fehlerdetails' });
    expect(within(dialog).getByText(/unerwarteten internen Fehler/)).toBeInTheDocument();
    expect(within(dialog).getByText(/Aktion einmal wiederholen/)).toBeInTheDocument();
    expect(within(dialog).getByText('abcdefghijklmnop')).toBeInTheDocument();
    expect(within(dialog).queryByText(/Exception|SQL-Text:/)).not.toBeInTheDocument();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Request-ID kopieren' }));
    expect(writeText).toHaveBeenLastCalledWith('abcdefghijklmnop');
  });

  it('kapselt einen API-Fehler', async () => {
    vi.mocked(ladeBetriebsprotokoll).mockRejectedValue(new Error('offline'));
    renderPanel();
    expect(await screen.findByText(/übrige Adminbereich bleibt verfügbar/)).toBeInTheDocument();
  });
});
