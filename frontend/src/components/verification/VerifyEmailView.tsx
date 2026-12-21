"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { SignInForm } from "@/components/auth/SignInForm";
import { ApiError, coachApi, verificationApi } from "@/lib/api";
import { EmailVerificationPrompt } from "./EmailVerificationPrompt";
import { formatWait, useCountdown } from "./useCountdown";

/**
 * `/verify-email` (Feature 003 contracts/ui-routes.md §1; research R13; TC-1; SC-1 Option A).
 *
 * The link carries a one-time token in the URL fragment. It is read once on mount, only when it is `#token=` followed by
 * exactly 43 base64url characters, and the fragment is removed from the address bar immediately. The token lives only
 * in this component's state: never in Web Storage, cookies, a query string, a log or an error. Only the user's press of
 * "Verify my email" sends it, and only `verificationApi.confirm` does. Clearing it, or leaving the page, discards it.
 * The backend decides every outcome; the "invalid" state never says why (SC-1).
 */

const TOKEN_FRAGMENT = /^#token=([A-Za-z0-9_-]{43})$/;
const PATH = "/verify-email";

type Outcome =
  | { kind: "verified" }
  | { kind: "already" }
  | { kind: "expired" }
  | { kind: "invalid" }
  | { kind: "rate_limited" }
  | { kind: "error" }
  | { kind: "inactive" };

type View =
  | "loading"
  | "auth_error"
  | "inactive"
  | "sign_in"
  | "missing_signed_out"
  | "missing"
  | "confirm"
  | "verified"
  | "already"
  | "expired"
  | "invalid"
  | "rate_limited"
  | "error";

const card = "rounded-[28px] bg-white p-6 ring-1 ring-navy/8 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)] sm:p-8";
const headingClass =
  "text-balance font-serif text-[28px] font-medium leading-[1.12] tracking-[-0.02em] text-navy outline-none wrap-anywhere sm:text-[32px]";
const secondary = "btn btn-secondary w-full ring-1 ring-navy/15 sm:w-auto";
const primary = "btn btn-primary w-full sm:w-auto";

export function VerifyEmailView() {
  const auth = useAuth();
  const router = useRouter();
  const { refresh } = auth;

  // The token: read once from the fragment; component state only.
  const [token, setToken] = useState<string | null>(null);
  const [fragmentRead, setFragmentRead] = useState(false);
  const fragmentTaken = useRef(false);
  const [outcome, setOutcome] = useState<Outcome | null>(null);
  const [confirming, setConfirming] = useState(false);
  const confirmingRef = useRef(false);
  const [switching, setSwitching] = useState(false);
  const [switchFailed, setSwitchFailed] = useState(false);
  // Bound to the account it was fetched for, so a switched account never sees another account's draft state.
  const [coachDraftFor, setCoachDraftFor] = useState<{ userId: number; draft: boolean } | null>(null);
  const wait = useCountdown(0);
  const headingRef = useRef<HTMLHeadingElement>(null);
  const lastView = useRef<View | null>(null);

  useEffect(() => {
    // Strict Mode runs effects twice: the second run would find the fragment already removed.
    if (fragmentTaken.current) return;
    fragmentTaken.current = true;
    const hash = window.location.hash;
    const match = TOKEN_FRAGMENT.exec(hash);
    if (hash !== "") window.history.replaceState(null, "", PATH);
    setToken(match ? match[1] : null);
    setFragmentRead(true);
  }, []);

  const user = auth.status === "authenticated" ? auth.user : null;
  const verifiedAccount = user !== null && user.email_verified_at !== null;
  const userId = user?.id ?? null;
  const coachDraft = userId !== null && coachDraftFor?.userId === userId ? coachDraftFor.draft : null;

  let view: View;
  if (!fragmentRead || auth.status === "loading") view = "loading";
  else if (auth.status === "error") view = "auth_error";
  else if (outcome?.kind === "inactive") view = "inactive";
  else if (auth.status !== "authenticated") view = token !== null ? "sign_in" : "missing_signed_out";
  else if (outcome?.kind === "verified") view = "verified";
  else if (outcome?.kind === "already" || verifiedAccount) view = "already";
  else if (outcome) view = outcome.kind;
  else view = token !== null ? "confirm" : "missing";

  // Focus moves to the outcome heading when the view changes (not for the first view shown).
  useEffect(() => {
    if (view === "loading") return;
    if (lastView.current === null) {
      lastView.current = view;
      return;
    }
    if (lastView.current !== view) {
      lastView.current = view;
      headingRef.current?.focus();
    }
  }, [view]);

  // "Continue Coach onboarding" is offered only when a Coach draft exists (the backend says so).
  useEffect(() => {
    if ((view !== "verified" && view !== "already") || userId === null || coachDraft !== null) return;
    let current = true;
    coachApi.status().then(
      ({ data }) => current && setCoachDraftFor({ userId, draft: data.state === "draft" }),
      () => current && setCoachDraftFor({ userId, draft: false }),
    );
    return () => {
      current = false;
    };
  }, [view, userId, coachDraft]);

  async function confirm() {
    if (token === null || confirmingRef.current || wait.remaining > 0) return;
    confirmingRef.current = true;
    setConfirming(true);
    try {
      const result = await verificationApi.confirm(token);
      switch (result.kind) {
        case "verified":
        case "already_verified":
          setToken(null);
          setOutcome({ kind: result.kind === "verified" ? "verified" : "already" });
          void refresh();
          break;
        case "expired":
          setOutcome({ kind: "expired" });
          break;
        case "invalid":
          setOutcome({ kind: "invalid" });
          break;
        case "rate_limited":
          wait.start(result.retryAfter);
          setOutcome({ kind: "rate_limited" });
          break;
      }
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) {
        // The session ended: re-check it; the inline sign-in appears with the token kept.
        setOutcome(null);
        void refresh();
      } else if (error instanceof ApiError && error.status === 403) {
        setToken(null);
        setOutcome({ kind: "inactive" });
        void refresh();
      } else {
        setOutcome({ kind: "error" });
      }
    } finally {
      confirmingRef.current = false;
      setConfirming(false);
    }
  }

  async function switchAccount() {
    if (switching) return;
    setSwitching(true);
    setSwitchFailed(false);
    try {
      await auth.logout();
      setOutcome(null);
    } catch {
      setSwitchFailed(true);
    } finally {
      setSwitching(false);
    }
  }

  function cancel() {
    setToken(null);
    router.push("/home");
  }

  const heading = (text: string) => (
    <h1 id="verify-heading" ref={headingRef} tabIndex={-1} className={headingClass}>
      {text}
    </h1>
  );

  const switchControl = token !== null && user !== null && (
    <div className="mt-4">
      <button
        type="button"
        onClick={() => void switchAccount()}
        aria-disabled={switching || undefined}
        className="inline-flex min-h-11 items-center text-[15px] font-semibold text-navy underline decoration-navy/35 underline-offset-[3px] transition-colors hover:decoration-navy aria-disabled:cursor-progress aria-disabled:opacity-80"
      >
        {switching ? "Signing out…" : "Switch account"}
      </button>
      <div role="status">
        {switchFailed && <p className="text-[14px] font-medium leading-snug text-error">We couldn&apos;t sign you out. Please try again.</p>}
      </div>
    </div>
  );

  const verifyLabel = confirming ? "Verifying…" : wait.remaining > 0 ? `Try again in ${formatWait(wait.remaining)}` : "Verify my email";
  const verifyButton = (label = verifyLabel) => (
    <button
      type="button"
      onClick={() => void confirm()}
      aria-disabled={confirming || wait.remaining > 0 || undefined}
      aria-busy={confirming || undefined}
      className={`${primary} tabular-nums aria-disabled:cursor-progress aria-disabled:opacity-80`}
    >
      {label}
    </button>
  );

  const continueLinks = (
    <div className="mt-6 flex flex-col gap-3 sm:flex-row">
      <Link href="/home" className={primary}>
        Go to Home
      </Link>
      {coachDraft === true && (
        <Link href="/coach/onboarding" className={secondary}>
          Continue Coach onboarding
        </Link>
      )}
    </div>
  );

  let body: React.ReactNode;
  switch (view) {
    case "loading":
      body = (
        <div aria-busy="true" className={card}>
          <span className="sr-only" role="status">
            Loading…
          </span>
          <div aria-hidden="true" className="animate-pulse motion-reduce:animate-none">
            <div className="h-8 w-2/3 rounded-full bg-navy/8" />
            <div className="mt-5 h-4 w-full rounded-full bg-navy/6" />
            <div className="mt-3 h-4 w-3/4 rounded-full bg-navy/6" />
            <div className="mt-7 h-11 w-48 rounded-full bg-navy/8" />
          </div>
        </div>
      );
      break;

    case "auth_error":
      body = (
        <section aria-labelledby="verify-heading" className={card}>
          {heading("We couldn't check your account")}
          <p role="alert" className="mt-3 text-[16px] leading-[1.55] text-navy">
            Something went wrong.
          </p>
          <button type="button" onClick={() => void auth.retry()} className={`${primary} mt-6`}>
            Try again
          </button>
        </section>
      );
      break;

    case "inactive":
      body = (
        <section aria-labelledby="verify-heading" className={card}>
          {heading("This account can't be used right now")}
          <p role="alert" className="mt-3 text-[16px] leading-[1.55] text-navy">
            This account can&apos;t be used right now.
          </p>
          <Link href="/login" className={`${secondary} mt-6`}>
            Go to Sign In
          </Link>
        </section>
      );
      break;

    case "sign_in":
      body = (
        <section aria-labelledby="verify-heading">
          <div className="text-center">
            {heading("Sign in to verify your email address.")}
            <p className="mx-auto mt-3 max-w-[400px] text-pretty text-[16px] leading-[1.55] text-ink">
              Use the account that requested the verification email. Your link stays on this page and isn&apos;t sent until you confirm.
            </p>
          </div>
          <div className="mt-6">
            <SignInForm labelledBy="verify-heading" onSignedIn={() => setOutcome(null)} />
          </div>
        </section>
      );
      break;

    case "missing_signed_out":
      body = (
        <section aria-labelledby="verify-heading" className={card}>
          {heading("Verify your email address")}
          <p role="status" className="mt-3 text-[16px] leading-[1.55] text-ink">
            To verify, open the link in your most recent email again.
          </p>
          <Link href="/login" className={`${secondary} mt-6`}>
            Sign In
          </Link>
        </section>
      );
      break;

    case "missing":
      body = (
        <section aria-labelledby="verify-heading" className={card}>
          {heading("Verify your email address")}
          <p role="status" className="mt-3 text-[16px] leading-[1.55] text-ink">
            To verify, open the link in your most recent email again.
          </p>
          <EmailVerificationPrompt className="mt-6" />
        </section>
      );
      break;

    case "confirm":
      body = (
        <section aria-labelledby="verify-heading" className={card}>
          {heading("Verify your email address")}
          <p className="mt-3 text-[16px] leading-[1.55] text-ink">
            You&apos;re signed in as <strong className="font-semibold text-navy break-all">{user?.email}</strong>. Select the
            button to verify this email address.
          </p>
          <div className="mt-6 flex flex-col gap-3 sm:flex-row">
            {verifyButton()}
            <button type="button" onClick={cancel} className={secondary}>
              Cancel
            </button>
          </div>
          {switchControl}
        </section>
      );
      break;

    case "verified":
      body = (
        <section aria-labelledby="verify-heading" className={card}>
          {heading("Email verified")}
          <p role="status" className="mt-3 text-[16px] leading-[1.55] text-navy">
            Your email address is verified.
          </p>
          {continueLinks}
        </section>
      );
      break;

    case "already":
      body = (
        <section aria-labelledby="verify-heading" className={card}>
          {heading("Already verified")}
          <p role="status" className="mt-3 text-[16px] leading-[1.55] text-navy">
            Your email address is already verified.
          </p>
          {continueLinks}
          {switchControl}
        </section>
      );
      break;

    case "expired":
      body = (
        <section aria-labelledby="verify-heading" className={card}>
          {heading("This link has expired")}
          <p role="status" className="mt-3 text-[16px] leading-[1.55] text-navy">
            This verification link has expired. Request a new email to continue.
          </p>
          <EmailVerificationPrompt className="mt-6" />
          {switchControl}
        </section>
      );
      break;

    case "invalid":
      body = (
        <section aria-labelledby="verify-heading" className={card}>
          {heading("Unable to verify your email")}
          <div role="alert" className="mt-3 grid gap-2 text-[16px] leading-[1.55] text-navy">
            <p>This verification link may be invalid, expired, or associated with a different account.</p>
            <p>Make sure you&apos;re signed in to the account that requested the verification email, or request a new link.</p>
          </div>
          <EmailVerificationPrompt idleLabel="Request a new verification email" className="mt-6" />
          {switchControl}
        </section>
      );
      break;

    case "rate_limited":
      body = (
        <section aria-labelledby="verify-heading" className={card}>
          {heading("Too many attempts")}
          <p role="status" className="mt-3 text-[16px] leading-[1.55] text-navy">
            {wait.remaining > 0
              ? `Too many verification attempts. Try again in ${formatWait(wait.remaining)}.`
              : "You can try again now."}
          </p>
          <div className="mt-6">{verifyButton()}</div>
          {switchControl}
        </section>
      );
      break;

    case "error":
      body = (
        <section aria-labelledby="verify-heading" className={card}>
          {heading("We couldn't verify your email")}
          <p role="alert" className="mt-3 text-[16px] leading-[1.55] text-navy">
            Something went wrong.
          </p>
          <div className="mt-6">{verifyButton(confirming ? "Verifying…" : "Retry")}</div>
          {switchControl}
        </section>
      );
      break;
  }

  return (
    <div className="sky grain relative min-h-[80vh] pb-20 pt-[88px]">
      <div className="relative mx-auto w-full max-w-[520px] px-5 pt-10 sm:pt-14">{body}</div>
    </div>
  );
}
