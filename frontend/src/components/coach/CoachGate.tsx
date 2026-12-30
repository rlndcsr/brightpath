"use client";

import { useEffect } from "react";
import { useNavigation } from "@/components/navigation/NavigationBlocker";
import type { CoachState, CoachStatus } from "@/lib/api";
import { useCoachStatus } from "./CoachStatusProvider";

/**
 * Backend-confirmed entry for the Coach pages (FR-073, FR-076; contracts/ui-routes.md §2 and §2.1).
 *
 * Renders the page only when it is the allowed page for the state from `GET /api/v1/coach`; otherwise it redirects
 * with `forceNavigate()` (never blocked by unsaved changes) and renders nothing private meanwhile.
 *
 * `/coach/profile` exists since Increment 3, so `deactivated`, `suspended` and `ineligible` are redirected there
 * (ui-routes §2, §2.1). The page offers no action beyond the backend's `capabilities`.
 *
 * `services` (Feature 004 FR-006) admits every state with a Coach profile: the pages are read-only without
 * `manage_services`.
 */

export type CoachPage = "onboarding" | "dashboard" | "profile" | "services";

const ALLOWED: Record<CoachPage, CoachState[]> = {
  onboarding: ["none", "draft"],
  dashboard: ["active", "paused"],
  profile: ["active", "paused", "ineligible", "deactivated", "suspended"],
  services: ["active", "paused", "ineligible", "deactivated", "suspended"],
};

const ENTRY: Partial<Record<CoachState, string>> = {
  none: "/coach/onboarding",
  draft: "/coach/onboarding",
  active: "/coach/dashboard",
  paused: "/coach/dashboard",
  ineligible: "/coach/profile",
  deactivated: "/coach/profile",
  suspended: "/coach/profile",
};

/** Where the gate sends a state that may not see `page`; null when it renders in place. */
function redirectFor(page: CoachPage, state: CoachState): string | null {
  if (ALLOWED[page].includes(state)) return null;
  return ENTRY[state] ?? null;
}

export function CoachGate({ page, children }: { page: CoachPage; children: (coach: CoachStatus) => React.ReactNode }) {
  const { phase, coach, retry } = useCoachStatus();
  const { forceNavigate } = useNavigation();
  const target = phase === "ready" && coach ? redirectFor(page, coach.state) : null;

  useEffect(() => {
    if (target) forceNavigate(target);
  }, [target, forceNavigate]);

  if (phase === "error") {
    return (
      <div className="mx-auto w-full max-w-[560px] px-5 py-16 text-center">
        <div className="surface p-8">
          <p role="alert" className="text-[16px] leading-[1.55] text-navy">
            We couldn&apos;t check your Coach status right now.
          </p>
          <button type="button" onClick={retry} className="btn btn-primary mt-6">
            Try again
          </button>
        </div>
      </div>
    );
  }

  if (phase !== "ready" || !coach || target) return <CoachSkeleton />;
  if (!ALLOWED[page].includes(coach.state)) return <CoachSkeleton />;
  return <>{children(coach)}</>;
}

/** Neutral placeholder with no personal or Coach data. */
export function CoachSkeleton() {
  return (
    <div aria-busy="true" aria-live="polite" className="w-full pb-16 pt-6 sm:pt-8">
      <span className="sr-only">Loading your Coach workspace…</span>
      <div aria-hidden="true" className="animate-pulse motion-reduce:animate-none">
        <div className="h-10 w-2/3 max-w-[480px] rounded-lg bg-navy/8" />
        <div className="mt-4 h-5 w-1/2 max-w-[360px] rounded-md bg-navy/6" />
        <div className="surface mt-10 p-8">
          <div className="grid gap-5">
            {[0, 1, 2, 3].map((row) => (
              <div key={row} className="h-5 w-full rounded-md bg-navy/6" />
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}
