"use client";

import { useRef, useState } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { ApiError, verificationApi } from "@/lib/api";
import { formatWait, useCountdown } from "./useCountdown";

/**
 * The shared "send a verification email" action (Feature 003 contracts/ui-routes.md §4; FR-019, FR-024, FR-026).
 *
 * The backend decides every outcome. "Sent" means the mail server accepted the message, never that it arrived. The
 * countdown starts from the server's `retry_after` (or from `initialCooldown`, the seconds still remaining for a
 * request the caller already knows about, such as the registration notice) and is never shorter than it. Nothing is
 * ever retried automatically: every request is the user's own press of the button.
 */

type Phase =
  | { kind: "idle" }
  | { kind: "sending" }
  | { kind: "sent"; minutes: number }
  | { kind: "limited"; message: string }
  | { kind: "unconfirmed"; message: string }
  | { kind: "verified" }
  | { kind: "session" }
  | { kind: "restricted" }
  | { kind: "error" };

const TEXT = {
  verified: "Your email address is already verified.",
  session: "Your session has ended. Please sign in again.",
  restricted: "This account can't be used right now.",
  error: "Something went wrong.",
  throttle: "That was too quick. Please wait a moment before trying again.",
} as const;

export function EmailVerificationPrompt({
  initialCooldown = 0,
  onVerified,
  idleLabel = "Send verification email",
  className = "",
}: {
  /** Seconds still to wait before a new request is allowed (0 when none is known). */
  initialCooldown?: number;
  /** Called after the backend reported that the account is verified (409) and the session was re-read. */
  onVerified?: () => void;
  /** The button text before any request, for surfaces that word the action differently. */
  idleLabel?: string;
  className?: string;
}) {
  const auth = useAuth();
  const { refresh } = auth;
  const [phase, setPhase] = useState<Phase>({ kind: "idle" });
  const [attempted, setAttempted] = useState(false);
  const { remaining, start } = useCountdown(initialCooldown);
  const busy = useRef(false);

  const verified = phase.kind === "verified" || (auth.user !== null && auth.user.email_verified_at !== null);
  const sending = phase.kind === "sending";
  const waiting = remaining > 0;
  const disabled = sending || waiting;

  async function send() {
    if (busy.current || waiting) return;
    busy.current = true;
    setPhase({ kind: "sending" });
    try {
      const outcome = await verificationApi.send();
      setAttempted(true);
      switch (outcome.kind) {
        case "sent":
          start(outcome.retryAfter);
          setPhase({ kind: "sent", minutes: outcome.expiresInMinutes });
          break;
        case "unconfirmed":
          start(outcome.retryAfter);
          setPhase({ kind: "unconfirmed", message: outcome.message });
          break;
        case "rate_limited":
          start(outcome.retryAfter);
          setPhase({ kind: "limited", message: outcome.reason === "throttle" ? TEXT.throttle : outcome.message });
          break;
        case "already_verified":
          setPhase({ kind: "verified" });
          await refresh();
          onVerified?.();
          break;
      }
    } catch (error) {
      setAttempted(true);
      if (error instanceof ApiError && error.status === 401) {
        setPhase({ kind: "session" });
        void refresh();
      } else if (error instanceof ApiError && error.status === 403) {
        setPhase({ kind: "restricted" });
        void refresh();
      } else {
        setPhase({ kind: "error" });
      }
    } finally {
      busy.current = false;
    }
  }

  let message: string | null = null;
  switch (phase.kind) {
    case "sent": {
      const address = auth.user?.email ? ` to ${auth.user.email}` : "";
      message = `We've sent a verification link${address}. It expires in ${phase.minutes} minutes. If it doesn't arrive, check your spam folder or request another when the timer ends.`;
      break;
    }
    case "limited":
    case "unconfirmed":
      message = phase.message;
      break;
    case "session":
      message = TEXT.session;
      break;
    case "restricted":
      message = TEXT.restricted;
      break;
    case "error":
      message = TEXT.error;
      break;
  }
  if (verified) message = TEXT.verified;

  const label = sending
    ? "Sending…"
    : waiting
      ? `Try again in ${formatWait(remaining)}`
      : phase.kind === "error"
        ? "Try again"
        : attempted
          ? "Send another email"
          : idleLabel;

  const isError = phase.kind === "error" || phase.kind === "restricted" || phase.kind === "session";

  return (
    <div className={className}>
      <div role="status" className={message ? "mb-3" : undefined}>
        {message && (
          <p className={`text-[14px] leading-snug wrap-anywhere ${isError ? "font-medium text-error" : "text-navy"}`}>{message}</p>
        )}
      </div>
      {!verified && phase.kind !== "restricted" && (
        <button
          type="button"
          onClick={() => void send()}
          aria-disabled={disabled || undefined}
          aria-busy={sending || undefined}
          className={`btn btn-secondary w-full tabular-nums ring-1 ring-navy/15 sm:w-auto sm:min-w-[15.5rem] ${
            waiting ? "cursor-not-allowed opacity-60" : "aria-disabled:cursor-progress aria-disabled:opacity-80"
          }`}
        >
          {label}
        </button>
      )}
    </div>
  );
}
