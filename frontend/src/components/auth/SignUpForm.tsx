"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useRegistrationNotice } from "@/components/notices/RegistrationNoticeProvider";
import { ApiError, NetworkError } from "@/lib/api";
import { AuthField, Checkbox, Divider, NoticeRegion } from "./AuthField";
import { useAuth } from "./AuthProvider";
import { SIGNED_IN_HOME } from "./guards";
import { GoogleButton } from "./GoogleButton";
import { mapFieldErrors, SESSION_EXPIRED_MESSAGE, tooManyAttemptsMessage } from "./outcomes";
import { useAuthForm } from "./useAuthForm";
import { EMAIL_MAX, NAME_MAX, PASSWORD_MIN, validateSignUp, type SignUpValues } from "./validation";

const initial: SignUpValues = {
  firstName: "",
  lastName: "",
  email: "",
  password: "",
  confirmPassword: "",
  acceptTerms: false,
};

const GOOGLE_NOTICE = "Google sign-in isn't available yet. Nothing was sent to Google.";

/** Backend field → form field (data-model.md "Frontend form changes"). */
const FIELD_MAP = {
  first_name: "firstName",
  last_name: "lastName",
  email: "email",
  password: "password",
  password_confirmation: "confirmPassword",
} as const;

const inlineLink =
  "font-semibold text-navy underline decoration-navy/35 underline-offset-[3px] transition-colors hover:decoration-navy";

export function SignUpForm({ labelledBy }: { labelledBy: string }) {
  const form = useAuthForm(initial, validateSignUp);
  const auth = useAuth();
  const router = useRouter();
  const { store } = useRegistrationNotice();

  async function createAccount(values: SignUpValues) {
    try {
      // Only these five fields are sent. The Terms/Privacy checkbox is never sent (FR-046).
      const { account, verificationEmail } = await auth.register({
        first_name: values.firstName,
        last_name: values.lastName,
        email: values.email,
        password: values.password,
        password_confirmation: values.confirmPassword,
      });
      // One-time, in-memory notice for Home about the verification email (Feature 003 TC-4); stored before navigating.
      store(account.id, verificationEmail);
      router.replace(SIGNED_IN_HOME);
    } catch (error) {
      if (error instanceof NetworkError) {
        // The account may or may not have been created: check the session instead of resending.
        form.showFormNotice("We couldn't confirm whether your account was created. Checking…");
        const status = await auth.refresh();
        if (status === "authenticated") router.replace(SIGNED_IN_HOME);
        else form.showFormNotice("We couldn't confirm your account. Try signing in before creating the account again.");
        return;
      }
      if (!(error instanceof ApiError)) throw error;

      if (error.status === 422) form.setServerErrors(mapFieldErrors(error.body.errors, FIELD_MAP));
      else if (error.status === 409) {
        // Already signed in (for example in another tab). Go to Home only once the backend confirms it.
        const status = await auth.refresh();
        if (status === "authenticated") router.replace(SIGNED_IN_HOME);
        else if (status === "error") form.showFormNotice("We couldn't reach BrightPath. Check your connection and try again.");
        else form.showFormNotice("Your session has ended. Please try again.");
      } else if (error.status === 403) form.showFormNotice("Account creation isn't available in this environment.");
      else if (error.status === 429) form.showFormNotice(tooManyAttemptsMessage(error));
      else if (error.status === 419) form.showFormNotice(SESSION_EXPIRED_MESSAGE);
      else form.showFormNotice("Something went wrong on our side, and your account wasn't created. Please try again.");
    }
  }

  return (
    <>
      <GoogleButton onPress={() => form.showGoogleNotice(GOOGLE_NOTICE)} />
      <NoticeRegion notice={form.notice} source="google" />

      <Divider />

      {/* noValidate: our accessible messages replace browser bubbles. method="post", nameless
          inputs and a submit disabled until hydration keep values from ever leaving the page
          through a native submission (FR-039); requests go only through the API client. */}
      <form
        noValidate
        method="post"
        aria-labelledby={labelledBy}
        aria-busy={form.submitting || undefined}
        onSubmit={(e) => form.onSubmit(e, createAccount)}
        className="rounded-[28px] bg-white p-6 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)] ring-1 ring-navy/8 sm:p-8"
      >
        <div className="grid gap-4">
          <div className="grid gap-4 sm:grid-cols-2">
            <AuthField label="First name" type="text" autoComplete="given-name" maxLength={NAME_MAX} {...form.field("firstName")} />
            <AuthField label="Last name" type="text" autoComplete="family-name" maxLength={NAME_MAX} {...form.field("lastName")} />
          </div>
          <AuthField label="Email address" type="email" autoComplete="email" maxLength={EMAIL_MAX} placeholder="you@example.com" {...form.field("email")} />
          {/* No maxLength on passwords: the limit counts characters, which the browser attribute does not. */}
          <AuthField
            label="Password"
            type="password"
            autoComplete="new-password"
            toggleName="password"
            placeholder="Create a password"
            hint={`At least ${PASSWORD_MIN} characters. Spaces are allowed, so a short phrase works well.`}
            {...form.field("password")}
          />
          <AuthField
            label="Confirm password"
            type="password"
            autoComplete="new-password"
            toggleName="password confirmation"
            placeholder="Confirm your password"
            {...form.field("confirmPassword")}
          />
          <Checkbox
            {...form.checkbox("acceptTerms")}
            hint="Demo only: nothing is recorded, and neither document is published yet."
          >
            {/* New tab, so checking a document never discards what has been typed. */}
            I agree to the{" "}
            <Link href="/terms" target="_blank" rel="noopener noreferrer" className={inlineLink}>
              Terms of Service<span className="sr-only"> (opens in a new tab)</span>
            </Link>{" "}
            and acknowledge the{" "}
            <Link href="/privacy" target="_blank" rel="noopener noreferrer" className={inlineLink}>
              Privacy Notice<span className="sr-only"> (opens in a new tab)</span>
            </Link>
            .
          </Checkbox>
        </div>

        <button
          type="submit"
          disabled={!form.ready}
          aria-disabled={form.submitting || undefined}
          className="btn btn-primary mt-6 w-full rounded-full! disabled:cursor-not-allowed disabled:opacity-55 aria-disabled:cursor-progress aria-disabled:opacity-80"
        >
          {form.submitting ? "Creating account…" : "Create Account"}
        </button>
        <noscript>
          <p className="mt-3 text-center text-[13px] text-ink">This form needs JavaScript to create an account.</p>
        </noscript>
        <NoticeRegion notice={form.notice} source="form" />
      </form>
    </>
  );
}
