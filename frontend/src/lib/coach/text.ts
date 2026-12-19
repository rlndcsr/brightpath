// Text rules shared with the backend (research R11; FR-020, FR-021). Feedback only: the backend normalizes and
// validates authoritatively. Counting is in Unicode code points after normalization, never UTF-16 units.

/** Line breaks to `\n` (multi-line fields), Unicode NFC, then trimming. Whitespace-only becomes empty. */
export function normalizeText(value: string, multiline = false): string {
  const text = multiline ? value.replace(/\r\n?/g, "\n") : value;
  return text.normalize("NFC").trim();
}

/** Length as the backend counts it: code points after normalization and trimming. */
export function countCodePoints(value: string, multiline = false): number {
  return Array.from(normalizeText(value, multiline)).length;
}

/** A skill name: normalized, with internal whitespace runs collapsed to one space. */
export function normalizeSkill(value: string): string {
  return normalizeText(value).replace(/\s+/g, " ");
}

/**
 * Case-insensitive comparison key for skills. The backend uses full case folding; upper-then-lower casing
 * approximates it in JavaScript (so "Straße" and "STRASSE" match). Accents stay significant.
 */
export function skillKey(value: string): string {
  return normalizeSkill(value).toUpperCase().toLowerCase();
}

export type LinkCheck = { ok: true; key: string } | { ok: false; reason: "invalid" | "credentials" };

/**
 * Checks a portfolio link and returns its duplicate key (research R11): lowercase scheme and host, ASCII host,
 * default port dropped, empty path as "/", path and query kept exactly, fragment dropped.
 */
export function checkLink(value: string): LinkCheck {
  const text = value.trim();
  if (!/^https?:\/\//i.test(text)) return { ok: false, reason: "invalid" };
  let url: URL;
  try {
    url = new URL(text);
  } catch {
    return { ok: false, reason: "invalid" };
  }
  if ((url.protocol !== "http:" && url.protocol !== "https:") || !url.hostname) return { ok: false, reason: "invalid" };
  if (url.username || url.password) return { ok: false, reason: "credentials" };
  // URL already lowercases the scheme and host, converts an IDN host to ASCII and drops the default port.
  return { ok: true, key: `${url.protocol}//${url.host}${url.pathname || "/"}${url.search}` };
}
