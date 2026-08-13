import { describe, expect, it } from 'vitest';

import type { WizardCatalogItem } from '../api/wizard';
import { effectiveDetailType, flattenEpochs } from './v2WizardUtils';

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

  it('laesst die getroffene Auswahl nicht von einer einelementigen Liste ueberstimmen', () => {
    // Beim Bearbeiten ist der gespeicherte Detailtyp gesetzt. Enthaelt die
    // Liste nur einen anderen aktiven Typ, darf nicht dieser gewinnen - sonst
    // zeigt die Maske fremde Felder und der Server weist sie zurueck.
    const nurEinAnderer = [{ id: 7, code: 'dt_uniform', bezeichnung: 'Uniform', sortierung: 1 }];
    expect(effectiveDetailType(nurEinAnderer, '4')).toBeNull();
    expect(effectiveDetailType(nurEinAnderer, '7')?.id).toBe(7);
    // Ohne Auswahl bleibt die Abkuerzung erhalten - dafuer ist sie da.
    expect(effectiveDetailType(nurEinAnderer, '')?.id).toBe(7);
  });
});
