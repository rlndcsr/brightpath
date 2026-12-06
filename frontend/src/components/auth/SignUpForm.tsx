"use client";

import Link from "next/link";
import { AuthField, Checkbox, Divider, NoticeRegion } from "./AuthField";
import { GoogleButton } from "./GoogleButton";
import { useAuthForm } from "./useAuthForm";
import { EMAIL_MAX, NAME_MAX, validateSignUp, type SignUpValues } from "./validation";

const initial: SignUpValues = {
  firstName: "",
  lastName: "",
  email: "",
  password: "",
  confirmPassword: "",
  acceptTerms: false,
};

const FORM_NOTICE =
  "Account creation isn't available yet. BrightPath accounts aren't connected in this preview, so nothing you entered was sent or saved.";
const GOOGLE_NOTICE = "Google sign-in isn't available yet. Nothing was sent to Google.";

const inlineLink =
  "font-semibold text-navy underline decoration-navy/35 underline-offset-[3px] transition-colors hover:decoration-navy";

export function SignUpForm({ labelledBy }: { labelledBy: string }) {
  const form = useAuthForm(initial, validateSignUp);

  return (
    <>
      <GoogleButton onPress={() => form.showGoogleNotice(GOOGLE_NOTICE)} />
      <NoticeRegion notice={form.notice} source="google" />

      <Divider />

      {/* noValidate: our accessible messages replace browser bubbles. method="post", nameless
          inputs and a submit disabled until hydration keep values from ever leaving the page (FR-039). */}
      <form
        noValidate
        method="post"
        aria-labelledby={labelledBy}
        onSubmit={(e) => form.onSubmit(e, FORM_NOTICE)}
        className="rounded-[28px] bg-white p-6 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)] ring-1 ring-navy/8 sm:p-8"
      >
        <div className="grid gap-4">
          <div className="grid gap-4 sm:grid-cols-2">
            <AuthField label="First name" type="text" autoComplete="given-name" maxLength={NAME_MAX} {...form.field("firstName")} />
            <AuthField label="Last name" type="text" autoComplete="family-name" maxLength={NAME_MAX} {...form.field("lastName")} />
          </div>
          <AuthField label="Email address" type="email" autoComplete="email" maxLength={EMAIL_MAX} placeholder="you@example.com" {...form.field("email")} />
          <AuthField label="Password" type="password" autoComplete="new-password" toggleName="password" placeholder="Create a password" {...form.field("password")} />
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

        <button type="submit" disabled={!form.ready} className="btn btn-primary mt-6 w-full rounded-full! disabled:cursor-not-allowed disabled:opacity-55">
          Create Account
        </button>
        <noscript>
          <p className="mt-3 text-center text-[13px] text-ink">This form needs JavaScript. Accounts aren&apos;t available in this preview yet.</p>
        </noscript>
        <NoticeRegion notice={form.notice} source="form" />
      </form>
    </>
  );
}
