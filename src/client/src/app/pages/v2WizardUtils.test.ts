import { describe, expect, it } from 'vitest';

import type { WizardCatalogItem } from '../api/wizard';
import { effectiveDetailType, flattenEpochs, readWizardDefaults } from './v2WizardUtils';

const item = (id: number, name: string, children?: WizardCatalogItem[]): WizardCatalogItem => ({
  id,
  code: `c${id}`,
  bezeichnung: name,
  sortierung: id,
  children,
});

describe('v2WizardUtils', () => {
  it('flacht Epochen mit verständlichem Hierarchiepfad ab', () => {
    expect(flattenEpochs([item(1, '1945–2005', [item(2, '1970er Jahre')])]).map((entry) => entry.label))
      .toEqual(['1945–2005', '1945–2005 › 1970er Jahre']);
  });

  it('setzt den einzigen Detailtyp automatisch', () => {
    expect(effectiveDetailType([item(7, 'Bewaffnung')], '')?.id).toBe(7);
  });

  it('liest nur gültige Session-Vorbelegungen', () => {
    const storage = { getItem: () => '{"standortId":"3","herkunftsartId":"4","epocheIds":[1,"x",2]}' };
    expect(readWizardDefaults(storage)).toEqual({ standortId: '3', herkunftsartId: '4', epocheIds: [1, 2] });
  });
});
