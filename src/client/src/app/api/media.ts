import { apiFetch, TIMEOUT_DEFAULT, TIMEOUT_UPLOAD } from '../../lib/api';
import type { Media } from './types';
import { MediaListSchema, MediaSchema } from './schemas';

export async function listMedia(exponatId: number | string) {
  return apiFetch<Media[]>(`/exponate/${exponatId}/media`, {
    schema: MediaListSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function uploadMedia(exponatId: number, formData: FormData) {
  return apiFetch<Media>(`/exponate/${exponatId}/media`, {
    method: 'POST',
    body: formData,
    schema: MediaSchema,
    timeoutMs: TIMEOUT_UPLOAD,
  });
}

export async function updateMedia(exponatId: number, mediaId: number, payload: Partial<{ titel: string; beschreibung: string; ist_titelbild: boolean; sortierung: number }>) {
  return apiFetch<Media>(`/exponate/${exponatId}/media/${mediaId}`, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
    schema: MediaSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function reorderMedia(exponatId: number, order: number[]) {
  return apiFetch<Media[]>(`/exponate/${exponatId}/media/order`, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ order }),
    schema: MediaListSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function deleteMedia(exponatId: number, mediaId: number) {
  return apiFetch(`/exponate/${exponatId}/media/${mediaId}`, {
    method: 'DELETE',
    timeoutMs: TIMEOUT_DEFAULT,
  });
}
