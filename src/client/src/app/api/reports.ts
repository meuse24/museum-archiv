import { z } from 'zod';

import { apiFetch, TIMEOUT_DEFAULT, TIMEOUT_LONG } from '../../lib/api';

const Numeric = z.union([z.number(), z.string()]).transform((value) => Number(value));

export const ValuationSchema = z.object({
  id: z.number(),
  exponat_id: z.number(),
  betrag_eur: Numeric,
  bewertungsjahr: z.number(),
  schaetzer_id: z.number().nullable(),
  schaetzer_bezeichnung: z.string().nullable(),
  anmerkung: z.string().nullable(),
  erfasser: z.string().nullable(),
  created_at: z.string(),
  ist_aktuell: z.boolean(),
});

export type Valuation = z.infer<typeof ValuationSchema>;

const ValuationListSchema = z.array(ValuationSchema);

export const InsuranceRowSchema = z.object({
  standort_id: z.number().nullable(),
  standort_bezeichnung: z.string().nullable(),
  anzahl: z.number(),
  anzahl_bewertet: z.number(),
  anzahl_ohne_bewertung: z.number(),
  summe_eur: Numeric,
  summe_versichert_eur: Numeric,
  aeltestes_bewertungsjahr: z.number().nullable(),
  neuestes_bewertungsjahr: z.number().nullable(),
});

export const InsuranceReportSchema = z.object({
  standorte: z.array(InsuranceRowSchema),
  gesamt: z.object({
    anzahl: z.number(),
    anzahl_bewertet: z.number(),
    anzahl_ohne_bewertung: z.number(),
    summe_eur: Numeric,
    summe_versichert_eur: Numeric,
  }),
});

export type InsuranceRow = z.infer<typeof InsuranceRowSchema>;
export type InsuranceReport = z.infer<typeof InsuranceReportSchema>;

export function listValuations(exponatId: number) {
  return apiFetch<Valuation[]>(`/exponate/${exponatId}/werte`, {
    schema: ValuationListSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export function createValuation(
  exponatId: number,
  payload: { betrag_eur: number; bewertungsjahr: number; schaetzer_id?: number | null; anmerkung?: string | null },
) {
  return apiFetch<Valuation>(`/exponate/${exponatId}/werte`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
    schema: ValuationSchema,
    timeoutMs: TIMEOUT_LONG,
  });
}

export function getInsuranceReport(params: { nur_versichert?: boolean; standort_id?: number | null } = {}) {
  const search = new URLSearchParams();
  if (params.nur_versichert) search.set('nur_versichert', '1');
  if (params.standort_id) search.set('standort_id', String(params.standort_id));
  const query = search.toString();
  return apiFetch<InsuranceReport>(`/berichte/versicherung${query ? `?${query}` : ''}`, {
    schema: InsuranceReportSchema,
    timeoutMs: TIMEOUT_LONG,
  });
}

export const IncompleteRowSchema = z.object({
  id: z.number(),
  objektnummer: z.string(),
  bezeichnung: z.string().nullable(),
  detailtyp: z.string(),
  fehlende_felder: z.array(z.string()),
  hinweise: z.array(z.string()),
});

export const ConsistencyRowSchema = z.object({
  exponat_id: z.number(),
  objektnummer: z.string(),
  pruefung: z.string(),
  befund: z.string().nullable(),
});

export type IncompleteRow = z.infer<typeof IncompleteRowSchema>;
export type ConsistencyRow = z.infer<typeof ConsistencyRowSchema>;

const IncompleteReportSchema = z.object({
  items: z.array(IncompleteRowSchema),
  totalItems: z.number(),
  abgeschnitten: z.boolean(),
  limit: z.number(),
});

const ConsistencyReportSchema = z.object({
  items: z.array(ConsistencyRowSchema),
  totalItems: z.number(),
  abgeschnitten: z.boolean(),
  limit: z.number(),
  nach_pruefung: z.array(z.object({ pruefung: z.string(), anzahl: z.number() })),
});

export function getIncompleteReport() {
  return apiFetch<z.infer<typeof IncompleteReportSchema>>('/berichte/unvollstaendig', {
    schema: IncompleteReportSchema,
    timeoutMs: TIMEOUT_LONG,
  });
}

export function getConsistencyReport() {
  return apiFetch<z.infer<typeof ConsistencyReportSchema>>('/berichte/konsistenz', {
    schema: ConsistencyReportSchema,
    timeoutMs: TIMEOUT_LONG,
  });
}
