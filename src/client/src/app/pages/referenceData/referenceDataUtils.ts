import { mapValidationMessage } from '../../api/validationMessages';

export type FormErrors = Record<string, string | undefined>;

export function parseFieldErrors(payload: unknown): FormErrors | null {
  if (!payload || typeof payload !== 'object' || !('fields' in payload)) return null;
  const fields = (payload as { fields?: Record<string, string> }).fields || {};
  const mapped: FormErrors = {};
  Object.entries(fields).forEach(([key, value]) => {
    mapped[key] = mapValidationMessage(value);
  });
  return mapped;
}
