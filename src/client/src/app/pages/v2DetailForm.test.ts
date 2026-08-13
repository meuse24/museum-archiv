import { describe, expect, it } from 'vitest';

import {
  buildV2DetailPayload,
  canContinueV2Detail,
  DETAIL_MASK_FIELDS,
  DETAIL_TYPE_CODES,
  initialV2DetailState,
  type V2DetailState,
} from './v2DetailForm';

const completeState: V2DetailState = {
  ...initialV2DetailState,
  abzeichenartId: '1', materialId: '2', hatEtui: 'true', hatUrkunde: 'false',
  uniformartId: '3', traegerId: '4', verwendungsgruppeIds: [5], dienstgradIds: [6],
  ausruestungsartIds: [7], taschenartId: '8', taschenUnterartAktiv: true,
  waffenartId: '9', inventarartId: '10', werktitel: 'Titel', autor: 'Autor',
  erscheinungsjahr: '2026', auflage: '2', ausgabeNrMonat: '4/April',
  istGebunden: 'true', sachzuordnungId: '11', dienststelleId: '12', band: 'Band 1',
  enthalteneBeilagen: 'Karte', istOriginal: 'false', aktenzahl: '13',
  aktennummer: 'AZ-1', istFarbe: 'false', darstellungIds: [14], datentraegerartId: '15',
};

const payloadFields: Record<string, string[]> = {
  dt_abzeichen: ['abzeichenart_id', 'material_id', 'hat_etui', 'hat_urkunde'],
  dt_uniform: ['uniformart_id', 'verwendungsgruppe_ids', 'dienstgrad_ids'],
  dt_kopfbedeckung: ['uniformart_id', 'verwendungsgruppe_ids', 'dienstgrad_ids'],
  dt_dienstgradabzeichen: ['traeger_id', 'ist_paar', 'seite', 'verwendungsgruppe_ids', 'dienstgrad_ids'],
  dt_uniformzubehoer: ['uniformart_id'],
  dt_ausruestung: ['taschenart_id', 'ausruestungsart_ids'],
  dt_bewaffnung: ['waffenart_id'],
  dt_inventar: ['inventarart_id'],
  dt_buch: ['werktitel', 'autor', 'erscheinungsjahr', 'auflage', 'sachzuordnung_id'],
  dt_chronik: ['dienststelle_id', 'band', 'enthaltene_beilagen', 'ist_original'],
  dt_akte: ['aktenzahl', 'aktennummer'],
  dt_foto: ['ist_farbe', 'darstellung_ids'],
  dt_karte: ['ist_farbe'],
  dt_zeitung: ['erscheinungsjahr', 'ausgabe_nr_monat', 'ist_gebunden', 'sachzuordnung_id'],
  dt_datentraeger: ['datentraegerart_id'],
  dt_fahrzeug: [], dt_papier_sonstiges: [], dt_sonstiges: [],
};

function fieldsOf(payload: Record<string, unknown>): string[] {
  const detail = payload.detail as Record<string, unknown> | undefined;
  return [
    ...Object.keys(detail ?? {}),
    ...Object.keys(payload).filter((key) => key !== 'detail'),
  ];
}

describe('v2 detail form matrix', () => {
  it('deckt exakt alle 18 Detailtyp-Codes ab', () => {
    expect(DETAIL_TYPE_CODES).toHaveLength(18);
    expect(Object.keys(DETAIL_MASK_FIELDS).sort()).toEqual([...DETAIL_TYPE_CODES].sort());
  });

  it.each(DETAIL_TYPE_CODES)('%s sendet nur die zugehörigen Detailfelder', (code) => {
    expect(fieldsOf(buildV2DetailPayload(code, completeState)).sort()).toEqual(payloadFields[code].sort());
  });

  it('bildet Booleans, Zahlen und leere Werte API-gerecht ab', () => {
    expect(buildV2DetailPayload('dt_chronik', completeState)).toEqual({ detail: {
      dienststelle_id: 12,
      band: 'Band 1',
      enthaltene_beilagen: 'Karte',
      ist_original: false,
    } });
    expect(buildV2DetailPayload('dt_karte', { ...completeState, istFarbe: '' })).toEqual({ detail: { ist_farbe: null } });
  });

  it('erzwingt die fachlichen Pflichtangaben und die Taschen-Unterart', () => {
    expect(canContinueV2Detail('dt_buch', initialV2DetailState)).toBe(false);
    expect(canContinueV2Detail('dt_buch', { ...initialV2DetailState, werktitel: 'Buch' })).toBe(true);
    expect(canContinueV2Detail('dt_ausruestung', {
      ...initialV2DetailState, ausruestungsartIds: [7], taschenUnterartAktiv: true,
    })).toBe(false);
    expect(canContinueV2Detail('dt_ausruestung', {
      ...initialV2DetailState, ausruestungsartIds: [7], taschenUnterartAktiv: true, taschenartId: '8',
    })).toBe(true);
    expect(canContinueV2Detail('dt_dienstgradabzeichen', {
      ...completeState, istPaar: false, seite: '',
    })).toBe(false);
    expect(canContinueV2Detail('dt_dienstgradabzeichen', {
      ...completeState, istPaar: false, seite: 'links',
    })).toBe(true);
  });
});
