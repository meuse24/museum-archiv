import { apiFetch, TIMEOUT_DEFAULT } from '../../lib/api';
import type { Exponat, ExponatAnsicht, ExponatBesucher, ExponatFormular, ExponatListResponse } from './types';
import { ExponatAnsichtSchema, ExponatBesucherSchema, ExponatFormularSchema, ExponatListSchema, ExponatSchema } from './schemas';

export async function listExponate(params: string) {
  return apiFetch<ExponatListResponse>(`/exponate?${params}`, {
    schema: ExponatListSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function getExponat(id: number | string) {
  return apiFetch<Exponat>(`/exponate/${id}`, {
    schema: ExponatSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

/** Oeffentlich erreichbar - liefert nur die fuenf besuchertauglichen Felder. */
export async function getExponatByCode(code: string) {
  return apiFetch<ExponatBesucher>(`/exponate/code/${code}`, {
    schema: ExponatBesucherSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

/** Aufgeloeste Lesesicht fuer Detailansicht und Druck. */
export async function getExponatAnsicht(id: number | string) {
  return apiFetch<ExponatAnsicht>(`/exponate/${id}/ansicht`, {
    schema: ExponatAnsichtSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

/** Rohform fuer die Bearbeitungsmaske. */
export async function getExponatFormular(id: number | string) {
  return apiFetch<ExponatFormular>(`/exponate/${id}/formular`, {
    schema: ExponatFormularSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function deleteExponat(id: number | string, version: number) {
  return apiFetch(`/exponate/${id}`, {
    method: 'DELETE',
    headers: { 'If-Match': `"${version}"` },
    timeoutMs: TIMEOUT_DEFAULT,
  });
}
