"use client";

import Link from "next/link";
import { useAuth } from "@/components/auth/AuthProvider";
import { Arrow } from "@/components/SiteHeader";

/**
 * Actions on the public Become a Coach page. Signed-in members go to the Coach setup flow; everyone else (guests,
 * and while the session is still being checked) goes through the existing Sign In / Sign Up flow.
 */
export function BecomeCoachActions() {
  const signedIn = useAuth().status === "authenticated";

  if (signedIn) {
    return (
      <>
        <Link href="/coach/onboarding" className="btn btn-primary pr-9">
          Become a Coach
        </Link>
        <Link href="/home" className="btn btn-secondary ring-1 ring-navy/10">
          My BrightPath <Arrow />
        </Link>
      </>
    );
  }

  return (
    <>
      <Link href="/login" className="btn btn-primary pr-9">
        Sign in to get started
      </Link>
      <Link href="/signup" className="btn btn-secondary ring-1 ring-navy/10">
        Sign Up <Arrow />
      </Link>
    </>
  );
}
