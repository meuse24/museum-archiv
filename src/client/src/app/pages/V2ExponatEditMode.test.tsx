import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { V2ExponatWizardPage } from './V2ExponatWizardPage';
import { ApiError } from '../../lib/api';

const mocks = vi.hoisted(() => ({
  formular: vi.fn(), catalog: vi.fn(), children: vi.fn(), update: vi.fn(),
  create: vi.fn(), duplicate: vi.fn(), aktenplan: vi.fn(), error: vi.fn(), success: vi.fn(),
}));

vi.mock('../hooks/useToast', () => ({ useToast: () => ({ error: mocks.error, success: mocks.success, info: vi.fn() }) }));
vi.mock('../auth/AuthContext', () => ({ useAuth: () => ({ user: { id: 1, username: 'test', role: 'admin' } }) }));
vi.mock('../api/exponate', () => ({ getExponatFormular: mocks.formular }));
vi.mock('../api/wizard', () => ({
  listWizardCatalog: mocks.catalog,
  listWizardChildren: mocks.children,
  updateV2Exhibit: mocks.update,
  createV2ExhibitDraft: mocks.create,
  duplicateV2Exhibit: mocks.duplicate,
  listAktenplan: mocks.aktenplan,
}));

const record = {
  id: 42,
  objektnummer: 'EXP-2026-0042',
  bezeichnung: 'Handbuch der Gendarmerie',
  zuordnung_id: 3,
  detailtyp_id: 9,
  detailtyp_code: 'dt_buch',
  standort_id: 1,
  raum_id: null,
  ablage_id: null,
  ablage_fach: null,
  verfuegbarkeit_id: null,
  herkunftsart_id: 2,
  herkunft_name: 'Nachlass Muster',
  herkunft_jahr: 1997,
  herkunft_akte: 'AZ 12/1997',
  zustand_id: 1,
  ist_versichert: '1',
  modell: null,
  besonderheit: null,
  anmerkung: null,
  erfassungs_status: 'abgeschlossen' as const,
  version: 4,
  detail: { werktitel: 'Ursprungstitel', autor: 'Muster, Anton', erscheinungsjahr: 1954, auflage: null, sachzuordnung_id: null },
  epoche_ids: [5],
  zustandsanmerkung_ids: [],
  verwendungsgruppe_ids: [],
  ausruestungsart_ids: [],
  darstellung_ids: [],
  dienstgrad_ids: [],
  wert: { betrag_eur: '275.50', bewertungsjahr: 2025, schaetzer_id: null, anmerkung: null },
};

function renderEdit() {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <MemoryRouter initialEntries={['/exponate/42/bearbeiten']}>
      <QueryClientProvider client={queryClient}>
        <Routes><Route path="/exponate/:id/bearbeiten" element={<V2ExponatWizardPage />} /></Routes>
      </QueryClientProvider>
    </MemoryRouter>,
  );
}

describe('V2ExponatWizardPage im Bearbeitungsmodus', () => {
  beforeEach(() => {
    Object.values(mocks).forEach((mock) => mock.mockReset());
    mocks.formular.mockResolvedValue(record);
    mocks.catalog.mockResolvedValue([]);
    mocks.children.mockResolvedValue([{ id: 9, code: 'dt_buch', bezeichnung: 'Buch', sortierung: 10 }]);
    mocks.update.mockResolvedValue({ ...record, version: 5 });
    mocks.aktenplan.mockResolvedValue([]);
  });

  it('startet bei den Detaildaten und füllt sie aus dem gespeicherten Datensatz', async () => {
    renderEdit();
    expect(await screen.findByText(/Exponat bearbeiten/)).toBeInTheDocument();
    expect(await screen.findByDisplayValue('Ursprungstitel')).toBeInTheDocument();
    expect(screen.getByDisplayValue('Muster, Anton')).toBeInTheDocument();
    expect(screen.getByDisplayValue('1954')).toBeInTheDocument();
  });

  it('zeigt einen abgelehnten Abschluss auch als Overlay, nicht nur oben im Formular', async () => {
    const user = userEvent.setup({ delay: null });
    // Der Speichern-Knopf steht am Seitenende. Eine Meldung, die nur am
    // Seitenanfang erscheint, liegt beim Absenden ausserhalb des Bildes.
    mocks.update.mockRejectedValue(new ApiError('incomplete_exhibit', 422, {
      error: 'incomplete_exhibit',
      fields: ['Bezeichnung', 'Standort', 'Zustand'],
    }));
    renderEdit();
    await screen.findByDisplayValue('Ursprungstitel');
    await user.click(screen.getByRole('button', { name: 'Weiter' }));
    await screen.findByDisplayValue('Handbuch der Gendarmerie');

    await user.click(screen.getByRole('button', { name: 'Speichern & abschließen' }));

    const meldung = 'Fehlende Angaben: Bezeichnung, Standort, Zustand';
    await waitFor(() => expect(mocks.error).toHaveBeenCalledWith(meldung, 12000));
    // Zusaetzlich bleibt sie im Formular stehen, solange sie gilt.
    expect(await screen.findByText(meldung)).toBeInTheDocument();
  }, 20000);

  it('schickt beim Speichern die gelesene Version mit und legt keine zweite Bewertung an', async () => {
    const user = userEvent.setup({ delay: null });
    renderEdit();
    await screen.findByDisplayValue('Ursprungstitel');

    await user.click(screen.getByRole('button', { name: 'Weiter' }));
    expect(await screen.findByDisplayValue('Handbuch der Gendarmerie')).toBeInTheDocument();
    expect(screen.getByLabelText('Vorbesitzer/Geber')).toHaveValue('Nachlass Muster');
    expect(screen.getByLabelText('Herkunftsjahr')).toHaveValue(1997);
    expect(screen.getByLabelText('Herkunftsakte')).toHaveValue('AZ 12/1997');

    await user.click(screen.getByRole('button', { name: 'Als Entwurf speichern' }));
    await waitFor(() => expect(mocks.update).toHaveBeenCalled());

    const [id, payload] = mocks.update.mock.calls[0];
    expect(id).toBe(42);
    expect(payload.version).toBe(4);
    expect(payload.bezeichnung).toBe('Handbuch der Gendarmerie');
    expect(payload.ist_versichert).toBe(true);
    expect(payload.epoche_ids).toEqual([5]);
    expect(payload.detail.werktitel).toBe('Ursprungstitel');
    // Herkunftsdetails muessen aus der Maske zurueckkommen, sonst sind sie
    // zwar gespeichert, aber nicht mehr korrigierbar.
    expect(payload.herkunft_name).toBe('Nachlass Muster');
    expect(payload.herkunft_jahr).toBe(1997);
    expect(payload.herkunft_akte).toBe('AZ 12/1997');
    // Eine vorhandene Bewertung darf beim Bearbeiten nicht erneut in die
    // Historie geschrieben werden.
    expect(payload.wert).toBeUndefined();
  }, 20000);
});
