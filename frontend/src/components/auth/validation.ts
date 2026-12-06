// Client-side checks for the Sign Up and Sign In forms.
//
// These are a user-experience aid ONLY (spec FR-016). They are not authoritative: when
// authentication is implemented, the Laravel backend owns validation, including the password
// policy, which is deliberately absent here (FR-012). Limits mirror
// specs/001-account-foundation/data-model.md and are provisional until the backend stage.

export const NAME_MAX = 100;
export const EMAIL_MAX = 254;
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

function nameError(value: string, label: string): string | undefined {
  const trimmed = value.trim();
  if (!trimmed) return `Enter your ${label}.`;
  if (trimmed.length > NAME_MAX) return `Keep your ${label} to ${NAME_MAX} characters or fewer.`;
}

function emailError(value: string): string | undefined {
  const trimmed = value.trim();
  if (!trimmed) return "Enter your email address.";
  if (trimmed.length > EMAIL_MAX || !EMAIL_PATTERN.test(trimmed)) {
    return "Enter an email address like name@example.com.";
  }
}

export function validateSignUp(v: SignUpValues): FieldErrors<SignUpValues> {
  const errors: FieldErrors<SignUpValues> = {
    firstName: nameError(v.firstName, "first name"),
    lastName: nameError(v.lastName, "last name"),
    email: emailError(v.email),
    // Presence only: passwords are never trimmed and have no length or strength rule.
    password: v.password ? undefined : "Create a password.",
    confirmPassword: !v.confirmPassword
      ? "Re-enter your password."
      : v.confirmPassword !== v.password
        ? "Passwords don't match. Enter the same password in both fields."
        : undefined,
    acceptTerms: v.acceptTerms
      ? undefined
      : "Tick the box to agree to the Terms of Service and acknowledge the Privacy Notice.",
  };
  return errors;
}

export function validateSignIn(v: SignInValues): FieldErrors<SignInValues> {
  return {
    email: emailError(v.email),
    password: v.password ? undefined : "Enter your password.",
  };
}
