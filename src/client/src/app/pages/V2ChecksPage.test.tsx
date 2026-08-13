import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { V2ChecksPage } from './V2ChecksPage';

const mocks = vi.hoisted(() => ({ incomplete: vi.fn(), consistency: vi.fn() }));

vi.mock('../api/reports', () => ({
  getIncompleteReport: mocks.incomplete,
  getConsistencyReport: mocks.consistency,
}));

function renderPage() {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <MemoryRouter>
      <QueryClientProvider client={queryClient}><V2ChecksPage /></QueryClientProvider>
    </MemoryRouter>,
  );
}

describe('V2ChecksPage', () => {
  beforeEach(() => {
    Object.values(mocks).forEach((mock) => mock.mockReset());
    mocks.incomplete.mockResolvedValue({
      items: [{
        id: 5, objektnummer: 'EXP-2026-0005', bezeichnung: 'Tellerkappe', detailtyp: 'Kopfbedeckung',
        fehlende_felder: ['Standort', 'Epoche'], hinweise: ['kein Titelbild'],
      }],
      totalItems: 1,
    });
    mocks.consistency.mockResolvedValue({ items: [], totalItems: 0, nach_pruefung: [] });
  });

  it('listet fehlende Felder und Hinweise getrennt auf', async () => {
    renderPage();
    expect(await screen.findByText('EXP-2026-0005')).toBeInTheDocument();
    expect(screen.getByText('Standort')).toBeInTheDocument();
    expect(screen.getByText('Epoche')).toBeInTheDocument();
    expect(screen.getByText('kein Titelbild')).toBeInTheDocument();
  });

  it('meldet den leeren Konsistenzbefund als Normalzustand', async () => {
    const user = userEvent.setup();
    renderPage();
    await screen.findByText('EXP-2026-0005');

    await user.click(screen.getByRole('tab', { name: 'Konsistenz' }));
    expect(await screen.findByText('Keine Beanstandung. Das ist der Normalzustand.')).toBeInTheDocument();
  });

  it('übersetzt technische Prüfzweige in einen lesbaren Satz', async () => {
    const user = userEvent.setup();
    mocks.consistency.mockResolvedValue({
      items: [{
        exponat_id: 9, objektnummer: 'EXP-2026-0009',
        pruefung: 'raum_gehoert_nicht_zum_standort', befund: 'raum_id=3 liegt in standort_id=2',
      }],
      totalItems: 1,
      nach_pruefung: [{ pruefung: 'raum_gehoert_nicht_zum_standort', anzahl: 1 }],
    });
    renderPage();
    await screen.findByText('EXP-2026-0005');

    await user.click(screen.getByRole('tab', { name: 'Konsistenz' }));
    expect(await screen.findByText('Der Raum liegt in einem anderen Gebäude')).toBeInTheDocument();
    expect(screen.getByText('raum_id=3 liegt in standort_id=2')).toBeInTheDocument();
  });
});
