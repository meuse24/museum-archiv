import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import type { WizardCatalogItem } from '../api/wizard';
import { V2DetailFields } from './V2DetailFields';
import { DETAIL_TYPE_CODES, initialV2DetailState, MEHRFACHAUSWAHL_HINWEIS } from './v2DetailForm';

vi.mock('../api/wizard', () => ({
  listAktenplan: vi.fn(() => Promise.resolve([{ aktenzahl: 0, titel: 'Nicht zugeordnet', bemerkung: null }])),
  listWizardChildren: vi.fn(() => Promise.resolve([])),
  listWizardCatalog: vi.fn((resource: string) => Promise.resolve(resource === 'ausruestungsarten'
    ? [{ id: 1, code: 'ar_taschen', bezeichnung: 'Taschen', sortierung: 1, hat_unterart: 1 }]
    : [{ id: 1, code: resource === 'abzeichenarten' ? 'ab_funktionsabzeichen' : 'wert', bezeichnung: 'Wert', sortierung: 1 }])),
}));

const expectedControl: Record<string, string> = {
  dt_abzeichen: 'Art des Abzeichens', dt_uniform: 'Art', dt_kopfbedeckung: 'Art',
  dt_dienstgradabzeichen: 'Träger', dt_uniformzubehoer: 'Art des Zubehörs',
  dt_ausruestung: 'Ausrüstungsarten', dt_bewaffnung: 'Art der Waffe',
  dt_inventar: 'Art des Inventars', dt_buch: 'Titel des Buchs', dt_chronik: 'Dienststelle',
  dt_akte: 'Aktenplan', dt_foto: 'Farbfoto', dt_karte: 'Farbkarte',
  dt_zeitung: 'Erscheinungsjahr', dt_datentraeger: 'Art des Datenträgers',
};

function renderMask(code: string, overrides = {}) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  client.setQueryData(['wizard-detail-catalog', 'abzeichenarten'], [
    { id: 1, code: 'ab_funktionsabzeichen', bezeichnung: 'Funktionsabzeichen', sortierung: 1 },
  ]);
  client.setQueryData(['wizard-detail-catalog', 'ausruestungsarten'], [
    { id: 1, code: 'ar_taschen', bezeichnung: 'Taschen', sortierung: 1, hat_unterart: 1 },
  ]);
  const detailType: WizardCatalogItem = { id: 99, code, bezeichnung: code, sortierung: 1 };
  render(
    <QueryClientProvider client={client}>
      <V2DetailFields detailType={detailType} value={{ ...initialV2DetailState, ...overrides }} onChange={vi.fn()} />
    </QueryClientProvider>,
  );
}

afterEach(cleanup);

describe('V2DetailFields', () => {
  it.each(DETAIL_TYPE_CODES)('rendert eine definierte Maske für %s', (code) => {
    renderMask(code);
    expect(screen.queryByText('Für diesen Detailtyp ist keine Maske definiert.')).not.toBeInTheDocument();
    if (code === 'dt_fahrzeug') {
      expect(screen.getByText(/Fahrzeuge haben keine Detailtabelle/)).toBeInTheDocument();
    } else if (code === 'dt_papier_sonstiges' || code === 'dt_sonstiges') {
      expect(screen.getByText(/verpflichtende Beschreibung/)).toBeInTheDocument();
    } else {
      expect(screen.getByLabelText(new RegExp(`^${expectedControl[code]}`))).toBeInTheDocument();
    }
  });

  it('erklärt bei jeder Mehrfachauswahl, wie sie sich schließen lässt', () => {
    // Eine Mehrfachauswahl bleibt nach dem Anklicken offen. Ohne Hinweis ist
    // für Ungeübte nicht erkennbar, wie sie wieder zugeht.
    renderMask('dt_dienstgradabzeichen');
    // Verwendungsgruppe und Dienstgrad sind mehrfach, Träger nicht.
    expect(screen.getAllByText(MEHRFACHAUSWAHL_HINWEIS)).toHaveLength(2);
  });

  it('setzt den Hinweis nicht unter einfache Auswahlfelder', () => {
    renderMask('dt_bewaffnung');
    expect(screen.queryByText(MEHRFACHAUSWAHL_HINWEIS)).not.toBeInTheDocument();
  });

  it('zeigt Material nur für Funktionsabzeichen', async () => {
    renderMask('dt_abzeichen', { abzeichenartId: '1' });
    expect(await screen.findByLabelText(/^Material/)).toBeInTheDocument();
  });

  it('zeigt die Taschenart nur bei einer Ausrüstungsart mit Unterart', async () => {
    renderMask('dt_ausruestung', { ausruestungsartIds: [1], taschenUnterartAktiv: true });
    expect(await screen.findByLabelText(/^Taschenart/)).toBeInTheDocument();
  });
});
