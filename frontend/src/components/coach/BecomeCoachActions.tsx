"use client";

import { useAuth } from "@/components/auth/AuthProvider";
import { GuardedLink } from "@/components/navigation/NavigationBlocker";
import { Arrow } from "@/components/SiteHeader";

/**
 * Actions on the public Become a Coach page (FR-071, FR-073; contracts/ui-routes.md §1). Guests (and everyone while
 * the session is still being checked) see Sign In and Sign Up. A signed-in member sees one action that leads to the
 * Coach workspace, where `CoachGate` sends them to the entry for their backend-confirmed state (onboarding for `none`
 * and `draft`). This public page requests and shows no Coach, draft or account data, so the label is the same for
 * every state.
 */
export function BecomeCoachActions() {
  const signedIn = useAuth().status === "authenticated";

  if (signedIn) {
    return (
      <GuardedLink href="/coach/dashboard" className="btn btn-primary gap-2">
        Go to Coach workspace <Arrow />
      </GuardedLink>
    );
  }

  return (
    <>
      <GuardedLink href="/login" className="btn btn-primary pr-9">
        Sign in to get started
      </GuardedLink>
      <GuardedLink href="/signup" className="btn btn-secondary ring-1 ring-navy/10">
        Sign Up <Arrow />
      </GuardedLink>
    </>
  );
}
