"use client";

import { Icon } from "@/components/dashboard/icons";
import { GuardedLink } from "@/components/navigation/NavigationBlocker";
import type { CoachStatus } from "@/lib/api";
import { LifecyclePanel } from "./LifecyclePanel";

/**
 * Coach status panel on `/coach/profile` (contracts/ui-routes.md §2, §6, §6.3; FR-087, FR-090; US7 to US9).
 *
 * It shows only what `GET /api/v1/coach` confirms, with a plain-language explanation per state and the actions the
 * backend grants (`LifecyclePanel`):
 * - `suspended`: only the CR-1 allowlist: "Suspended", the generic `status_explanation` and the list of unavailable
 *   capabilities (FR-090). No reason, date, underlying status or action;
 * - `ineligible`: "Coach features are currently unavailable", without claiming a pause, deactivation or suspension
 *   (FR-087), with Pause (Active only) and Deactivate when granted;
 * - `deactivated`: read-only, with Reactivate only when `capabilities.reactivate`.
 */

/** Dot colour per state; the word beside it always carries the meaning. */
const STATUS_DOT: Record<string, string> = { active: "bg-mint", paused: "bg-sun", deactivated: "bg-navy/35", suspended: "bg-error" };

const STATUS_LABEL: Record<string, string> = {
  active: "Active",
  paused: "Paused",
  deactivated: "Deactivated",
  suspended: "Suspended",
};

/** The unavailable capabilities, from the backend's flags only (FR-090: which capabilities, never why). */
function unavailable(coach: CoachStatus): string[] {
  const c = coach.capabilities;
  return [
    !c.edit_profile && "Editing your Coach profile",
    !c.manage_photo && "Changing your professional photo",
    !c.view_dashboard && "The Coach Dashboard",
    !c.manage_services && "Creating or changing your services",
    !(c.pause || c.resume || c.deactivate || c.reactivate) && "Pausing, resuming, deactivating or reactivating",
  ].filter((item): item is string => typeof item === "string");
}

/** `embedded` is the profile page's panel (an h2, no way-back link); otherwise a standalone page with an h1. */
export function StatusPanel({ coach, embedded = false }: { coach: CoachStatus; embedded?: boolean }) {
  const ineligible = coach.state === "ineligible";
  const label = STATUS_LABEL[coach.state];
  const Heading = embedded ? "h2" : "h1";

  return (
    <div className={embedded ? "" : "rise w-full max-w-[720px] pb-16 pt-6 sm:pt-8"}>
      <section aria-labelledby="coach-status-heading" className="surface p-6 sm:p-7">
        <Heading
          id="coach-status-heading"
          className={`font-serif font-medium leading-[1.12] tracking-[-0.02em] text-navy ${embedded ? "text-[22px]" : "text-[28px] sm:text-[32px]"}`}
        >
          Your Coach status
        </Heading>

        {ineligible ? (
          <>
            <p className="mt-3 text-[16px] leading-[1.6] text-navy">Coach features are currently unavailable.</p>
            <p className="mt-2 text-[15px] leading-[1.6] text-ink">
              Your Coach profile and information are kept, and you can still view them here. Editing, your photo and the
              Coach Dashboard aren&apos;t available right now. Your Learner account isn&apos;t affected.
            </p>
          </>
        ) : (
          <>
            <dl className="mt-4 flex items-center justify-between gap-3 rounded-xl bg-canvas px-4 py-3">
              <dt className="text-[14px] font-medium text-ink">Status</dt>
              <dd className="inline-flex items-center gap-2 text-[16px] font-semibold text-navy">
                <span aria-hidden="true" className={`size-2 rounded-full ${STATUS_DOT[coach.state] ?? "bg-navy/35"}`} />
                {label}
              </dd>
            </dl>
            {coach.state === "active" && (
              <p className="mt-3 text-[15px] leading-[1.6] text-ink">
                Your Coach participation is active. You can edit your profile and photo and use the Coach Dashboard.
              </p>
            )}
            {coach.state === "paused" && (
              <p className="mt-3 text-[15px] leading-[1.6] text-ink">
                Your Coach participation is paused. Your profile is kept and you can still edit it. Resume when you&apos;re
                ready.
              </p>
            )}
            {coach.state === "deactivated" && (
              <p className="mt-3 text-[15px] leading-[1.6] text-ink">
                Your Coach profile is deactivated. Your information is kept but is read-only until you reactivate.
                {!coach.capabilities.reactivate && " Reactivation isn't available for your account right now."}
              </p>
            )}
            {coach.state === "suspended" && (
              <>
                {coach.status_explanation && <p className="mt-3 text-[16px] leading-[1.6] text-navy">{coach.status_explanation}</p>}
                <p className="mt-4 text-[14px] font-semibold text-ink">Currently unavailable</p>
                <ul className="mt-1.5 grid list-disc gap-1 pl-5 text-[15px] leading-[1.55] text-navy">
                  {unavailable(coach).map((item) => (
                    <li key={item}>{item}</li>
                  ))}
                </ul>
              </>
            )}
          </>
        )}

        {embedded && coach.state !== "suspended" && <LifecyclePanel coach={coach} />}

        {!embedded && (
          <div className="mt-7 border-t border-navy/8 pt-6">
            <GuardedLink href="/home" className="btn btn-secondary gap-2">
              Go to Home
              <Icon name="arrowRight" size={18} className="arrow" />
            </GuardedLink>
          </div>
        )}
      </section>
    </div>
  );
}
