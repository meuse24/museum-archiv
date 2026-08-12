import { z } from 'zod';
import { apiFetch, TIMEOUT_DEFAULT, TIMEOUT_UPLOAD } from '../../lib/api';

const AttachmentSchema = z.object({
  id: z.number(),
  exponat_id: z.number(),
  originalname: z.string().nullable(),
  mime_typ: z.string().nullable(),
  dateigroesse: z.number().nullable(),
  beschriftung: z.string().nullable(),
  urheber: z.string().nullable(),
  aufnahmedatum: z.string().nullable(),
  sortierung: z.number(),
  ist_titelbild: z.boolean(),
  datei_fehlt: z.boolean(),
  created_at: z.string(),
  download_url: z.string(),
  preview_url: z.string(),
});

export type Attachment = z.infer<typeof AttachmentSchema>;
const AttachmentListSchema = z.array(AttachmentSchema);

export function listAttachments(exhibitId: number) {
  return apiFetch<Attachment[]>(`/exponate/${exhibitId}/beilagen`, { schema: AttachmentListSchema, timeoutMs: TIMEOUT_DEFAULT });
}

export function uploadAttachment(exhibitId: number, file: File) {
  const body = new FormData();
  body.append('file', file);
  return apiFetch<Attachment>(`/exponate/${exhibitId}/beilagen`, { method: 'POST', body, schema: AttachmentSchema, timeoutMs: TIMEOUT_UPLOAD });
}

export function updateAttachment(exhibitId: number, attachmentId: number, payload: Partial<Pick<Attachment, 'beschriftung' | 'urheber' | 'aufnahmedatum' | 'ist_titelbild'>>) {
  return apiFetch<Attachment>(`/exponate/${exhibitId}/beilagen/${attachmentId}`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload), schema: AttachmentSchema, timeoutMs: TIMEOUT_DEFAULT });
}

export function reorderAttachments(exhibitId: number, order: number[]) {
  return apiFetch<Attachment[]>(`/exponate/${exhibitId}/beilagen/order`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ order }), schema: AttachmentListSchema, timeoutMs: TIMEOUT_DEFAULT });
}

export function deleteAttachment(exhibitId: number, attachmentId: number) {
  return apiFetch<{ deleted: boolean }>(`/exponate/${exhibitId}/beilagen/${attachmentId}`, { method: 'DELETE', timeoutMs: TIMEOUT_DEFAULT });
}
