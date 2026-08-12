import { z } from 'zod';

import { apiFetch, TIMEOUT_DEFAULT, TIMEOUT_LONG } from '../../lib/api';

export const WizardCatalogItemSchema: z.ZodType<WizardCatalogItem> = z.object({
  id: z.number(),
  code: z.string(),
  bezeichnung: z.string(),
  sortierung: z.number(),
  hat_unterart: z.union([z.boolean(), z.number()]).optional(),
  langtext: z.string().optional(),
  children: z.array(z.lazy(() => WizardCatalogItemSchema)).optional(),
}).passthrough();

export type WizardCatalogItem = {
  id: number;
  code: string;
  bezeichnung: string;
  sortierung: number;
  hat_unterart?: boolean | number;
  langtext?: string;
  children?: WizardCatalogItem[];
};

const WizardCatalogListSchema = z.array(WizardCatalogItemSchema);
const AktenplanItemSchema = z.object({
  aktenzahl: z.number(),
  titel: z.string(),
  bemerkung: z.string().nullable(),
});
const V2ExhibitSchema = z.object({
  id: z.number(),
  objektnummer: z.string(),
  detailtyp_id: z.number(),
  detailtyp_code: z.string(),
  version: z.number(),
  erfassungs_status: z.enum(['entwurf', 'abgeschlossen']),
  standort_id: z.number().nullable().optional(),
  raum_id: z.number().nullable().optional(),
  ablage_id: z.number().nullable().optional(),
  ablage_fach: z.string().nullable().optional(),
  herkunftsart_id: z.number().nullable().optional(),
  herkunft_name: z.string().nullable().optional(),
  herkunft_jahr: z.number().nullable().optional(),
  herkunft_akte: z.string().nullable().optional(),
  epoche_ids: z.array(z.number()).optional(),
}).passthrough();

export type V2Exhibit = z.infer<typeof V2ExhibitSchema>;
export type AktenplanItem = z.infer<typeof AktenplanItemSchema>;

export function listWizardCatalog(resource: string) {
  return apiFetch<WizardCatalogItem[]>(`/kataloge/${resource}`, {
    schema: WizardCatalogListSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export function listWizardChildren(parentResource: string, parentId: number, childResource: string) {
  return apiFetch<WizardCatalogItem[]>(`/kataloge/${parentResource}/${parentId}/${childResource}`, {
    schema: WizardCatalogListSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export function listAktenplan() {
  return apiFetch<AktenplanItem[]>('/aktenplan', {
    schema: z.array(AktenplanItemSchema),
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export function createV2ExhibitDraft(detailTypeId: number) {
  return apiFetch<V2Exhibit>('/exponate', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ detailtyp_id: detailTypeId }),
    schema: V2ExhibitSchema,
    timeoutMs: TIMEOUT_LONG,
  });
}

export function updateV2Exhibit(id: number, payload: Record<string, unknown>) {
  return apiFetch<V2Exhibit>(`/exponate/${id}`, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
    schema: V2ExhibitSchema,
    timeoutMs: TIMEOUT_LONG,
  });
}

export function duplicateV2Exhibit(id: number) {
  return apiFetch<V2Exhibit>(`/exponate/${id}/duplizieren`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({}),
    schema: V2ExhibitSchema,
    timeoutMs: TIMEOUT_LONG,
  });
}
