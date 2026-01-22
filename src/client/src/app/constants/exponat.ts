export const EPOCHEN = ['1848-1918', '1918-1938', '1938-1945', '1945-2005', 'ab 2006'] as const;
export const OBJ_TYP_OPTIONS = ['uniform', 'bewaffnung', 'ausruestung', 'fahrzeug', 'inventar', 'abzeichen', 'sonstiges'] as const;
export const ZUSTAND_OPTIONS = ['sehr gut', 'gut', 'mittel', 'schlecht'] as const;

export type DetailFieldDisplay = { key: string; label: string };

export const DETAIL_FIELDS_DISPLAY: Record<string, DetailFieldDisplay[]> = {
  uniform: [
    { key: 'art', label: 'Art' },
    { key: 'rang', label: 'Rang' },
    { key: 'mannschaft', label: 'Mannschaft' },
    { key: 'modell', label: 'Modell' },
    { key: 'anmerkung', label: 'Anmerkung' },
  ],
  bewaffnung: [
    { key: 'art', label: 'Art' },
    { key: 'modell', label: 'Modell' },
    { key: 'anmerkung', label: 'Anmerkung' },
  ],
  ausruestung: [
    { key: 'tasche', label: 'Tasche' },
    { key: 'beleuchtung', label: 'Beleuchtung' },
    { key: 'fesselung', label: 'Fesselung' },
    { key: 'kommunikation', label: 'Kommunikation' },
    { key: 'schutzausruestung', label: 'Schutzausr\u00fcstung' },
    { key: 'sonstiges', label: 'Sonstiges' },
    { key: 'anmerkung', label: 'Anmerkung' },
  ],
  fahrzeug: [
    { key: 'modell', label: 'Modell' },
    { key: 'anmerkung', label: 'Anmerkung' },
  ],
  inventar: [
    { key: 'art', label: 'Art' },
    { key: 'modell', label: 'Modell' },
    { key: 'anmerkung', label: 'Anmerkung' },
  ],
  abzeichen: [
    { key: 'art', label: 'Art' },
    { key: 'material', label: 'Material' },
    { key: 'etui', label: 'Etui' },
    { key: 'urkunde', label: 'Urkunde' },
    { key: 'anmerkung', label: 'Anmerkung' },
  ],
  sonstiges: [{ key: 'beschreibung', label: 'Beschreibung' }],
};

export type DetailFieldKind = 'bool' | 'textarea';

export const DETAIL_FIELD_KINDS: Record<string, DetailFieldKind> = {
  mannschaft: 'bool',
  tasche: 'bool',
  beleuchtung: 'bool',
  fesselung: 'bool',
  kommunikation: 'bool',
  schutzausruestung: 'bool',
  sonstiges: 'bool',
  etui: 'bool',
  urkunde: 'bool',
  anmerkung: 'textarea',
  beschreibung: 'textarea',
};

export type DetailExportField = { key: string; column: string };

export const isDetailFieldBool = (key: string): boolean => DETAIL_FIELD_KINDS[key] === 'bool';

export const DETAIL_EXPORT_FIELDS: Record<string, DetailExportField[]> = {
  uniform: [
    { key: 'art', column: 'u_art' },
    { key: 'rang', column: 'u_rang' },
    { key: 'mannschaft', column: 'u_mannschaft' },
    { key: 'modell', column: 'u_modell' },
    { key: 'anmerkung', column: 'u_anmerkung' },
  ],
  bewaffnung: [
    { key: 'art', column: 'b_art' },
    { key: 'modell', column: 'b_modell' },
    { key: 'anmerkung', column: 'b_anmerkung' },
  ],
  ausruestung: [
    { key: 'tasche', column: 'a_tasche' },
    { key: 'beleuchtung', column: 'a_beleuchtung' },
    { key: 'fesselung', column: 'a_fesselung' },
    { key: 'kommunikation', column: 'a_kommunikation' },
    { key: 'schutzausruestung', column: 'a_schutzausruestung' },
    { key: 'sonstiges', column: 'a_sonstiges' },
    { key: 'anmerkung', column: 'a_anmerkung' },
  ],
  fahrzeug: [
    { key: 'modell', column: 'f_modell' },
    { key: 'anmerkung', column: 'f_anmerkung' },
  ],
  inventar: [
    { key: 'art', column: 'i_art' },
    { key: 'modell', column: 'i_modell' },
    { key: 'anmerkung', column: 'i_anmerkung' },
  ],
  abzeichen: [
    { key: 'art', column: 'ab_art' },
    { key: 'material', column: 'ab_material' },
    { key: 'etui', column: 'ab_etui' },
    { key: 'urkunde', column: 'ab_urkunde' },
    { key: 'anmerkung', column: 'ab_anmerkung' },
  ],
  sonstiges: [{ key: 'beschreibung', column: 's_beschreibung' }],
};
