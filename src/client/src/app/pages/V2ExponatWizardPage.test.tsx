import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { V2ExponatWizardPage } from './V2ExponatWizardPage';

const mocks = vi.hoisted(() => ({
  create: vi.fn(),
  update: vi.fn(),
  duplicate: vi.fn(),
  success: vi.fn(),
}));

vi.mock('../auth/AuthContext', () => ({
  useAuth: () => ({ user: { id: 1, username: 'admin', display_name: 'Admin', role: 'admin' } }),
}));
vi.mock('../hooks/useToast', () => ({
  useToast: () => ({ success: mocks.success, error: vi.fn(), info: vi.fn() }),
}));
vi.mock('../api/wizard', async () => {
  const item = (id: number, code: string, bezeichnung: string, children?: unknown[]) => ({ id, code, bezeichnung, sortierung: id, children });
  const catalogs: Record<string, unknown[]> = {
    zuordnungen: [item(2, 'uniformierung', 'Uniformierung')],
    epochen: [item(10, 'ep_1945_2005', '1945–2005', [item(11, 'ep_1970er', '1970er Jahre')])],
    standorte: [item(20, 'st_bregenz', 'Bregenz LPD')],
    herkunftsarten: [item(30, 'hk_schenkung', 'Schenkung')],
    zustaende: [item(40, 'zu_gut', 'Gut')],
    zustandsanmerkungen: [],
    verfuegbarkeiten: [],
    schaetzer: [],
    abzeichentraeger: [item(50, 'tr_kragen', 'Kragen')],
    verwendungsgruppen: [item(60, 'vg_dienstfuehrung', 'Dienstführung')],
  };
  return {
    createV2ExhibitDraft: mocks.create,
    duplicateV2Exhibit: mocks.duplicate,
    updateV2Exhibit: mocks.update,
    listAktenplan: vi.fn(() => Promise.resolve([])),
    listWizardCatalog: vi.fn((resource: string) => Promise.resolve(catalogs[resource] ?? [])),
    listWizardChildren: vi.fn((parent: string) => {
      if (parent === 'zuordnungen') return Promise.resolve([item(4, 'dt_dienstgradabzeichen', 'Dienstgradabzeichen')]);
      if (parent === 'verwendungsgruppen') return Promise.resolve([item(70, 'dg_bezinsp', 'BezInsp')]);
      if (parent === 'standorte') return Promise.resolve([item(21, 'raum_depot', 'Depot')]);
      if (parent === 'raeume') return Promise.resolve([item(22, 'ablage_kasten', 'Kasten/Vitrine')]);
      return Promise.resolve([]);
    }),
  };
});

async function selectOption(user: ReturnType<typeof userEvent.setup>, label: string, option: string) {
  const field = screen.getByRole('combobox', { name: new RegExp(`^${label}(?: \\*)?$`) });
  await user.click(field);
  await user.click(await screen.findByRole('option', { name: option }));
  expect(field).toHaveTextContent(option);
}

describe('V2ExponatWizardPage', () => {
  beforeEach(() => {
    sessionStorage.clear();
    mocks.create.mockReset().mockResolvedValue({
      id: 99,
      objektnummer: 'EXP-2026-0001',
      detailtyp_id: 4,
      detailtyp_code: 'dt_dienstgradabzeichen',
      version: 1,
      erfassungs_status: 'entwurf',
    });
    mocks.update.mockReset().mockResolvedValue({
      id: 99,
      objektnummer: 'EXP-2026-0001',
      detailtyp_id: 4,
      detailtyp_code: 'dt_dienstgradabzeichen',
      version: 2,
      erfassungs_status: 'abgeschlossen',
    });
    mocks.duplicate.mockReset().mockResolvedValue({
      id: 100,
      objektnummer: 'EXP-2026-0002',
      detailtyp_id: 4,
      detailtyp_code: 'dt_dienstgradabzeichen',
      version: 1,
      erfassungs_status: 'entwurf',
      standort_id: 20,
      raum_id: 21,
      ablage_id: 22,
      ablage_fach: '3',
      herkunftsart_id: 30,
      epoche_ids: [11],
    });
  });

  it('erfasst das Dienstgradabzeichen-Beispiel über drei abhängige Schritte', async () => {
    const user = userEvent.setup();
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(
      <MemoryRouter>
        <QueryClientProvider client={queryClient}>
          <V2ExponatWizardPage />
        </QueryClientProvider>
      </MemoryRouter>,
    );

    const listKey = ['exponate', 'status=entwurf'];
    queryClient.setQueryData(listKey, []);
    await selectOption(user, 'Zuordnung', 'Uniformierung');
    expect(await screen.findByText('Detailtyp automatisch: Dienstgradabzeichen')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Entwurf anlegen und weiter' }));
    expect(mocks.create).toHaveBeenCalledWith(4);
    expect(queryClient.getQueryState(listKey)?.isInvalidated).toBe(true);

    await selectOption(user, 'Träger', 'Kragen');
    await selectOption(user, 'Verwendungsgruppe', 'Dienstführung');
    await user.keyboard('{Escape}');
    await selectOption(user, 'Dienstgrad', 'BezInsp');
    await user.keyboard('{Escape}');
    await user.click(screen.getByRole('button', { name: 'Weiter' }));

    await user.type(screen.getByRole('textbox', { name: /^Bezeichnung/ }), 'Dienstgradabzeichen Kragen BezInsp');
    await selectOption(user, 'Epochen', '1945–2005 › 1970er Jahre');
    await user.keyboard('{Escape}');
    await selectOption(user, 'Standort', 'Bregenz LPD');
    await selectOption(user, 'Raum', 'Depot');
    await selectOption(user, 'Ablage', 'Kasten/Vitrine');
    await user.type(screen.getByLabelText('Fach/Schublade'), '3');
    await selectOption(user, 'Herkunft', 'Schenkung');
    await selectOption(user, 'Zustand', 'Gut');
    await user.click(screen.getByRole('button', { name: 'Speichern & abschließen' }));

    expect(mocks.update).toHaveBeenCalledWith(99, expect.objectContaining({
      version: 1,
      bezeichnung: 'Dienstgradabzeichen Kragen BezInsp',
      epoche_ids: [11],
      standort_id: 20,
      raum_id: 21,
      ablage_id: 22,
      ablage_fach: '3',
      herkunftsart_id: 30,
      zustand_id: 40,
      verwendungsgruppe_ids: [60],
      dienstgrad_ids: [70],
      detail: { traeger_id: 50, ist_paar: true, seite: null },
      erfassungs_status: 'abgeschlossen',
    }));
    expect(await screen.findByText(/EXP-2026-0001 wurde als abgeschlossen gespeichert/)).toBeInTheDocument();
    queryClient.setQueryData(listKey, []);
    await user.click(screen.getByRole('button', { name: 'Weiteres gleichartiges Exponat erfassen' }));
    expect(mocks.duplicate).toHaveBeenCalledWith(99);
    expect(await screen.findByText(/EXP-2026-0002 · Dienstgradabzeichen/)).toBeInTheDocument();
    expect(queryClient.getQueryState(listKey)?.isInvalidated).toBe(true);
    expect(screen.getByRole('button', { name: 'Weiter' })).toBeDisabled();

    // Die Serienerfassung uebernimmt Werte - und sagt es. Frueher tat das
    // still auch jede normale Neuerfassung ueber eine Sitzungs-Vorbelegung.
    await selectOption(user, 'Träger', 'Kragen');
    await selectOption(user, 'Verwendungsgruppe', 'Dienstführung');
    await user.keyboard('{Escape}');
    await selectOption(user, 'Dienstgrad', 'BezInsp');
    await user.keyboard('{Escape}');
    await user.click(screen.getByRole('button', { name: 'Weiter' }));
    expect(await screen.findByText(/Aus dem vorigen Exponat übernommen/)).toBeInTheDocument();
    expect(screen.getByRole('textbox', { name: 'Fach/Schublade' })).toHaveValue('3');

    await user.click(screen.getByRole('button', { name: 'Verwerfen' }));
    expect(screen.getByRole('textbox', { name: 'Fach/Schublade' })).toHaveValue('');
    expect(screen.queryByText(/Aus dem vorigen Exponat übernommen/)).not.toBeInTheDocument();
    // Grosszuegig bemessen: Der Test klickt durch drei Schritte mit jeweils
    // nachgeladenen Katalogen und braucht auf einer unbelasteten Maschine rund
    // 17 Sekunden. Unter Last - etwa waehrend parallel die Integrationstests
    // laufen - reichten 25 Sekunden nicht, und der Test schlug zufaellig fehl.
    // Ein Test, der mal rot und mal gruen ist, sagt nichts mehr aus.
  }, 60_000);

  it('belegt eine normale Neuerfassung nicht aus der vorigen vor', async () => {
    const user = userEvent.setup();
    // Auch wenn eine frühere Sitzung etwas hinterlassen hat: Ein normales
    // "Neues Exponat" startet leer. Die Epoche ist ein Pflichtfeld -
    // vorbelegt sähe sie wie bereits erledigt aus.
    sessionStorage.setItem('v2_wizard_defaults', JSON.stringify({
      standortId: '20', herkunftsartId: '30', epocheIds: [11],
    }));
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(
      <MemoryRouter>
        <QueryClientProvider client={queryClient}>
          <V2ExponatWizardPage />
        </QueryClientProvider>
      </MemoryRouter>,
    );

    await selectOption(user, 'Zuordnung', 'Uniformierung');
    await user.click(screen.getByRole('button', { name: 'Entwurf anlegen und weiter' }));
    await selectOption(user, 'Träger', 'Kragen');
    await selectOption(user, 'Verwendungsgruppe', 'Dienstführung');
    await user.keyboard('{Escape}');
    await selectOption(user, 'Dienstgrad', 'BezInsp');
    await user.keyboard('{Escape}');
    await user.click(screen.getByRole('button', { name: 'Weiter' }));

    expect(screen.queryByText(/Aus dem vorigen Exponat übernommen/)).not.toBeInTheDocument();
    expect(screen.getByRole('textbox', { name: 'Fach/Schublade' })).toHaveValue('');
    expect(screen.getByRole('combobox', { name: /^Epochen/ })).not.toHaveTextContent('1970er Jahre');
  }, 20_000);

  it('setzt die Bezeichnung auf Knopfdruck aus den Fachdaten zusammen', async () => {
    const user = userEvent.setup();
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(
      <MemoryRouter>
        <QueryClientProvider client={queryClient}>
          <V2ExponatWizardPage />
        </QueryClientProvider>
      </MemoryRouter>,
    );

    await selectOption(user, 'Zuordnung', 'Uniformierung');
    await user.click(screen.getByRole('button', { name: 'Entwurf anlegen und weiter' }));
    await selectOption(user, 'Träger', 'Kragen');
    await selectOption(user, 'Verwendungsgruppe', 'Dienstführung');
    await user.keyboard('{Escape}');
    await selectOption(user, 'Dienstgrad', 'BezInsp');
    await user.keyboard('{Escape}');
    await user.click(screen.getByRole('button', { name: 'Weiter' }));

    const feld = screen.getByRole('textbox', { name: /^Bezeichnung/ });
    expect(feld).toHaveValue('');

    // Die Bezeichnung steht bewusst am Ende der Maske: der Vorschlag greift je
    // nach Detailtyp auf Epoche, Modell und die interne Anmerkung zu, und die
    // sind weiter oben erst noch auszufuellen.
    const anmerkung = screen.getByRole('textbox', { name: /^Interne Anmerkung/ });
    expect(anmerkung.compareDocumentPosition(feld) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    // Vorlage fuer dt_dienstgradabzeichen: Dienstgrad, Traeger
    expect(await screen.findByText('Vorschlag aus den Fachdaten: BezInsp, Kragen')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Vorschlag übernehmen' }));
    expect(feld).toHaveValue('BezInsp, Kragen');
    // Uebernommen: kein zweiter Klick noetig.
    expect(screen.getByRole('button', { name: 'Vorschlag ersetzen' })).toBeDisabled();

    // Der Erfasser behaelt das letzte Wort.
    await user.clear(feld);
    await user.type(feld, 'Kappe von Kommandant Müller');
    expect(feld).toHaveValue('Kappe von Kommandant Müller');
    expect(screen.getByRole('button', { name: 'Vorschlag ersetzen' })).toBeEnabled();
  }, 15_000);
});
