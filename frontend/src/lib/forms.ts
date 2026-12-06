import type { FieldValues, Path, UseFormSetError } from 'react-hook-form';
import { isApiError } from './api';

/**
 * Map Laravel validation errors onto react-hook-form fields.
 * Returns true when at least one field error was applied.
 */
export function applyApiErrors<T extends FieldValues>(error: unknown, setError: UseFormSetError<T>, fields?: readonly string[]): boolean {
  if (!isApiError(error) || Object.keys(error.errors).length === 0) return false;
  let applied = false;
  for (const [key, messages] of Object.entries(error.errors)) {
    const field = key.split('.')[0] ?? key;
    if (fields && !fields.includes(field)) continue;
    setError(field as Path<T>, { type: 'server', message: messages[0] });
    applied = true;
  }
  return applied;
}

/** Convert empty strings to null for optional API fields. */
export function nullable<T extends Record<string, unknown>>(values: T): T {
  return Object.fromEntries(Object.entries(values).map(([k, v]) => [k, v === '' ? null : v])) as T;
}

export const PASSWORD_HINT = 'At least 10 characters with upper- and lowercase letters and a number.';
export const passwordRegex = /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{10,}$/;
