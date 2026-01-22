import { apiFetch, TIMEOUT_DEFAULT } from '../../lib/api';

export async function changePassword(oldPassword: string, newPassword: string): Promise<void> {
  return apiFetch('/auth/password', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ old_password: oldPassword, new_password: newPassword }),
    timeoutMs: TIMEOUT_DEFAULT,
  });
}
