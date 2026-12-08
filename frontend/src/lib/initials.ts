/** Two-letter initials for an avatar: first letter of the first and last name (code-point safe). */
export function initials(first: string | null | undefined, last: string | null | undefined): string {
  const letter = (name: string | null | undefined) => Array.from((name ?? "").trim())[0] ?? "";
  return (letter(first) + letter(last)).toLocaleUpperCase();
}
