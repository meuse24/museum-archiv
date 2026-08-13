import { apiFetch, TIMEOUT_DEFAULT } from '../../lib/api';
import type { Aktenplan } from './types';
import { AktenplanSchema } from './schemas';

export function createAktenplan(payload: { aktenzahl: number; titel: string; bemerkung?: string | null }) {
  return apiFetch<Aktenplan>('/aktenplan', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
    schema: AktenplanSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}
