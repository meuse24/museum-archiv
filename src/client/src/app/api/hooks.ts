import { useQuery } from '@tanstack/react-query';

import type { Aktenplan, Kategorie } from './types';
import { apiFetch } from '../../lib/api';
import { createExponat, deleteExponat, getExponat, getExponatByCode, listExponate, updateExponat } from './exponate';
import { listMedia } from './media';
import { AktenplanListSchema, AuthUserSchema, KategorienSchema } from './schemas';

const queryKeys = {
  exponate: (params: string) => ['exponate', params] as const,
  kategorien: ['kategorien'] as const,
  aktenplan: ['aktenplan'] as const,
  authMe: ['auth', 'me'] as const,
  media: (id: number | string) => ['media', id] as const,
};

export function useExponate(params: URLSearchParams, enabled = true) {
  const qs = params.toString();
  return useQuery({
    queryKey: queryKeys.exponate(qs),
    queryFn: () => listExponate(qs),
    staleTime: 5 * 60 * 1000,
    enabled,
  });
}

export function useKategorien() {
  return useQuery({
    queryKey: queryKeys.kategorien,
    queryFn: () => apiFetch<Kategorie[]>('/kategorien/', { schema: KategorienSchema }),
    staleTime: 24 * 60 * 60 * 1000,
  });
}

export function useAktenplan() {
  return useQuery({
    queryKey: queryKeys.aktenplan,
    queryFn: () => apiFetch<Aktenplan[]>('/aktenplan/', { schema: AktenplanListSchema }),
    staleTime: 24 * 60 * 60 * 1000,
  });
}

export function useExponat(id: number | string | undefined) {
  return useQuery({
    queryKey: ['exponat', id],
    queryFn: () => getExponat(id as string),
    enabled: Boolean(id),
  });
}

export function useExponatByCode(code: string | null | undefined) {
  return useQuery({
    queryKey: ['exponat', 'code', code],
    queryFn: () => getExponatByCode(code as string),
    enabled: Boolean(code),
  });
}

export function useAuthMe(enabled = true) {
  return useQuery({
    queryKey: queryKeys.authMe,
    queryFn: () => apiFetch<{ id: number; username: string; role: string }>('/auth/me', { schema: AuthUserSchema }),
    staleTime: 5 * 60 * 1000,
    gcTime: 10 * 60 * 1000,
    enabled,
    retry: false,
  });
}

export function useMedia(exponatId: number | string | undefined) {
  return useQuery({
    queryKey: exponatId ? queryKeys.media(exponatId) : ['media', 'none'],
    queryFn: () => listMedia(exponatId as string),
    enabled: Boolean(exponatId),
    staleTime: 5 * 60 * 1000,
  });
}

export const exponatMutationKeys = {
  create: ['exponat', 'create'] as const,
  update: (id: number | string) => ['exponat', 'update', id] as const,
  delete: (id: number | string) => ['exponat', 'delete', id] as const,
};

export function useCreateExponat() {
  return {
    mutationKey: exponatMutationKeys.create,
    mutateAsync: createExponat,
  };
}

export function useUpdateExponat() {
  return {
    mutateAsync: (id: number | string, payload: Parameters<typeof updateExponat>[1]) => updateExponat(id, payload),
  };
}

export function useDeleteExponat() {
  return {
    mutateAsync: (id: number | string) => deleteExponat(id),
  };
}
