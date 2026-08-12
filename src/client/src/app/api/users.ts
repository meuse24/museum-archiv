import { apiFetch, TIMEOUT_DEFAULT } from '../../lib/api';
import type { User } from './types';
import { UserSchema, UsersSchema } from './schemas';

export async function listUsers() {
  return apiFetch<User[]>('/users', {
    schema: UsersSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function createUser(payload: { username: string; display_name?: string | null; password: string; role: 'erfasser' | 'admin' }) {
  return apiFetch<User>('/users', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
    schema: UserSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function updateUser(id: number, payload: Partial<{ display_name: string | null; password: string; role: 'erfasser' | 'admin'; active: boolean }>) {
  return apiFetch<User>(`/users/${id}`, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
    schema: UserSchema,
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function deleteUser(id: number) {
  return apiFetch(`/users/${id}`, {
    method: 'DELETE',
    timeoutMs: TIMEOUT_DEFAULT,
  });
}
