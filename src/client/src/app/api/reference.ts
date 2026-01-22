import { apiFetch, TIMEOUT_DEFAULT } from '../../lib/api';
import type { Aktenplan, Kategorie } from './types';
import { AktenplanSchema, KategorieSchema } from './schemas';

export function createKategorie(payload: { name: string; beschreibung?: string | null }) {
  return apiFetch<Kategorie>('/kategorien', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
    schema: KategorieSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export function createAktenplan(payload: { aktenzahl: number; titel: string; bemerkung?: string | null }) {
  return apiFetch<Aktenplan>('/aktenplan', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
    schema: AktenplanSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}
