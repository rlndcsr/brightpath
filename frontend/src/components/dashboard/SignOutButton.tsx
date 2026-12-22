"use client";

import { useRef, useState } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { useNavigation } from "@/components/navigation/NavigationBlocker";

/**
 * Ends the session on the server, then leaves for /login (FR-061). If the outcome is unknown
 * (network failure or server error), the user stays signed in on screen and can try again (FR-080).
 *
 * Feature 002 (FR-108; contracts/ui-routes.md §3.1): the whole sign-out runs through `guardedNavigate()`. Without
 * unsaved changes it starts at once, exactly as before. With unsaved changes the dialog asks first: Leave without
 * saving signs out at once; Save and exit signs out only after a confirmed save.
 */
export function SignOutButton({
  className = "btn btn-secondary",
  wrapperClassName = "",
  statusClassName = "absolute right-0 top-full z-10 mt-2 w-max max-w-[260px]",
  onSignedOut,
}: {
  className?: string;
  wrapperClassName?: string;
  /** Placement of the failure message. Default: floating below the button. */
  statusClassName?: string;
  onSignedOut?: () => void;
}) {
  const auth = useAuth();
  const { guardedNavigate, forceNavigate } = useNavigation();
  const [busy, setBusy] = useState(false);
  const [failed, setFailed] = useState(false);
  const pending = useRef(false);

  async function signOut() {
    if (pending.current) return;
    pending.current = true;
    setBusy(true);
    setFailed(false);
    try {
      await auth.logout();
      onSignedOut?.();
      forceNavigate("/login");
    } catch {
      setFailed(true);
    } finally {
      pending.current = false;
      setBusy(false);
    }
  }

  return (
    <span className={`relative inline-flex flex-col items-stretch ${wrapperClassName}`}>
      <button
        type="button"
        onClick={() => {
          if (!pending.current) guardedNavigate(signOut);
        }}
        aria-disabled={busy || undefined}
        className={`${className} aria-disabled:cursor-progress`}
      >
        {busy ? "Signing out…" : "Sign Out"}
      </button>
      <span role="status" className={failed ? statusClassName : "sr-only"}>
        {failed && (
          <span className="block rounded-lg border border-error/30 bg-white px-3 py-2.5 text-left text-[13px] font-medium leading-snug text-error shadow-[0_8px_24px_-6px_rgb(27_37_80/0.18)]">
            We couldn&apos;t sign you out. Check your connection and try again.
          </span>
        )}
      </span>
    </span>
  );
}
