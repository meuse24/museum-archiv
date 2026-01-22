import type { UseFormSetError } from 'react-hook-form';

import type { Exponat, ExponatPayload } from '../api/types';
import { DETAIL_FIELD_KINDS, DETAIL_FIELDS_DISPLAY, type DetailFieldDisplay } from '../constants/exponat';

export type DetailForm = {
  art: string;
  rang: string;
  mannschaft: string;
  modell: string;
  anmerkung: string;
  tasche: string;
  beleuchtung: string;
  fesselung: string;
  kommunikation: string;
  schutzausruestung: string;
  sonstiges: string;
  beschreibung: string;
  material: string;
  etui: string;
  urkunde: string;
};

export type FormValues = {
  titel: string;
  inventarnummer: string;
  objekt_typ: string;
  kategorie_id: string;
  aktenzahl: string;
  epoche: string;
  zustand: string;
  beschreibung: string;
  herkunft: string;
  herkunft_jahr: string;
  herkunft_notiz: string;
  standort: string;
  raum: string;
  raum_detail: string;
  zustand_notiz: string;
  wert: string;
  wert_jahr: string;
  wert_schaetzer: string;
  wert_notiz: string;
  wert_versicherung: string;
  detail: DetailForm;
};

export type DetailField = { name: keyof DetailForm; label: string; kind?: 'bool' | 'textarea' };

const mapDetailFields = (fields: DetailFieldDisplay[]): DetailField[] =>
  fields.map((field) => ({
    name: field.key as keyof DetailForm,
    label: field.label,
    kind: DETAIL_FIELD_KINDS[field.key],
  }));

export const DETAIL_FIELDS: Record<string, DetailField[]> = {
  uniform: mapDetailFields(DETAIL_FIELDS_DISPLAY.uniform),
  bewaffnung: mapDetailFields(DETAIL_FIELDS_DISPLAY.bewaffnung),
  ausruestung: mapDetailFields(DETAIL_FIELDS_DISPLAY.ausruestung),
  fahrzeug: mapDetailFields(DETAIL_FIELDS_DISPLAY.fahrzeug),
  inventar: mapDetailFields(DETAIL_FIELDS_DISPLAY.inventar),
  abzeichen: mapDetailFields(DETAIL_FIELDS_DISPLAY.abzeichen),
  sonstiges: mapDetailFields(DETAIL_FIELDS_DISPLAY.sonstiges),
};

export const EMPTY_DETAIL: DetailForm = {
  art: '',
  rang: '',
  mannschaft: '',
  modell: '',
  anmerkung: '',
  tasche: '',
  beleuchtung: '',
  fesselung: '',
  kommunikation: '',
  schutzausruestung: '',
  sonstiges: '',
  beschreibung: '',
  material: '',
  etui: '',
  urkunde: '',
};

export const DETAIL_KEYS = new Set(Object.keys(EMPTY_DETAIL));

export function createEmptyFormValues(): FormValues {
  return {
    titel: '',
    inventarnummer: '',
    objekt_typ: '',
    kategorie_id: '',
    aktenzahl: '',
    epoche: '',
    zustand: '',
    beschreibung: '',
    herkunft: '',
    herkunft_jahr: '',
    herkunft_notiz: '',
    standort: '',
    raum: '',
    raum_detail: '',
    zustand_notiz: '',
    wert: '',
    wert_jahr: '',
    wert_schaetzer: '',
    wert_notiz: '',
    wert_versicherung: '',
    detail: { ...EMPTY_DETAIL },
  };
}

function toText(value: unknown): string {
  if (value === null || value === undefined) return '';
  return String(value);
}

function toBoolForm(value: unknown): string {
  if (value === null || value === undefined || value === '') return '';
  if (value === true || value === 'true' || value === 1 || value === '1') return 'true';
  if (value === false || value === 'false' || value === 0 || value === '0') return 'false';
  return '';
}

export function toBoolValue(value: string): boolean | null {
  if (value === 'true') return true;
  if (value === 'false') return false;
  return null;
}

export function toNullableText(value: string): string | null {
  const trimmed = value.trim();
  return trimmed === '' ? null : trimmed;
}

export function toNullableInt(value: string): number | null {
  const trimmed = value.trim();
  if (trimmed === '') return null;
  const num = Number(trimmed);
  return Number.isInteger(num) ? num : null;
}

export function toNullableDecimal(value: string): string | null {
  const trimmed = value.trim();
  if (trimmed === '') return null;
  const normalized = trimmed.replace(',', '.');
  if (!/^-?\d+(?:\.\d+)?$/.test(normalized)) return null;
  return normalized;
}

export function buildDefaults(data: Exponat): FormValues {
  const detail = typeof data.detail === 'object' && data.detail ? (data.detail as Record<string, unknown>) : {};
  return {
    titel: toText(data.titel),
    inventarnummer: toText(data.inventarnummer),
    objekt_typ: toText(data.objekt_typ),
    kategorie_id: data.kategorie_id === null ? '' : String(data.kategorie_id),
    aktenzahl: data.aktenzahl === null ? '' : String(data.aktenzahl),
    epoche: toText(data.epoche),
    zustand: toText(data.zustand),
    beschreibung: toText(data.beschreibung),
    herkunft: toText(data.herkunft),
    herkunft_jahr: data.herkunft_jahr === null ? '' : String(data.herkunft_jahr),
    herkunft_notiz: toText(data.herkunft_notiz),
    standort: toText(data.standort),
    raum: toText(data.raum),
    raum_detail: toText(data.raum_detail),
    zustand_notiz: toText(data.zustand_notiz),
    wert: toText(data.wert),
    wert_jahr: data.wert_jahr === null ? '' : String(data.wert_jahr),
    wert_schaetzer: toText(data.wert_schaetzer),
    wert_notiz: toText(data.wert_notiz),
    wert_versicherung: toText(data.wert_versicherung),
    detail: {
      ...EMPTY_DETAIL,
      art: toText(detail.art),
      rang: toText(detail.rang),
      mannschaft: toBoolForm(detail.mannschaft),
      modell: toText(detail.modell),
      anmerkung: toText(detail.anmerkung),
      tasche: toBoolForm(detail.tasche),
      beleuchtung: toBoolForm(detail.beleuchtung),
      fesselung: toBoolForm(detail.fesselung),
      kommunikation: toBoolForm(detail.kommunikation),
      schutzausruestung: toBoolForm(detail.schutzausruestung),
      sonstiges: toBoolForm(detail.sonstiges),
      beschreibung: toText(detail.beschreibung),
      material: toText(detail.material),
      etui: toBoolForm(detail.etui),
      urkunde: toBoolForm(detail.urkunde),
    },
  };
}

export function buildDetailPayload(objektTyp: string, detail: DetailForm): Record<string, unknown> {
  const text = (value: string) => toNullableText(value);
  const boolVal = (value: string) => toBoolValue(value);
  switch (objektTyp) {
    case 'uniform':
      return {
        art: text(detail.art),
        rang: text(detail.rang),
        mannschaft: boolVal(detail.mannschaft),
        modell: text(detail.modell),
        anmerkung: text(detail.anmerkung),
      };
    case 'bewaffnung':
      return {
        art: text(detail.art),
        modell: text(detail.modell),
        anmerkung: text(detail.anmerkung),
      };
    case 'ausruestung':
      return {
        tasche: boolVal(detail.tasche),
        beleuchtung: boolVal(detail.beleuchtung),
        fesselung: boolVal(detail.fesselung),
        kommunikation: boolVal(detail.kommunikation),
        schutzausruestung: boolVal(detail.schutzausruestung),
        sonstiges: boolVal(detail.sonstiges),
        anmerkung: text(detail.anmerkung),
      };
    case 'fahrzeug':
      return {
        modell: text(detail.modell),
        anmerkung: text(detail.anmerkung),
      };
    case 'inventar':
      return {
        art: text(detail.art),
        modell: text(detail.modell),
        anmerkung: text(detail.anmerkung),
      };
    case 'abzeichen':
      return {
        art: text(detail.art),
        material: text(detail.material),
        etui: boolVal(detail.etui),
        urkunde: boolVal(detail.urkunde),
        anmerkung: text(detail.anmerkung),
      };
    case 'sonstiges':
      return {
        beschreibung: text(detail.beschreibung),
      };
    default:
      return {};
  }
}

export function buildExponatPayload(values: FormValues): ExponatPayload {
  return {
    titel: values.titel.trim(),
    objekt_typ: values.objekt_typ,
    inventarnummer: toNullableText(values.inventarnummer),
    beschreibung: toNullableText(values.beschreibung),
    kategorie_id: toNullableInt(values.kategorie_id),
    aktenzahl: toNullableInt(values.aktenzahl),
    epoche: toNullableText(values.epoche),
    zustand: toNullableText(values.zustand),
    herkunft: toNullableText(values.herkunft),
    herkunft_jahr: toNullableInt(values.herkunft_jahr),
    herkunft_notiz: toNullableText(values.herkunft_notiz),
    standort: toNullableText(values.standort),
    raum: toNullableText(values.raum),
    raum_detail: toNullableText(values.raum_detail),
    zustand_notiz: toNullableText(values.zustand_notiz),
    wert: toNullableDecimal(values.wert),
    wert_jahr: toNullableInt(values.wert_jahr),
    wert_schaetzer: toNullableText(values.wert_schaetzer),
    wert_notiz: toNullableText(values.wert_notiz),
    wert_versicherung: toNullableText(values.wert_versicherung),
    detail: buildDetailPayload(values.objekt_typ, values.detail),
  };
}

export function mapValidationMessage(value: string) {
  if (value === 'required') return 'Pflichtfeld';
  if (value === 'invalid') return 'Ung\u00fcltig';
  if (value === 'not_found') return 'Nicht gefunden';
  if (value === 'duplicate') return 'Bereits vorhanden';
  if (value === 'empty') return 'Keine \u00c4nderungen';
  return value;
}

export function applyExponatFieldErrors(
  fields: Record<string, string>,
  setError: UseFormSetError<FormValues>,
  options?: { ignoreKeys?: string[] }
): boolean {
  const ignore = new Set(options?.ignoreKeys ?? []);
  let applied = false;
  Object.entries(fields).forEach(([key, value]) => {
    if (ignore.has(key)) return;
    const message = mapValidationMessage(value);
    if (DETAIL_KEYS.has(key)) {
      const detailKey = key as keyof DetailForm;
      setError(`detail.${detailKey}` as const, { message });
      applied = true;
      return;
    }
    setError(key as keyof FormValues, { message });
    applied = true;
  });
  return applied;
}
