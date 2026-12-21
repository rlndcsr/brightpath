"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { ApiError, NetworkError } from "@/lib/api";
import { AuthField, Checkbox, Divider, NoticeRegion } from "./AuthField";
import { useAuth } from "./AuthProvider";
import { SIGNED_IN_HOME } from "./guards";
import { GoogleButton } from "./GoogleButton";
import { mapFieldErrors, SESSION_EXPIRED_MESSAGE, tooManyAttemptsMessage } from "./outcomes";
import { useAuthForm } from "./useAuthForm";
import { EMAIL_MAX, validateSignIn, type SignInValues } from "./validation";

const initial: SignInValues = { email: "", password: "", remember: false };

const GOOGLE_NOTICE = "Google sign-in isn't available yet. Nothing was sent to Google.";

const FIELD_MAP = { email: "email", password: "password" } as const;

/** Why the user was sent here, held in memory only (contracts/ui-routes.md). */
const REASON_MESSAGES = {
  restricted: "This account can't be used right now.",
  expired: "Your session has ended. Please sign in again.",
} as const;

export function SignInForm({ labelledBy, onSignedIn }: { labelledBy: string; onSignedIn?: () => void }) {
  const form = useAuthForm(initial, validateSignIn);
  const auth = useAuth();
  const router = useRouter();

  async function signIn(values: SignInValues) {
    try {
      await auth.login({ email: values.email, password: values.password, remember: values.remember });
      // `onSignedIn` is only given by /verify-email (Feature 003), which keeps the user on that page.
      if (onSignedIn) onSignedIn();
      else router.replace(SIGNED_IN_HOME);
    } catch (error) {
      if (error instanceof NetworkError) {
        form.showFormNotice("We couldn't reach BrightPath. Check your connection and try again.");
        return;
      }
      if (!(error instanceof ApiError)) throw error;

      if (error.status === 401) form.showFormNotice("The email or password is incorrect.");
      else if (error.status === 403) form.showFormNotice("This account can't be used to sign in right now.");
      else if (error.status === 422) form.setServerErrors(mapFieldErrors(error.body.errors, FIELD_MAP));
      else if (error.status === 429) form.showFormNotice(tooManyAttemptsMessage(error));
      else if (error.status === 409) {
        // Already signed in (for example in another tab). Go to Home only once the backend confirms it.
        const status = await auth.refresh();
        if (status === "authenticated") {
          if (onSignedIn) onSignedIn();
          else router.replace(SIGNED_IN_HOME);
        } else if (status === "error") form.showFormNotice("We couldn't reach BrightPath. Check your connection and try again.");
        else form.showFormNotice(REASON_MESSAGES.expired);
      } else if (error.status === 419) form.showFormNotice(SESSION_EXPIRED_MESSAGE);
      else form.showFormNotice("We couldn't reach BrightPath. Check your connection and try again.");
    }
  }

  const reasonNotice =
    auth.status === "unauthenticated" && auth.reason ? { source: "form" as const, message: REASON_MESSAGES[auth.reason] } : null;

  return (
    <>
      <GoogleButton onPress={() => form.showGoogleNotice(GOOGLE_NOTICE)} />
      <NoticeRegion notice={form.notice} source="google" />

      <Divider />

      {/* Same safeguards as Sign Up: nameless inputs, method="post", submit disabled until hydrated (FR-039). */}
      <form
        noValidate
        method="post"
        aria-labelledby={labelledBy}
        aria-busy={form.submitting || undefined}
        onSubmit={(e) => form.onSubmit(e, signIn)}
        className="rounded-[28px] bg-white p-6 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)] ring-1 ring-navy/8 sm:p-8"
      >
        <div className="grid gap-5">
          <AuthField label="Email address" type="email" autoComplete="email" maxLength={EMAIL_MAX} placeholder="you@example.com" {...form.field("email")} />
          <AuthField label="Password" type="password" autoComplete="current-password" toggleName="password" placeholder="Enter your password" {...form.field("password")} />
          <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            {/* Keeps the user signed in on this device for up to 30 days (FR-058). */}
            <Checkbox {...form.checkbox("remember")}>Remember me</Checkbox>
            <Link
              href="/forgot-password"
              className="inline-flex min-h-11 items-center text-[14px] font-semibold text-navy underline decoration-navy/35 underline-offset-[3px] transition-colors hover:decoration-navy"
            >
              Forgot password?
            </Link>
          </div>
        </div>

        <button
          type="submit"
          disabled={!form.ready}
          aria-disabled={form.submitting || undefined}
          className="btn btn-primary mt-6 w-full rounded-full! disabled:cursor-not-allowed disabled:opacity-55 aria-disabled:cursor-progress aria-disabled:opacity-80"
        >
          {form.submitting ? "Signing in…" : "Sign In"}
        </button>
        <noscript>
          <p className="mt-3 text-center text-[13px] text-ink">This form needs JavaScript to sign in.</p>
        </noscript>
        <NoticeRegion notice={form.notice ?? reasonNotice} source="form" />
      </form>
    </>
  );
}
