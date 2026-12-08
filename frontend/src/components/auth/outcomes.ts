import type { ApiError } from "@/lib/api";

// Shared wording for API outcomes on the Sign Up and Sign In forms (contracts/ui-routes.md,
// "Form outcomes").

export const SESSION_EXPIRED_MESSAGE = "Your session expired. Please try again.";

export function tooManyAttemptsMessage(error: ApiError): string {
  return `Too many attempts. Try again in about ${error.retryAfter ?? 60} seconds.`;
}

/** Maps backend field names to form field names, keeping only the first message per field. */
export function mapFieldErrors<K extends string>(
  errors: Record<string, string[]> | undefined,
  mapping: Record<string, K>,
): Partial<Record<K, string>> {
  const result: Partial<Record<K, string>> = {};
  for (const [apiField, messages] of Object.entries(errors ?? {})) {
    const field = mapping[apiField];
    if (field && messages[0] && !result[field]) result[field] = messages[0];
  }
  return result;
}
