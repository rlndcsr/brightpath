// Client-side checks for the Sign Up and Sign In forms.
//
// These are a user-experience aid ONLY (spec FR-016, FR-073). The Laravel backend is authoritative for
// every rule, including the common-password blocklist and email uniqueness, which only it can check;
// its 422 field errors are shown on the matching fields. Limits mirror
// specs/001-account-foundation/data-model.md ("Frontend form changes").

export const NAME_MAX = 100;
export const EMAIL_MAX = 255;
export const PASSWORD_MIN = 12;
export const PASSWORD_MAX = 128;
const SIGN_IN_PASSWORD_MAX = 1024;
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

export type SignUpValues = {
  firstName: string;
  lastName: string;
  email: string;
  password: string;
  confirmPassword: string;
  acceptTerms: boolean;
};

export type SignInValues = {
  email: string;
  password: string;
  remember: boolean;
};

export type FieldErrors<V> = Partial<Record<keyof V, string>>;

/** Length in Unicode code points, matching the backend's mb_strlen (not UTF-16 units). */
export function codePoints(value: string): number {
  return Array.from(value).length;
}

function nameError(value: string, label: string): string | undefined {
  const trimmed = value.trim();
  if (!trimmed) return `Enter your ${label}.`;
  if (codePoints(trimmed) > NAME_MAX) return `Keep your ${label} to ${NAME_MAX} characters or fewer.`;
}

function emailError(value: string): string | undefined {
  const trimmed = value.trim();
  if (!trimmed) return "Enter your email address.";
  if (trimmed.length > EMAIL_MAX || !EMAIL_PATTERN.test(trimmed)) {
    return "Enter an email address like name@example.com.";
  }
}

export function validateSignUp(v: SignUpValues): FieldErrors<SignUpValues> {
  // Passwords are never trimmed: spaces anywhere are part of the password.
  const length = codePoints(v.password);
  return {
    firstName: nameError(v.firstName, "first name"),
    lastName: nameError(v.lastName, "last name"),
    email: emailError(v.email),
    password: !v.password
      ? "Create a password."
      : length < PASSWORD_MIN
        ? `Use at least ${PASSWORD_MIN} characters.`
        : length > PASSWORD_MAX
          ? `Use ${PASSWORD_MAX} characters or fewer.`
          : undefined,
    confirmPassword: !v.confirmPassword
      ? "Re-enter your password."
      : v.confirmPassword !== v.password
        ? "Passwords don't match. Enter the same password in both fields."
        : undefined,
    acceptTerms: v.acceptTerms
      ? undefined
      : "Tick the box to agree to the Terms of Service and acknowledge the Privacy Notice.",
  };
}

export function validateSignIn(v: SignInValues): FieldErrors<SignInValues> {
  // No password policy at Sign In: older passwords must still work (FR-054).
  return {
    email: emailError(v.email),
    password: !v.password
      ? "Enter your password."
      : codePoints(v.password) > SIGN_IN_PASSWORD_MAX
        ? `Enter a password of ${SIGN_IN_PASSWORD_MAX.toLocaleString("en")} characters or fewer.`
        : undefined,
  };
}
