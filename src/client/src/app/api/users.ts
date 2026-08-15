import { apiFetch, TIMEOUT_DEFAULT } from '../../lib/api';
import type { User } from './types';
import { UserSchema, UsersSchema } from './schemas';

export type MailDeliveryStatus = 'sent' | 'cooldown' | 'failed';

export async function listUsers() {
  return apiFetch<User[]>('/users', { schema: UsersSchema, timeoutMs: TIMEOUT_DEFAULT });
}

export async function createUser(payload: { username: string; email: string; display_name?: string | null; role: 'erfasser' | 'admin' }) {
  return apiFetch<User & { invitation_email_sent?: boolean; invitation_delivery_status?: MailDeliveryStatus }>('/users', {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload), schema: UserSchema, timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function updateUser(id: number, payload: Partial<{ email: string; display_name: string | null; role: 'erfasser' | 'admin'; active: boolean }>) {
  return apiFetch<User & { verification_email_sent?: boolean; verification_delivery_status?: MailDeliveryStatus }>(`/users/${id}`, {
    method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload), schema: UserSchema, timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function sendInvitation(id: number) {
  return apiFetch<{ email_sent: boolean; delivery_status?: MailDeliveryStatus; already_complete?: boolean }>(`/users/${id}/invitation`, {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ deliver: 'mail' }), timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function revealInvitationLink(id: number) {
  return apiFetch<{ invitation_url: string }>(`/users/${id}/invitation`, {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ deliver: 'link' }), timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function sendPasswordReset(id: number) {
  return apiFetch<{ email_sent: boolean; delivery_status?: MailDeliveryStatus }>(`/users/${id}/password-reset-email`, {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({}), timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function deleteUser(id: number) {
  return apiFetch(`/users/${id}`, { method: 'DELETE', timeoutMs: TIMEOUT_DEFAULT });
}
