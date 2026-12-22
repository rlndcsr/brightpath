"use client";

import { useEffect, useRef, useState } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { Icon, type IconName } from "@/components/dashboard/icons";
import { GuardedLink } from "@/components/navigation/NavigationBlocker";
import { ApiError, coachApi, type CoachDashboardData, type CoachStatus } from "@/lib/api";
import { initials } from "@/lib/initials";
import { CoachGate } from "./CoachGate";
import { useCoachStatus, useOneTimeNotice } from "./CoachStatusProvider";
import { useObjectUrls, useSavedPhotoUrl } from "./PhotoField";

/**
 * Coach Dashboard (`GET /api/v1/coach/dashboard`; contracts/ui-routes.md §5; FR-064 to FR-070, FR-077, OD-4c).
 *
 * Everything shown comes from the backend: the profile summary, the completeness percentage (text and a progressbar),
 * the next suggestion, the readiness checklist and the verification rows. Active Services, Upcoming Sessions, Booking
 * Requests and Total Earnings are fixed "Coming soon" content: no value, no 0 and no ₱0.00. No rating, badge or
 * completed future milestone is ever shown. Verification is private to the Coach and carries no badge.
 */

const METRICS: { label: string; icon: IconName }[] = [
  { label: "Active Services", icon: "services" },
  { label: "Upcoming Sessions", icon: "bookings" },
  { label: "Booking Requests", icon: "inbox" },
  { label: "Total Earnings", icon: "wallet" },
];

const STATUS_LABEL: Record<string, string> = { active: "Active", paused: "Paused" };

const CHECKLIST_LABEL: Record<string, string> = {
  profile_setup: "Set up your Coach profile",
  identity_verification: "Verify your identity",
  first_service: "Create your first service",
  availability: "Set your availability",
};

const VERIFICATION_LABEL: Record<string, string> = {
  identity: "Identity verification",
  credential: "Credential verification",
  mobile: "Mobile number verification",
  financial: "Financial verification",
};

const SUGGESTION_LABEL: Record<string, string> = {
  headline: "Add a professional headline",
  introduction: "Write a professional introduction",
  languages: "Choose the languages you coach in",
  learning_areas: "Choose your learning areas",
  skills: "Add your subjects and skills",
  photo: "Add a profile photo",
  experience: "Add your relevant experience",
  education: "Add your education",
  certifications: "Add your certifications",
  portfolio_links: "Add a portfolio or professional link",
};

/** `/coach/dashboard`: the gate admits Active and Paused only (contracts/ui-routes.md §2). */
export function CoachDashboardPage({ createServiceHref }: { createServiceHref?: string } = {}) {
  return <CoachGate page="dashboard">{(coach) => <CoachDashboard coach={coach} createServiceHref={createServiceHref} />}</CoachGate>;
}

type Phase = "loading" | "ready" | "error";

export function CoachDashboard({ coach, createServiceHref }: { coach: CoachStatus; createServiceHref?: string }) {
  const auth = useAuth();
  const { user } = auth;
  const coachStatus = useCoachStatus();
  const urls = useObjectUrls();
  // The activation confirmation is taken once and shown on this page only.
  const { message, announced } = useOneTimeNotice("dashboard");
  const [phase, setPhase] = useState<Phase>("loading");
  const [data, setData] = useState<CoachDashboardData | null>(null);
  const sequence = useRef(0);
  const photoUrl = useSavedPhotoUrl(data?.summary.photo?.id ?? null, urls);

  async function load() {
    const id = ++sequence.current;
    try {
      const response = await coachApi.dashboard();
      if (id !== sequence.current) return;
      setData(response.data);
      setPhase("ready");
    } catch (error) {
      if (id !== sequence.current) return;
      if (error instanceof ApiError && (error.status === 401 || error.status === 403)) {
        // Contracts §0.4: re-check the session first, then the Coach state (the gate follows a state change).
        const status = await auth.refresh();
        if (id !== sequence.current) return;
        if (status === "authenticated") void coachStatus.refresh();
      } else if (error instanceof ApiError && error.status === 404) void coachStatus.refresh();
      // A failed reload keeps the confirmed data on screen; a failed first load shows the error card.
      setPhase((current) => (current === "ready" ? current : "error"));
    }
  }
  const loadRef = useRef(load);
  useEffect(() => {
    loadRef.current = load;
  });

  // Loads on arrival and again when the backend-confirmed state or status revision changes.
  const { state, status_revision: statusRevision } = coach;
  useEffect(() => {
    void loadRef.current();
  }, [state, statusRevision]);

  if (!user) return null;
  const summary = data?.summary;
  const firstName = summary?.account_name.first_name ?? user.profile?.first_name ?? "";
  const lastName = summary?.account_name.last_name ?? user.profile?.last_name ?? "";
  const status = STATUS_LABEL[coach.state] ?? "";
  const paused = coach.state === "paused";

  return (
    <div className="rise w-full pb-16 pt-6 sm:pt-8">
      <div role="status" className={announced ? "mb-6" : undefined}>
        {announced && (
          <p className="flex items-start gap-2.5 rounded-xl border border-mint/50 bg-mint/12 px-4 py-3 text-[14px] font-medium leading-snug text-navy">
            <Icon name="check" size={18} className="mt-px shrink-0 text-success" />
            {message}
          </p>
        )}
      </div>

      <section aria-labelledby="coach-welcome" className="on-dark relative overflow-hidden rounded-[20px] bg-navy text-white">
        <BannerArt />
        <div className="relative max-w-[640px] px-6 py-8 sm:px-10 sm:py-10">
          <h1
            id="coach-welcome"
            className="text-balance font-serif text-[32px] font-medium leading-[1.08] tracking-[-0.025em] wrap-anywhere sm:text-[40px]"
          >
            Welcome, <em className="font-semibold text-sun">{firstName}</em>
          </h1>
          <p className="mt-3 inline-flex items-center gap-2 rounded-full border border-white/20 px-3 py-1 text-[14px] font-semibold text-white">
            <span aria-hidden="true" className={`size-2 rounded-full ${paused ? "bg-sun" : "bg-mint"}`} />
            Coach status: {status}
          </p>
          <p className="mt-4 text-pretty text-[16px] leading-[1.6] text-white/80">
            Build your coaching presence on BrightPath. Share what you offer, keep your profile up to date and get ready to
            connect with learners.
          </p>
          <div className="mt-6 flex flex-col gap-2.5 sm:flex-row">
            {coach.capabilities.view_profile && (
              <GuardedLink href="/coach/profile" className="btn border-white bg-white text-navy hover:bg-sky-pale">
                View Coach Profile
                <Icon name="arrowRight" size={18} className="arrow" />
              </GuardedLink>
            )}
            {createServiceHref ? (
              // Presentation prototype only (see app/(dashboard)/coach/dashboard/page.tsx).
              <GuardedLink href={createServiceHref} className="btn btn-on-dark gap-2">
                <Icon name="plus" size={18} />
                Create a Service
              </GuardedLink>
            ) : (
              <SoonButton className="btn btn-on-dark gap-2 opacity-75">
                <Icon name="plus" size={18} />
                Create a Service
              </SoonButton>
            )}
          </div>
        </div>
      </section>

      {paused && (
        <p className="mt-6 flex flex-wrap items-start gap-x-2.5 gap-y-1 rounded-xl border border-sun bg-sun-soft/45 px-4 py-3 text-[15px] font-medium leading-snug text-navy">
          <span className="flex items-start gap-2.5">
            <Icon name="info" size={18} className="mt-px shrink-0 text-warning" />
            Your Coach participation is paused.
          </span>
          <GuardedLink href="/coach/profile#lifecycle" className="rounded font-semibold text-navy underline decoration-navy/40 underline-offset-4 hover:decoration-navy">
            Go to your Coach status
          </GuardedLink>
        </p>
      )}

      {/* The four modules aren't built yet: one quiet strip, never a value, a 0 or ₱0.00 (FR-077). */}
      <section aria-label="Overview" className="surface mt-6 grid grid-cols-2 lg:grid-cols-4">
        {METRICS.map(({ label, icon }, i) => (
          <div
            key={label}
            className={`flex items-start gap-3 px-5 py-4 ${i % 2 === 1 ? "border-l border-navy/8" : ""} ${i >= 2 ? "border-t border-navy/8 lg:border-t-0" : ""} ${i === 2 ? "lg:border-l" : ""}`}
          >
            <Icon name={icon} size={20} className="mt-0.5 shrink-0 text-navy/50" />
            <div className="min-w-0">
              <h2 className="text-[14px] font-semibold leading-tight text-navy">{label}</h2>
              <p className="mt-1 text-[13px] leading-snug text-ink">Coming soon</p>
            </div>
          </div>
        ))}
      </section>

      {phase === "loading" && <DashboardSkeleton />}

      {phase === "error" && (
        <div className="surface mt-6 p-8 text-center">
          <p role="alert" className="text-[16px] leading-[1.55] text-navy">
            We couldn&apos;t load your Coach dashboard details. Check your connection and try again.
          </p>
          <button
            type="button"
            onClick={() => {
              setPhase("loading");
              void load();
            }}
            className="btn btn-primary mt-6"
          >
            Try again
          </button>
        </div>
      )}

      {phase === "ready" && data && (
        <>
          <div className="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
            <section aria-labelledby="checklist-heading" className="surface p-6 sm:p-7">
              <h2 id="checklist-heading" className="font-serif text-[22px] font-medium tracking-[-0.02em] text-navy">
                Getting started
              </h2>
              <ul className="mt-4 divide-y divide-navy/8">
                {data.checklist.map((item) => {
                  // Only profile setup can ever be complete; the other items are future milestones (FR-069).
                  const complete = item.key === "profile_setup" && item.state === "complete";
                  return (
                    <li key={item.key} className="flex items-center gap-3 py-3.5 first:pt-1 last:pb-0">
                      <span
                        aria-hidden="true"
                        className={`inline-flex size-7 shrink-0 items-center justify-center rounded-full ${complete ? "bg-navy text-white" : "border border-dashed border-navy/30 text-navy/45"}`}
                      >
                        {complete ? <Icon name="check" size={16} /> : <Icon name="clock" size={15} />}
                      </span>
                      <span className={`min-w-0 flex-1 text-[15px] font-medium ${complete ? "text-navy" : "text-navy/80"}`}>
                        {CHECKLIST_LABEL[item.key] ?? item.key}
                      </span>
                      <span className={`tag shrink-0 ${complete ? "bg-success/10 text-success" : "tag-muted"}`}>{complete ? "Complete" : "Coming soon"}</span>
                    </li>
                  );
                })}
              </ul>
            </section>

            <section aria-labelledby="profile-heading" className="surface p-6 sm:p-7">
              <h2 id="profile-heading" className="font-serif text-[22px] font-medium tracking-[-0.02em] text-navy">
                Your Coach profile
              </h2>
              <div className="mt-5 flex items-center gap-4">
                <span className="inline-flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-full bg-sky-pale font-serif text-[19px] font-semibold text-navy">
                  {photoUrl ? (
                    // A local object URL from the owner-only endpoint; next/image adds nothing for an in-memory blob.
                    // eslint-disable-next-line @next/next/no-img-element
                    <img src={photoUrl} alt="Your Coach profile photo" className="size-full object-cover" />
                  ) : (
                    <span aria-hidden="true">{initials(firstName, lastName) || <Icon name="profile" />}</span>
                  )}
                </span>
                <div className="min-w-0">
                  <p className="text-[16px] font-semibold text-navy wrap-anywhere">{`${firstName} ${lastName}`.trim()}</p>
                  <p className="mt-0.5 text-[14px] leading-snug text-ink wrap-anywhere">{data.summary.headline?.trim() || "No headline yet"}</p>
                </div>
              </div>

              {data.summary.skills.length > 0 && (
                <ul aria-label="Your top subjects and skills" className="mt-4 flex flex-wrap gap-1.5">
                  {data.summary.skills.slice(0, 5).map((skill) => (
                    <li key={skill} className="tag wrap-anywhere">
                      {skill}
                    </li>
                  ))}
                </ul>
              )}

              <div className="mt-6 border-t border-navy/8 pt-5">
                <div className="flex items-baseline justify-between gap-3">
                  <p id="completeness-label" className="text-[14px] font-semibold text-navy">
                    Profile completeness
                  </p>
                  <p className="font-serif text-[20px] font-medium leading-none tabular-nums text-navy">
                    {data.completeness.percent}%<span className="sr-only"> complete</span>
                  </p>
                </div>
                <div
                  role="progressbar"
                  aria-labelledby="completeness-label"
                  aria-valuemin={0}
                  aria-valuemax={100}
                  aria-valuenow={data.completeness.percent}
                  aria-valuetext={`${data.completeness.percent}% complete`}
                  className="mt-3 h-2 w-full overflow-hidden rounded-full bg-navy/8"
                >
                  <div className="h-full rounded-full bg-navy" style={{ width: `${Math.min(100, Math.max(0, data.completeness.percent))}%` }} />
                </div>
                {data.completeness.suggestions.length > 0 && (
                  <div className="mt-4 rounded-xl bg-canvas px-4 py-3">
                    <p className="text-[13px] font-medium text-ink">Next suggestion</p>
                    <p className="mt-0.5 text-[15px] font-semibold text-navy">
                      {SUGGESTION_LABEL[data.completeness.suggestions[0]] ?? "Complete your profile"}
                    </p>
                    {coach.capabilities.edit_profile && (
                      <GuardedLink
                        href="/coach/profile"
                        className="mt-2 inline-flex min-h-6 items-center gap-1.5 rounded text-[14px] font-semibold text-navy underline decoration-navy/40 underline-offset-4 hover:decoration-navy"
                      >
                        Open My Coach Profile
                      </GuardedLink>
                    )}
                  </div>
                )}
              </div>
            </section>
          </div>

          <section aria-labelledby="verification-heading" className="surface mt-6 p-6 sm:p-7">
            <div className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-2">
              <h2 id="verification-heading" className="font-serif text-[22px] font-medium tracking-[-0.02em] text-navy">
                Verification
              </h2>
              <p className="flex items-start gap-2 text-[14px] leading-snug text-ink">
                <Icon name="lock" size={16} className="mt-0.5 shrink-0 text-navy/55" />
                Verification isn&apos;t available yet, so nothing on your Coach profile is verified. Only you can see this.
              </p>
            </div>
            <ul className="mt-4 grid border-t border-navy/8 sm:grid-cols-2 sm:gap-x-8">
              {data.verification.map((row) => (
                <li key={row.type} className="flex items-center justify-between gap-3 border-b border-navy/8 py-3.5">
                  <span className="text-[15px] font-medium text-navy">{VERIFICATION_LABEL[row.type] ?? row.type}</span>
                  <span className="tag tag-muted shrink-0">{row.available ? "Not verified" : "Coming soon"}</span>
                </li>
              ))}
            </ul>
          </section>
        </>
      )}
    </div>
  );
}

function DashboardSkeleton() {
  return (
    <div aria-busy="true" aria-live="polite" className="mt-6">
      <span className="sr-only">Loading your Coach dashboard…</span>
      <div aria-hidden="true" className="grid animate-pulse gap-6 motion-reduce:animate-none lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        <div className="surface h-64" />
        <div className="surface h-64" />
      </div>
    </div>
  );
}

/** An action whose module isn't built yet: focusable, announced as unavailable, does nothing; "Coming soon" on hover/focus. */
function SoonButton({ className, children }: { className: string; children: React.ReactNode }) {
  return (
    <span className="group relative inline-flex">
      <button type="button" aria-disabled="true" className={`${className} w-full cursor-not-allowed sm:w-auto`}>
        {children}
        <span className="sr-only"> (coming soon)</span>
      </button>
      <span
        aria-hidden="true"
        className="pointer-events-none absolute left-1/2 top-full z-20 mt-2 -translate-x-1/2 whitespace-nowrap rounded-md bg-white px-2 py-1 text-[13px] font-medium text-navy opacity-0 shadow-[0_4px_12px_rgb(27_37_80/0.25)] transition-opacity duration-150 group-focus-within:opacity-100 group-hover:opacity-100"
      >
        Coming soon
      </span>
    </span>
  );
}

function BannerArt() {
  return (
    <svg aria-hidden="true" viewBox="0 0 320 240" fill="none" className="pointer-events-none absolute -right-12 top-1/2 hidden h-[120%] -translate-y-1/2 lg:block">
      <circle cx="210" cy="120" r="110" stroke="var(--color-sky)" strokeOpacity="0.22" strokeWidth="2" />
      <circle cx="210" cy="120" r="74" stroke="var(--color-sky)" strokeOpacity="0.32" strokeWidth="2" />
      <circle cx="210" cy="120" r="38" fill="var(--color-sun)" fillOpacity="0.9" />
      <path d="M20 200 C 90 190, 120 140, 172 120" stroke="var(--color-sky)" strokeOpacity="0.6" strokeWidth="3" strokeLinecap="round" strokeDasharray="2 10" />
    </svg>
  );
}
