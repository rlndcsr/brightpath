"use client";

import { Icon } from "@/components/dashboard/icons";
import { GuardedLink } from "@/components/navigation/NavigationBlocker";
import type { CoachStatus } from "@/lib/api";

/**
 * Coach status panel on `/coach/profile` (contracts/ui-routes.md §2, §2.1, §6; FR-087). Increment 4 completes it
 * (Reactivate, the Ineligible Pause and Deactivate actions, the suspended capability list).
 *
 * It shows only what `GET /api/v1/coach` confirms: the lifecycle status and, for Suspended, the generic explanation
 * and nothing else (FR-090). For `ineligible` it says that Coach features are unavailable, without claiming a pause,
 * deactivation or suspension (FR-087). It offers no edit, photo, lifecycle, Dashboard or onboarding action, only a
 * way back to Home, so it never suggests a capability the backend has not confirmed (FR-075).
 */

const card = "rounded-[28px] bg-white ring-1 ring-navy/8 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)]";

const STATUS_LABEL: Record<string, string> = {
  active: "Active",
  paused: "Paused",
  deactivated: "Deactivated",
  suspended: "Suspended",
};

/** `embedded` is the profile page's panel (an h2, no way-back link); otherwise a standalone page with an h1. */
export function StatusPanel({ coach, embedded = false }: { coach: CoachStatus; embedded?: boolean }) {
  const ineligible = coach.state === "ineligible";
  const label = STATUS_LABEL[coach.state];
  const Heading = embedded ? "h2" : "h1";

  return (
    <div className={embedded ? "" : "rise w-full max-w-[720px] pb-16 pt-6 sm:pt-8"}>
      <section aria-labelledby="coach-status-heading" className={`${card} p-6 sm:p-8`}>
        <span aria-hidden="true" className="inline-flex size-11 items-center justify-center rounded-xl bg-sky-pale text-navy">
          <Icon name="coach" />
        </span>
        <Heading
          id="coach-status-heading"
          className={`mt-4 font-serif font-medium leading-[1.12] tracking-[-0.02em] text-navy ${embedded ? "text-[24px]" : "text-[28px] sm:text-[32px]"}`}
        >
          Your Coach status
        </Heading>

        {ineligible ? (
          <p className="mt-3 text-[16px] leading-[1.6] text-navy">Coach features are currently unavailable.</p>
        ) : (
          <>
            <dl className="mt-5 grid gap-1 border-t border-navy/8 pt-4">
              <dt className="text-[14px] font-semibold text-ink">Status</dt>
              <dd className="text-[17px] font-semibold text-navy">{label}</dd>
            </dl>
            {coach.state === "paused" && <p className="mt-3 text-[16px] leading-[1.6] text-navy">Your Coach participation is paused.</p>}
            {coach.state === "deactivated" && <p className="mt-3 text-[16px] leading-[1.6] text-navy">Your Coach participation is deactivated.</p>}
            {coach.state === "suspended" && coach.status_explanation && (
              <p className="mt-3 text-[16px] leading-[1.6] text-navy">{coach.status_explanation}</p>
            )}
          </>
        )}

        {!embedded && (
          <div className="mt-7 border-t border-navy/8 pt-6">
            <GuardedLink href="/home" className="btn btn-secondary gap-2 ring-1 ring-navy/10">
              Go to Home
              <Icon name="arrowRight" size={18} className="arrow" />
            </GuardedLink>
          </div>
        )}
      </section>
    </div>
  );
}
