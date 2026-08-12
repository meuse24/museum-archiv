import { z } from 'zod';

import { apiFetch, TIMEOUT_DEFAULT } from '../../lib/api';

const Boolish = z.preprocess((value) => {
  if (value === true || value === 1 || value === '1') return true;
  if (value === false || value === 0 || value === '0') return false;
  return value;
}, z.boolean());

export const CatalogItemSchema = z.object({
  id: z.number(),
  code: z.string(),
  bezeichnung: z.string(),
  sortierung: z.number(),
  active: Boolish,
  parent_id: z.number().nullable().optional(),
}).passthrough();

export type CatalogItem = z.infer<typeof CatalogItemSchema>;
const CatalogItemsSchema = z.array(CatalogItemSchema);

export function listCatalogAdmin(resource: string) {
  return apiFetch<CatalogItem[]>(`/kataloge/${resource}/verwaltung`, {
    schema: CatalogItemsSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export function createCatalogItem(resource: string, payload: { code: string; bezeichnung: string; sortierung: number; parent_id?: number | null }) {
  return apiFetch<CatalogItem>(`/kataloge/${resource}`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
    schema: CatalogItemSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export function updateCatalogItem(resource: string, id: number, payload: Partial<{ bezeichnung: string; sortierung: number; active: boolean }>) {
  return apiFetch<CatalogItem>(`/kataloge/${resource}/${id}`, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
    schema: CatalogItemSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export function deactivateCatalogItem(resource: string, id: number) {
  return apiFetch<void>(`/kataloge/${resource}/${id}`, {
    method: 'DELETE',
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export function mergeCatalogItems(resource: string, sourceId: number, targetId: number) {
  return apiFetch<{ source_id: number; target_id: number; references_moved: number }>(
    `/kataloge/${resource}/${sourceId}/zusammenfuehren`,
    {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ ziel_id: targetId }),
      timeoutMs: TIMEOUT_DEFAULT,
    },
  );
}
