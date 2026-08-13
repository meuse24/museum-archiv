import { useQuery } from '@tanstack/react-query';

import type { Aktenplan, AuthUser } from './types';
import { apiFetch } from '../../lib/api';
import { getExponat, getExponatAnsicht, getExponatByCode, listExponate } from './exponate';
import { AktenplanListSchema, AuthUserSchema } from './schemas';

const queryKeys = {
  exponate: (params: string) => ['exponate', params] as const,
  aktenplan: ['aktenplan'] as const,
  authMe: ['auth', 'me'] as const,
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

export function useExponatAnsicht(id: number | string | undefined) {
  return useQuery({
    queryKey: ['exponat', 'ansicht', id],
    queryFn: () => getExponatAnsicht(id as string),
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
    queryFn: () => apiFetch<AuthUser>('/auth/me', { schema: AuthUserSchema }),
    staleTime: 5 * 60 * 1000,
    gcTime: 10 * 60 * 1000,
    enabled,
    retry: false,
  });
}
