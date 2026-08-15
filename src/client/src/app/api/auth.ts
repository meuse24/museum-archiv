import { apiFetch, TIMEOUT_DEFAULT } from '../../lib/api';

export async function changePassword(oldPassword: string, newPassword: string): Promise<void> {
  return apiFetch('/auth/password', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ old_password: oldPassword, new_password: newPassword }),
    timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function requestPasswordReset(email: string) {
  return apiFetch<{ accepted: boolean }>('/auth/password-reset/request', {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ email }), skipCsrf: true, timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function requestEmailVerification(identifier: string) {
  return apiFetch<{ accepted: boolean }>('/auth/email-verification/request', {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ identifier }), skipCsrf: true, timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function confirmInitialPassword(token: string, newPassword: string) {
  return apiFetch('/auth/initial-password/confirm', {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ token, new_password: newPassword }), skipCsrf: true, timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function confirmPasswordReset(token: string, newPassword: string) {
  return apiFetch('/auth/password-reset/confirm', {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ token, new_password: newPassword }), skipCsrf: true, timeoutMs: TIMEOUT_DEFAULT,
  });
}

export async function confirmEmailVerification(token: string) {
  return apiFetch('/auth/email-verification/confirm', {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ token }), skipCsrf: true, timeoutMs: TIMEOUT_DEFAULT,
  });
}
