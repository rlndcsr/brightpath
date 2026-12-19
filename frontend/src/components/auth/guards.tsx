"use client";

import { useRouter } from "next/navigation";
import { useEffect } from "react";
import { useNavigation } from "@/components/navigation/NavigationBlocker";
import { useAuth } from "./AuthProvider";

// Client-side route guards. They are a user-experience layer only: the backend refuses every protected
// request on its own (FR-071). Redirects use fixed internal paths and router.replace, so Back never
// returns to a page the user may no longer see.

/** Where a signed-in user lands after Sign In, Sign Up, or visiting an auth page (contracts/ui-routes.md, Increment 4). */
export const SIGNED_IN_HOME = "/home";

/**
 * Renders children only once the backend has confirmed the session. The redirect to Sign In is a forced one
 * (Feature 002 FR-108, security precedence): `forceNavigate()` is never blocked or delayed by unsaved changes, shows
 * no dialog, and the unsaved input is discarded with the unmounted page.
 */
export function RequireAuth({ children }: { children: React.ReactNode }) {
  const auth = useAuth();
  const { forceNavigate } = useNavigation();

  useEffect(() => {
    if (auth.status === "unauthenticated") forceNavigate("/login");
  }, [auth.status, forceNavigate]);

  if (auth.status === "authenticated") return <>{children}</>;

  if (auth.status === "error") {
    return (
      <div className="mx-auto w-full max-w-[560px] px-5 py-16 text-center">
        <div className="rounded-[28px] bg-white p-8 ring-1 ring-navy/8 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)]">
          <p role="alert" className="text-[16px] leading-[1.55] text-navy">
            We couldn&apos;t check your account right now.
          </p>
          <button type="button" onClick={() => void auth.retry()} className="btn btn-primary mt-6">
            Try again
          </button>
        </div>
      </div>
    );
  }

  // loading, or unauthenticated while the redirect happens: a neutral skeleton with no personal data.
  return <AccountSkeleton />;
}

/** Sends a confirmed, signed-in user from the Sign In and Sign Up pages to Home. */
export function RedirectIfAuthenticated({ children }: { children: React.ReactNode }) {
  const auth = useAuth();
  const router = useRouter();

  useEffect(() => {
    if (auth.status === "authenticated") router.replace(SIGNED_IN_HOME);
  }, [auth.status, router]);

  return <>{children}</>;
}

function AccountSkeleton() {
  return (
    <div aria-busy="true" aria-live="polite" className="w-full max-w-[720px] pb-16 pt-6 sm:pt-8">
      <span className="sr-only">Loading your account…</span>
      <div aria-hidden="true" className="animate-pulse motion-reduce:animate-none">
        <div className="h-10 w-2/3 rounded-full bg-navy/8" />
        <div className="mt-4 h-5 w-1/2 rounded-full bg-navy/6" />
        <div className="mt-10 rounded-[28px] bg-white p-8 ring-1 ring-navy/8">
          <div className="grid gap-5">
            {[0, 1, 2, 3].map((row) => (
              <div key={row} className="h-5 w-full rounded-full bg-navy/6" />
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}
