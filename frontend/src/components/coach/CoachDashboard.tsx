"use client";

import { useAuth } from "@/components/auth/AuthProvider";
import { Icon, type IconName } from "@/components/dashboard/icons";
import type { CoachStatus } from "@/lib/api";
import { initials } from "@/lib/initials";
import { CoachGate } from "./CoachGate";
import { useOneTimeNotice } from "./CoachStatusProvider";

/**
 * Interim Coach Dashboard (Increment 2; contracts/ui-routes.md §2.1; FR-077, OD-4c, SC-006). Built only from the
 * backend-confirmed `GET /api/v1/coach` state that `CoachGate` passes in, plus the confirmed account name.
 *
 * Profile completeness, the readiness checklist, verification and the four metrics are honest "Coming soon"
 * placeholders: no number, no 0 or ₱0.00, no percentage, no badge and no completed milestone. It calls no
 * `GET /dashboard`; the real Dashboard replaces this view in Increment 3. Unbuilt actions are inert and labelled.
 */

const card = "rounded-[28px] bg-white ring-1 ring-navy/8 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)]";

const METRICS: { label: string; icon: IconName; tint: string }[] = [
  { label: "Active Services", icon: "services", tint: "bg-sky-pale" },
  { label: "Upcoming Sessions", icon: "bookings", tint: "bg-mint-soft/60" },
  { label: "Booking Requests", icon: "inbox", tint: "bg-lavender-soft/60" },
  { label: "Total Earnings", icon: "wallet", tint: "bg-sun-soft/70" },
];

const STATUS_LABEL: Record<string, string> = { active: "Active", paused: "Paused" };

/** `/coach/dashboard`: the gate admits Active and Paused only (contracts/ui-routes.md §2). */
export function CoachDashboardPage() {
  return <CoachGate page="dashboard">{(coach) => <CoachDashboard coach={coach} />}</CoachGate>;
}

export function CoachDashboard({ coach }: { coach: CoachStatus }) {
  const { user } = useAuth();
  // The activation confirmation is taken once and shown on this page only.
  const { message, announced } = useOneTimeNotice("dashboard");

  if (!user) return null;
  const firstName = user.profile?.first_name ?? "";
  const lastName = user.profile?.last_name ?? "";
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
            <SoonButton className="btn gap-2 text-white ring-1 ring-white/35 focus-visible:outline-sky!">View Coach Profile</SoonButton>
          </div>
        </div>
      </section>

      {paused && (
        <p className="mt-6 flex items-start gap-2.5 rounded-2xl bg-sun-soft/60 px-4 py-3 text-[15px] font-medium leading-snug text-navy ring-1 ring-sun/60">
          <Icon name="info" size={18} className="mt-px shrink-0" />
          Your Coach participation is paused.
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

      <div className="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        <section aria-labelledby="checklist-heading" className={`${card} p-6 sm:p-8`}>
          <h2 id="checklist-heading" className="font-serif text-[24px] font-medium tracking-[-0.015em] text-navy">
            Getting started
          </h2>
          <ComingSoonNote icon="check">Your readiness checklist will appear here.</ComingSoonNote>
        </section>

        <section aria-labelledby="profile-heading" className={`${card} p-6 sm:p-8`}>
          <h2 id="profile-heading" className="font-serif text-[24px] font-medium tracking-[-0.015em] text-navy">
            Your Coach profile
          </h2>
          <div className="mt-5 flex items-center gap-4">
            <span
              aria-hidden="true"
              className="inline-flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-full bg-sky-pale text-[20px] font-semibold text-navy"
            >
              {initials(firstName, lastName) || <Icon name="profile" />}
            </span>
            <div className="min-w-0">
              <p className="text-[17px] font-semibold text-navy wrap-anywhere">
                {firstName} {lastName}
              </p>
              <p className="mt-0.5 text-[14px] leading-snug text-ink">Coach status: {status}</p>
            </div>
          </div>
          <dl className="mt-6 grid gap-1 border-t border-navy/8 pt-4">
            <dt className="text-[14px] font-semibold text-navy">Profile completeness</dt>
            <dd className="text-[14px] text-ink">Coming soon</dd>
          </dl>
        </section>
      </div>

      <section aria-labelledby="verification-heading" className={`${card} mt-6 p-6 sm:p-8`}>
        <h2 id="verification-heading" className="font-serif text-[24px] font-medium tracking-[-0.015em] text-navy">
          Verification
        </h2>
        <ComingSoonNote icon="lock">
          Verification isn&apos;t available yet, so nothing on your Coach profile is verified. Only you can see this.
        </ComingSoonNote>
      </section>

      <div className="mt-6 grid gap-6 md:grid-cols-2 xl:grid-cols-3">
        <Panel id="sessions" title="Upcoming sessions" icon="bookings" action={<SoonButton className={panelAction}>View Bookings</SoonButton>}>
          <Empty icon="bookings" title="No upcoming sessions">
            Sessions you arrange with learners will appear here.
          </Empty>
        </Panel>
        <Panel id="requests" title="Booking requests" icon="inbox">
          <Empty icon="inbox" title="No booking requests yet">
            New requests from learners will appear here for you to review.
          </Empty>
        </Panel>
        <Panel
          id="services"
          title="My Services"
          icon="services"
          className="md:col-span-2 xl:col-span-1"
          action={<SoonButton className={panelAction}>Create a Service</SoonButton>}
        >
          <Empty icon="services" title="Create your first service">
            Describe what you offer so learners understand how you can help them.
          </Empty>
        </Panel>
      </div>
    </div>
  );
}

function ComingSoonNote({ icon, children }: { icon: IconName; children: React.ReactNode }) {
  return (
    <div className="mt-4 flex items-start gap-3 rounded-2xl bg-canvas px-4 py-4 ring-1 ring-navy/8">
      <span aria-hidden="true" className="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-white text-navy/70 ring-1 ring-navy/8">
        <Icon name={icon} size={18} />
      </span>
      <div className="min-w-0">
        <p className="text-[15px] font-semibold text-navy">Coming soon</p>
        <p className="mt-0.5 text-[14px] leading-snug text-ink">{children}</p>
      </div>
    </div>
  );
}

const panelAction = "inline-flex items-center rounded-full! px-3 py-1.5 text-[14px] font-semibold text-navy hover:bg-navy/5";

function Panel({
  id,
  title,
  icon,
  action,
  className = "",
  children,
}: {
  id: string;
  title: string;
  icon: IconName;
  action?: React.ReactNode;
  className?: string;
  children: React.ReactNode;
}) {
  return (
    <section aria-labelledby={`${id}-heading`} className={`${card} flex flex-col p-6 ${className}`}>
      <div className="flex items-center justify-between gap-3">
        <h2 id={`${id}-heading`} className="flex items-center gap-2.5 text-[17px] font-semibold text-navy">
          <Icon name={icon} size={20} className="text-ink" />
          {title}
        </h2>
        {action}
      </div>
      {children}
    </section>
  );
}

function Empty({ icon, title, children }: { icon: IconName; title: string; children: React.ReactNode }) {
  return (
    <div className="flex flex-1 flex-col items-center justify-center px-2 py-8 text-center">
      <span aria-hidden="true" className="inline-flex size-12 items-center justify-center rounded-full bg-canvas text-navy/70 ring-1 ring-navy/8">
        <Icon name={icon} />
      </span>
      <p className="mt-3 text-[15px] font-semibold text-navy">{title}</p>
      <p className="mt-1 max-w-[280px] text-[14px] leading-snug text-ink">{children}</p>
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
