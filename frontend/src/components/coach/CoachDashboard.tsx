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

const card = "rounded-[28px] bg-white ring-1 ring-navy/8 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)]";

const METRICS: { label: string; icon: IconName; tint: string }[] = [
  { label: "Active Services", icon: "services", tint: "bg-sky-pale" },
  { label: "Upcoming Sessions", icon: "bookings", tint: "bg-mint-soft/60" },
  { label: "Booking Requests", icon: "inbox", tint: "bg-lavender-soft/60" },
  { label: "Total Earnings", icon: "wallet", tint: "bg-sun-soft/70" },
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
export function CoachDashboardPage() {
  return <CoachGate page="dashboard">{(coach) => <CoachDashboard coach={coach} />}</CoachGate>;
}

type Phase = "loading" | "ready" | "error";

export function CoachDashboard({ coach }: { coach: CoachStatus }) {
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
          <p className="flex items-start gap-2.5 rounded-2xl bg-mint/15 px-4 py-3 text-[14px] font-medium leading-snug text-navy ring-1 ring-mint/50">
            <Icon name="check" size={18} className="mt-px shrink-0" />
            {message}
          </p>
        )}
      </div>

      <section aria-labelledby="coach-welcome" className="relative overflow-hidden rounded-[28px] bg-navy px-6 py-8 text-white sm:px-10 sm:py-10">
        <BannerArt />
        <div className="relative max-w-[600px]">
          <p className="text-[13px] font-semibold uppercase tracking-[0.08em] text-sky">Coach workspace</p>
          <h1
            id="coach-welcome"
            className="mt-2 text-balance font-serif text-[32px] font-medium leading-[1.08] tracking-[-0.025em] wrap-anywhere sm:text-[40px]"
          >
            Welcome, <em className="font-semibold">{firstName}</em>
          </h1>
          <p className="mt-3 inline-flex items-center gap-2 rounded-full bg-white/12 px-3 py-1 text-[14px] font-semibold text-white">
            <span aria-hidden="true" className={`size-2 rounded-full ${paused ? "bg-sun" : "bg-mint"}`} />
            Coach status: {status}
          </p>
          <p className="mt-4 text-pretty text-[16px] leading-[1.6] text-white/85">
            Build your coaching presence on BrightPath. Share what you offer, keep your profile up to date and get ready to
            connect with learners.
          </p>
          <div className="mt-6 flex flex-col gap-3 sm:flex-row">
            <SoonButton className="btn btn-secondary gap-2 focus-visible:outline-sky!">
              <Icon name="plus" size={18} />
              Create a Service
            </SoonButton>
            {coach.capabilities.view_profile && (
              <GuardedLink href="/coach/profile" className="btn gap-2 text-white ring-1 ring-white/35 focus-visible:outline-sky!">
                View Coach Profile
              </GuardedLink>
            )}
          </div>
        </div>
      </section>

      {paused && (
        <p className="mt-6 flex flex-wrap items-start gap-x-2.5 gap-y-1 rounded-2xl bg-sun-soft/60 px-4 py-3 text-[15px] font-medium leading-snug text-navy ring-1 ring-sun/60">
          <span className="flex items-start gap-2.5">
            <Icon name="info" size={18} className="mt-px shrink-0" />
            Your Coach participation is paused.
          </span>
          <GuardedLink href="/coach/profile#lifecycle" className="rounded font-semibold text-navy underline underline-offset-4">
            Go to your Coach status
          </GuardedLink>
        </p>
      )}

      <section aria-label="Overview" className={`${card} mt-6 grid grid-cols-2 lg:grid-cols-4`}>
        {METRICS.map(({ label, icon, tint }, i) => (
          <div
            key={label}
            className={`p-5 sm:p-6 ${i % 2 === 1 ? "border-l border-navy/8" : ""} ${i >= 2 ? "border-t border-navy/8 lg:border-t-0" : ""} ${i === 2 ? "lg:border-l" : ""}`}
          >
            <div className="flex items-center gap-2.5">
              <span aria-hidden="true" className={`inline-flex size-8 shrink-0 items-center justify-center rounded-lg text-navy ${tint}`}>
                <Icon name={icon} size={18} />
              </span>
              <h2 className="text-[14px] font-semibold leading-tight text-ink">{label}</h2>
            </div>
            <p className="mt-3 font-serif text-[24px] font-medium leading-none tracking-[-0.02em] text-navy sm:text-[26px]">Coming soon</p>
          </div>
        ))}
      </section>

      {phase === "loading" && <DashboardSkeleton />}

      {phase === "error" && (
        <div className={`${card} mt-6 p-8 text-center`}>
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
            <section aria-labelledby="checklist-heading" className={`${card} p-6 sm:p-8`}>
              <h2 id="checklist-heading" className="font-serif text-[24px] font-medium tracking-[-0.015em] text-navy">
                Getting started
              </h2>
              <ul className="mt-5 grid gap-3">
                {data.checklist.map((item) => {
                  // Only profile setup can ever be complete; the other items are future milestones (FR-069).
                  const complete = item.key === "profile_setup" && item.state === "complete";
                  return (
                    <li key={item.key} className="flex items-center gap-3 rounded-2xl bg-canvas px-4 py-3 ring-1 ring-navy/8">
                      <span
                        aria-hidden="true"
                        className={`inline-flex size-8 shrink-0 items-center justify-center rounded-full ${complete ? "bg-navy text-white" : "bg-white text-navy/60 ring-1 ring-navy/12"}`}
                      >
                        {complete ? <Icon name="check" size={18} /> : <Icon name="clock" size={18} />}
                      </span>
                      <span className="min-w-0 flex-1 text-[15px] font-semibold text-navy">{CHECKLIST_LABEL[item.key] ?? item.key}</span>
                      <span className="shrink-0 text-[14px] font-semibold text-ink">{complete ? "Complete" : "Coming soon"}</span>
                    </li>
                  );
                })}
              </ul>
            </section>

            <section aria-labelledby="profile-heading" className={`${card} p-6 sm:p-8`}>
              <h2 id="profile-heading" className="font-serif text-[24px] font-medium tracking-[-0.015em] text-navy">
                Your Coach profile
              </h2>
              <div className="mt-5 flex items-center gap-4">
                <span className="inline-flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-full bg-sky-pale text-[20px] font-semibold text-navy">
                  {photoUrl ? (
                    // A local object URL from the owner-only endpoint; next/image adds nothing for an in-memory blob.
                    // eslint-disable-next-line @next/next/no-img-element
                    <img src={photoUrl} alt="Your Coach profile photo" className="size-full object-cover" />
                  ) : (
                    <span aria-hidden="true">{initials(firstName, lastName) || <Icon name="profile" />}</span>
                  )}
                </span>
                <div className="min-w-0">
                  <p className="text-[17px] font-semibold text-navy wrap-anywhere">{`${firstName} ${lastName}`.trim()}</p>
                  <p className="mt-0.5 text-[14px] leading-snug text-ink wrap-anywhere">{data.summary.headline?.trim() || "No headline yet"}</p>
                </div>
              </div>

              {data.summary.skills.length > 0 && (
                <ul aria-label="Your top subjects and skills" className="mt-4 flex flex-wrap gap-2">
                  {data.summary.skills.slice(0, 5).map((skill) => (
                    <li key={skill} className="inline-flex min-h-8 max-w-full items-center rounded-full bg-sky-pale px-3 text-[13px] font-medium text-navy wrap-anywhere">
                      {skill}
                    </li>
                  ))}
                </ul>
              )}

              <div className="mt-6 border-t border-navy/8 pt-4">
                <div className="flex items-baseline justify-between gap-3">
                  <p id="completeness-label" className="text-[14px] font-semibold text-navy">
                    Profile completeness
                  </p>
                  <p className="text-[14px] font-semibold tabular-nums text-navy">{data.completeness.percent}% complete</p>
                </div>
                <div
                  role="progressbar"
                  aria-labelledby="completeness-label"
                  aria-valuemin={0}
                  aria-valuemax={100}
                  aria-valuenow={data.completeness.percent}
                  aria-valuetext={`${data.completeness.percent}% complete`}
                  className="mt-2 h-2.5 w-full overflow-hidden rounded-full bg-navy/10"
                >
                  <div className="h-full rounded-full bg-navy" style={{ width: `${Math.min(100, Math.max(0, data.completeness.percent))}%` }} />
                </div>
                {data.completeness.suggestions.length > 0 && (
                  <p className="mt-3 text-[14px] leading-snug text-ink">
                    Next suggestion:{" "}
                    <span className="font-semibold text-navy">
                      {SUGGESTION_LABEL[data.completeness.suggestions[0]] ?? "Complete your profile"}
                    </span>
                    {coach.capabilities.edit_profile && (
                      <>
                        {" "}
                        <GuardedLink href="/coach/profile" className="rounded font-semibold text-navy underline underline-offset-4">
                          Open My Coach Profile
                        </GuardedLink>
                      </>
                    )}
                  </p>
                )}
              </div>
            </section>
          </div>

          <section aria-labelledby="verification-heading" className={`${card} mt-6 p-6 sm:p-8`}>
            <h2 id="verification-heading" className="font-serif text-[24px] font-medium tracking-[-0.015em] text-navy">
              Verification
            </h2>
            <p className="mt-2 flex items-start gap-2 text-[14px] leading-snug text-ink">
              <Icon name="lock" size={18} className="mt-px shrink-0" />
              Verification isn&apos;t available yet, so nothing on your Coach profile is verified. Only you can see this.
            </p>
            <ul className="mt-4 grid gap-3 sm:grid-cols-2">
              {data.verification.map((row) => (
                <li key={row.type} className="flex items-center justify-between gap-3 rounded-2xl bg-canvas px-4 py-3 ring-1 ring-navy/8">
                  <span className="text-[15px] font-semibold text-navy">{VERIFICATION_LABEL[row.type] ?? row.type}</span>
                  <span className="shrink-0 text-[14px] font-semibold text-ink">{row.available ? "Not verified" : "Coming soon"}</span>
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
        <div className="h-64 rounded-[28px] bg-white ring-1 ring-navy/8" />
        <div className="h-64 rounded-[28px] bg-white ring-1 ring-navy/8" />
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
        className="pointer-events-none absolute left-1/2 top-full z-20 mt-2 -translate-x-1/2 whitespace-nowrap rounded-lg bg-navy px-2.5 py-1.5 text-[13px] font-medium text-white opacity-0 shadow-[0_6px_16px_rgb(27_37_80/0.18)] ring-1 ring-white/15 transition-opacity duration-150 group-focus-within:opacity-100 group-hover:opacity-100"
      >
        Coming soon
      </span>
    </span>
  );
}

function BannerArt() {
  return (
    <svg aria-hidden="true" viewBox="0 0 320 240" fill="none" className="pointer-events-none absolute -right-10 top-1/2 hidden h-[130%] -translate-y-1/2 xl:block">
      <circle cx="210" cy="120" r="110" stroke="var(--color-sky)" strokeOpacity="0.22" strokeWidth="2" />
      <circle cx="210" cy="120" r="74" stroke="var(--color-sky)" strokeOpacity="0.32" strokeWidth="2" />
      <circle cx="210" cy="120" r="38" fill="var(--color-mint)" fillOpacity="0.85" />
      <path d="M20 200 C 90 190, 120 140, 172 120" stroke="var(--color-sun-soft)" strokeOpacity="0.7" strokeWidth="3" strokeLinecap="round" strokeDasharray="2 10" />
    </svg>
  );
}
