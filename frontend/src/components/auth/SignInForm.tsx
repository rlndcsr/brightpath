"use client";

import Link from "next/link";
import { AuthField, Checkbox, Divider, NoticeRegion } from "./AuthField";
import { GoogleButton } from "./GoogleButton";
import { useAuthForm } from "./useAuthForm";
import { EMAIL_MAX, validateSignIn, type SignInValues } from "./validation";

const initial: SignInValues = { email: "", password: "", remember: false };

const FORM_NOTICE =
  "Sign-in isn't available yet. BrightPath accounts aren't connected in this preview, so nothing you entered was sent or saved.";
const GOOGLE_NOTICE = "Google sign-in isn't available yet. Nothing was sent to Google.";

export function SignInForm({ labelledBy }: { labelledBy: string }) {
  const form = useAuthForm(initial, validateSignIn);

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
        onSubmit={(e) => form.onSubmit(e, FORM_NOTICE)}
        className="rounded-[28px] bg-white p-6 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)] ring-1 ring-navy/8 sm:p-8"
      >
        <div className="grid gap-5">
          <AuthField label="Email address" type="email" autoComplete="email" maxLength={EMAIL_MAX} placeholder="you@example.com" {...form.field("email")} />
          <AuthField label="Password" type="password" autoComplete="current-password" toggleName="password" placeholder="Enter your password" {...form.field("password")} />
          <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            {/* Remember me has no effect in this phase and stores nothing (FR-022). */}
            <Checkbox {...form.checkbox("remember")}>Remember me</Checkbox>
            <Link
              href="/forgot-password"
              className="inline-flex min-h-11 items-center text-[14px] font-semibold text-navy underline decoration-navy/35 underline-offset-[3px] transition-colors hover:decoration-navy"
            >
              Forgot password?
            </Link>
          </div>
        </div>

        <button type="submit" disabled={!form.ready} className="btn btn-primary mt-6 w-full rounded-full! disabled:cursor-not-allowed disabled:opacity-55">
          Sign In
        </button>
        <noscript>
          <p className="mt-3 text-center text-[13px] text-ink">This form needs JavaScript. Accounts aren&apos;t available in this preview yet.</p>
        </noscript>
        <NoticeRegion notice={form.notice} source="form" />
      </form>
    </>
  );
}
