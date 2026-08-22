import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { V2ExponatDetailPage } from './V2ExponatDetailPage';
import { encodeExponatCode } from '../../lib/exponatCode';

const mocks = vi.hoisted(() => ({
  ansicht: vi.fn(), remove: vi.fn(), canvas: vi.fn(), download: vi.fn(),
  success: vi.fn(), error: vi.fn(),
}));

vi.mock('../hooks/useToast', () => ({ useToast: () => ({ success: mocks.success, error: mocks.error, info: vi.fn() }) }));
vi.mock('../auth/AuthContext', () => ({ useAuth: () => ({ user: { id: 1, username: 'admin', role: 'admin' } }) }));
vi.mock('../api/hooks', () => ({ useExponatAnsicht: mocks.ansicht }));
vi.mock('../api/exponate', () => ({ deleteExponat: mocks.remove }));
vi.mock('../../lib/qrLabel', () => ({ createQrLabelCanvas: mocks.canvas, downloadCanvasPng: mocks.download }));

const ansicht = {
  id: 42, objektnummer: 'EXP-2026-0042', bezeichnung: 'Ehrenzeichen', zuordnung: 'Ehren/Abzeichen',
  detailtyp: 'Ehren/Abzeichen', detailtyp_code: 'dt_abzeichen', modell: null, standort: 'Bregenz LPD',
  raum: null, ablage: null, ablage_fach: null, verfuegbarkeit: null, herkunftsart: null,
  herkunft_name: null, herkunft_jahr: null, herkunft_akte: null, zustand: 'Gut', ist_versichert: null,
  besonderheit: 'Verliehen 1954.', anmerkung: null, erfassungs_status: 'abgeschlossen' as const,
  version: 3, created_at: '2026-08-13 10:00:00', updated_at: '2026-08-13 10:00:00',
  erfasst_von: 'Administrator', geaendert_von: 'Administrator',
  detailfelder: [], mehrfachfelder: [], wert: null, beilagen: [],
};

function renderPage() {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <MemoryRouter initialEntries={['/exponate/42']}>
      <QueryClientProvider client={queryClient}>
        <Routes><Route path="/exponate/:id" element={<V2ExponatDetailPage />} /></Routes>
      </QueryClientProvider>
    </MemoryRouter>,
  );
}

describe('V2ExponatDetailPage', () => {
  beforeEach(() => {
    Object.values(mocks).forEach((mock) => mock.mockReset());
    mocks.ansicht.mockReturnValue({ data: ansicht, isLoading: false, isError: false });
    mocks.canvas.mockResolvedValue({} as HTMLCanvasElement);
    mocks.download.mockResolvedValue('downloaded');
  });

  it('bezeichnet den öffentlichen Text auch in der Detailansicht einheitlich', () => {
    renderPage();
    expect(screen.getByText('Beschreibung (Text Besucherseite)')).toBeInTheDocument();
    expect(screen.getByText('Verliehen 1954.')).toBeInTheDocument();
  });

  it('führt zur Besucherseite mit dem öffentlichen Code', () => {
    renderPage();
    const link = screen.getByRole('link', { name: 'Besucherseite' });
    // Der Code ist dieselbe Kodierung, die die öffentliche Route erwartet.
    expect(link).toHaveAttribute('href', `/exponat?code=${encodeExponatCode(42)}`);
    expect(link).toHaveAttribute('target', '_blank');
  });

  it('erzeugt das QR-Etikett aus Objektnummer und Bezeichnung', async () => {
    const user = userEvent.setup({ delay: null });
    renderPage();

    await user.click(screen.getByRole('button', { name: 'QR-Code PNG' }));

    await waitFor(() => expect(mocks.canvas).toHaveBeenCalled());
    const argumente = mocks.canvas.mock.calls[0][0];
    expect(argumente.url).toContain(`exponat?code=${encodeExponatCode(42)}`);
    expect(argumente.title).toBe('Ehrenzeichen');
    // Auf dem Etikett steht die Objektnummer, nicht die interne ID: Der
    // Aufkleber muss dieselbe Nummer tragen wie das Objekt selbst.
    expect(argumente.reference).toBe('EXP-2026-0042');
    expect(argumente.id).toBeUndefined();
    expect(mocks.download).toHaveBeenCalledWith(expect.anything(), 'EXP-2026-0042-qr.png');
  });

  it('meldet einen Fehlschlag beim QR-Code, statt still zu bleiben', async () => {
    const user = userEvent.setup({ delay: null });
    mocks.canvas.mockRejectedValue(new Error('kaputt'));
    renderPage();

    await user.click(screen.getByRole('button', { name: 'QR-Code PNG' }));
    await waitFor(() => expect(mocks.error).toHaveBeenCalledWith('QR-Code konnte nicht erzeugt werden.'));
  });
});
