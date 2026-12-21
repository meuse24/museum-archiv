import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { V2ValuationsPage } from './V2ValuationsPage';

const mocks = vi.hoisted(() => ({
  list: vi.fn(), create: vi.fn(), catalog: vi.fn(), error: vi.fn(), success: vi.fn(),
}));

vi.mock('../auth/AuthContext', () => ({ useAuth: () => ({ user: { role: 'admin' } }) }));
vi.mock('../hooks/useToast', () => ({ useToast: () => ({ error: mocks.error, success: mocks.success, info: vi.fn() }) }));
vi.mock('../api/reports', () => ({ listValuations: mocks.list, createValuation: mocks.create }));
vi.mock('../api/wizard', () => ({ listWizardCatalog: mocks.catalog }));

const valuation = (id: number, year: number, amount: number, current: boolean) => ({
  id, exponat_id: 42, betrag_eur: amount, bewertungsjahr: year, schaetzer_id: null,
  schaetzer_bezeichnung: null, anmerkung: null, erfasser: 'Museumsleitung',
  created_at: '2026-08-13 09:00:00', ist_aktuell: current,
});

function renderPage() {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <MemoryRouter initialEntries={['/exponate/42/werte']}>
      <QueryClientProvider client={queryClient}>
        <Routes><Route path="/exponate/:id/werte" element={<V2ValuationsPage />} /></Routes>
      </QueryClientProvider>
    </MemoryRouter>,
  );
}

describe('V2ValuationsPage', () => {
  beforeEach(() => {
    Object.values(mocks).forEach((mock) => mock.mockReset());
    mocks.list.mockResolvedValue([valuation(3, 2024, 400, true), valuation(1, 2010, 100, false)]);
    mocks.create.mockResolvedValue(valuation(4, 2026, 500, true));
    mocks.catalog.mockResolvedValue([{ id: 7, code: 'sch_extern', bezeichnung: 'Externer Gutachter', sortierung: 10 }]);
  });

  it('zeigt die Historie mit genau einer aktuellen Bewertung', async () => {
    renderPage();
    expect(await screen.findByText('2024')).toBeInTheDocument();
    expect(screen.getByText('2010')).toBeInTheDocument();
    expect(screen.getAllByText('aktuell')).toHaveLength(1);
  });

  it('legt eine neue Bewertung mit Betrag, Jahr, Schätzer und Anmerkung an', async () => {
    const user = userEvent.setup({ delay: null });
    renderPage();
    await screen.findByText('2024');

    await user.clear(screen.getByLabelText(/Betrag in Euro/));
    await user.type(screen.getByLabelText(/Betrag in Euro/), '1234,50');
    await user.clear(screen.getByLabelText(/Bewertungsjahr/));
    await user.type(screen.getByLabelText(/Bewertungsjahr/), '2026');
    await user.type(screen.getByLabelText('Anmerkung'), '  Neuschätzung  ');
    await user.click(screen.getByRole('button', { name: 'Bewertung hinzufügen' }));

    await waitFor(() => expect(mocks.create).toHaveBeenCalledWith(42, {
      betrag_eur: 1234.5,
      bewertungsjahr: 2026,
      schaetzer_id: null,
      anmerkung: 'Neuschätzung',
    }), { timeout: 10000 });
  }, 20000);

  it('blockiert das Absenden bei ungültigem Jahr', async () => {
    const user = userEvent.setup({ delay: null });
    renderPage();
    await screen.findByText('2024');

    await user.clear(screen.getByLabelText(/Bewertungsjahr/));
    await user.type(screen.getByLabelText(/Bewertungsjahr/), '1800');

    expect(screen.getByLabelText(/Bewertungsjahr/)).toHaveValue('1800');
    expect(screen.getByRole('button', { name: 'Bewertung hinzufügen' })).toBeDisabled();
    expect(screen.getByText('1900 bis 2200')).toBeInTheDocument();
  }, 20000);
});
