import { apiFetch, TIMEOUT_DEFAULT, TIMEOUT_LONG } from '../../lib/api';
import type { Exponat, ExponatListResponse, ExponatPayload } from './types';
import { ExponatListSchema, ExponatSchema } from './schemas';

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

export async function getExponatByCode(code: string) {
  return apiFetch<Exponat>(`/exponate/code/${code}`, {
    schema: ExponatSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function createExponat(payload: ExponatPayload) {
  return apiFetch<Exponat>('/exponate', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
    schema: ExponatSchema,
    timeoutMs: TIMEOUT_LONG,
  });
}

export async function updateExponat(id: number | string, payload: ExponatPayload) {
  return apiFetch<Exponat>(`/exponate/${id}`, {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
    schema: ExponatSchema,
    timeoutMs: TIMEOUT_LONG,
  });
}

export async function deleteExponat(id: number | string) {
  return apiFetch(`/exponate/${id}`, {
    method: 'DELETE',
    timeoutMs: TIMEOUT_DEFAULT,
  });
}
