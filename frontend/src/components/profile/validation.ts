// Client-side checks for the profile form: a user-experience aid ONLY (BR-18, FR-092). Laravel is
// authoritative; its 422 field errors replace these. Limits and wording mirror data-model.md (Increment 3) and
// contracts/profile-api.md.

import { codePoints, type FieldErrors } from "@/components/auth/validation";
import type { ProfileFields } from "@/lib/api";

export type ProfileFormValues = {
  firstName: string;
  middleName: string;
  lastName: string;
  suffix: string;
  displayName: string;
  bio: string;
  mobileNumber: string;
};

export const BIO_MAX = 500;
export const LIMITS = { firstName: 100, middleName: 100, lastName: 100, suffix: 20, displayName: 100 } as const;

const LABELS = {
  firstName: "first name",
  middleName: "middle name",
  lastName: "last name",
  suffix: "suffix",
  displayName: "display name",
} as const;

/** Backend field → form field. */
export const FIELD_MAP: Record<keyof ProfileFields, keyof ProfileFormValues> = {
  first_name: "firstName",
  middle_name: "middleName",
  last_name: "lastName",
  suffix: "suffix",
  display_name: "displayName",
  bio: "bio",
  mobile_number: "mobileNumber",
};

// Same character rules as the backend: no control or bidirectional override/isolate characters in names; the bio
// additionally allows line breaks and tabs.
const NAME_FORBIDDEN = /[\p{Cc}‪-‮⁦-⁩]/u;
const BIO_FORBIDDEN = /[\u0000-\u0008\u000B-\u001F\u007F-\u009F‪-‮⁦-⁩]/u;
const MOBILE_MESSAGE = "Enter a Philippine mobile number, like 0917 123 4567.";

/** 0917 123 4567, 639171234567 or +63 917 123 4567 → +639171234567; otherwise null. Mirrors the backend. */
export function normalizeMobile(value: string): string | null {
  const digits = value.replace(/[\s\-.()]/g, "");
  const match = digits.match(/^(?:\+?63|0)(9\d{9})$/);
  return match ? `+63${match[1]}` : null;
}

/** +639171234567 → +63 917 123 4567 (display only). */
export function formatMobile(value: string): string {
  const match = value.match(/^\+63(\d{3})(\d{3})(\d{4})$/);
  return match ? `+63 ${match[1]} ${match[2]} ${match[3]}` : value;
}

export function validateProfile(v: ProfileFormValues): FieldErrors<ProfileFormValues> {
  const errors: FieldErrors<ProfileFormValues> = {};

  for (const field of Object.keys(LIMITS) as (keyof typeof LIMITS)[]) {
    const value = v[field].trim();
    const label = LABELS[field];
    if (!value) {
      if (field === "firstName" || field === "lastName") errors[field] = `Enter your ${label}.`;
    } else if (codePoints(value) > LIMITS[field]) {
      errors[field] = `Keep your ${label} to ${LIMITS[field]} characters or fewer.`;
    } else if (NAME_FORBIDDEN.test(value)) {
      errors[field] = `Remove unsupported characters from your ${label}.`;
    }
  }

  const bio = v.bio.replace(/\r\n?/g, "\n").trim();
  if (codePoints(bio) > BIO_MAX) errors.bio = `Keep your bio to ${BIO_MAX} characters or fewer.`;
  else if (BIO_FORBIDDEN.test(bio)) errors.bio = "Remove unsupported characters from your bio.";

  const mobile = v.mobileNumber.trim();
  if (mobile && normalizeMobile(mobile) === null) errors.mobileNumber = MOBILE_MESSAGE;

  return errors;
}

/** Saved profile → form values (null shown as empty). */
export function toFormValues(p: ProfileFields): ProfileFormValues {
  // Key order is the on-screen field order: a failed submit focuses the first invalid field in this order.
  return {
    firstName: p.first_name,
    lastName: p.last_name,
    middleName: p.middle_name ?? "",
    suffix: p.suffix ?? "",
    displayName: p.display_name ?? "",
    mobileNumber: p.mobile_number ? formatMobile(p.mobile_number) : "",
    bio: p.bio ?? "",
  };
}

/** Form values → PATCH body. All seven fields are sent; empty optional values clear the field. */
export function toUpdate(v: ProfileFormValues): ProfileFields {
  const optional = (value: string) => (value.trim() === "" ? null : value);
  return {
    first_name: v.firstName,
    middle_name: optional(v.middleName),
    last_name: v.lastName,
    suffix: optional(v.suffix),
    display_name: optional(v.displayName),
    bio: optional(v.bio),
    mobile_number: optional(v.mobileNumber),
  };
}
