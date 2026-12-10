"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { Icon, type IconName } from "@/components/dashboard/icons";
import { initials } from "@/lib/initials";
import { profileProgress, useCoachWorkspace } from "./CoachWorkspace";

/**
 * Coach workspace overview — UI-only exploratory implementation (Feature 002, pre-specification). Reads the
 * session-only Coach setup draft; everything else is an honest empty state. No services, sessions, requests or
 * earnings exist, so every count is zero and every action for an unbuilt module is inert and labelled "coming soon".
 * Opening this page before completing setup in the current session leads to the setup flow instead.
 */

const card = "rounded-[28px] bg-white ring-1 ring-navy/8 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)]";
const peso = new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP" });

const METRICS: { label: string; value: string; note: string; icon: IconName; tint: string }[] = [
  { label: "Active Services", value: "0", note: "No services yet", icon: "services", tint: "bg-sky-pale" },
  { label: "Upcoming Sessions", value: "0", note: "Nothing scheduled", icon: "bookings", tint: "bg-mint-soft/60" },
  { label: "Booking Requests", value: "0", note: "No new requests", icon: "inbox", tint: "bg-lavender-soft/60" },
  { label: "Total Earnings", value: peso.format(0), note: "No earnings yet", icon: "wallet", tint: "bg-sun-soft/70" },
];

export function CoachDashboard() {
  const { user } = useAuth();
  const { draft, completed } = useCoachWorkspace();
  const router = useRouter();

  useEffect(() => {
    if (!completed) router.replace("/coach/onboarding");
  }, [completed, router]);

  if (!user || !completed) return null;
  const firstName = user.profile?.first_name ?? "";
  const lastName = user.profile?.last_name ?? "";
  const progress = profileProgress(draft);

  const checklist: { title: string; body: string; done: boolean }[] = [
    {
      title: "Complete your professional profile",
      body: progress.percent === 100 ? "Your profile details are all filled in." : `${progress.percent}% filled in. ${progress.missing[0]} to strengthen it.`,
      done: true,
    },
    { title: "Create your first coaching service", body: "Describe what you offer, who it's for and how sessions work.", done: false },
    { title: "Set your availability", body: "Choose the days and times you're open to coaching sessions.", done: false },
    { title: "Prepare to connect with learners", body: "Get ready to respond to booking requests and messages.", done: false },
  ];
  const doneCount = checklist.filter((c) => c.done).length;

  return (
    <div className="rise w-full pb-16 pt-6 sm:pt-8">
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
          <p className="mt-3 text-pretty text-[16px] leading-[1.6] text-white/85">
            Build your coaching presence on BrightPath. Share what you offer, keep your profile up to date and get ready to
            connect with learners.
          </p>
          <div className="mt-6 flex flex-col gap-3 sm:flex-row">
            <SoonButton className="btn btn-secondary gap-2 focus-visible:outline-sky!">
              <Icon name="plus" size={18} />
              Create a Service
            </SoonButton>
            <Link href="/coach/onboarding" className="btn gap-2 text-white ring-1 ring-white/35 hover:bg-white/10 focus-visible:outline-sky!">
              View Coach Profile
            </Link>
          </div>
        </div>
      </section>

      <section aria-label="Overview" className={`${card} mt-6 grid grid-cols-2 lg:grid-cols-4`}>
        {METRICS.map(({ label, value, note, icon, tint }, i) => (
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
            <p className="mt-3 font-serif text-[30px] font-medium leading-none tracking-[-0.02em] text-navy tabular-nums sm:text-[34px]">{value}</p>
            <p className="mt-1.5 text-[13px] text-ink">{note}</p>
          </div>
        ))}
      </section>

      <div className="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        <section aria-labelledby="checklist-heading" className={`${card} p-6 sm:p-8`}>
          <div className="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="checklist-heading" className="font-serif text-[24px] font-medium tracking-[-0.015em] text-navy">
              Getting started
            </h2>
            <p className="text-[14px] font-medium text-ink">
              {doneCount} of {checklist.length} done
            </p>
          </div>
          <div aria-hidden="true" className="mt-3 h-1.5 overflow-hidden rounded-full bg-navy/8">
            <div className="h-full rounded-full bg-mint" style={{ width: `${(doneCount / checklist.length) * 100}%` }} />
          </div>
          <ol className="mt-5 grid">
            {checklist.map(({ title, body, done }, i) => (
              <li key={title} className={`flex gap-4 py-4 ${i > 0 ? "border-t border-navy/8" : ""}`}>
                <span
                  aria-hidden="true"
                  className={`mt-0.5 inline-flex size-7 shrink-0 items-center justify-center rounded-full text-[13px] font-semibold ${
                    done ? "bg-mint text-white" : "text-ink ring-1 ring-navy/20"
                  }`}
                >
                  {done ? <Icon name="check" size={16} /> : i + 1}
                </span>
                <div className="min-w-0 flex-1">
                  <p className="text-[15px] font-semibold text-navy">
                    {title}
                    <span className="sr-only">{done ? " (done)" : " (to do)"}</span>
                  </p>
                  <p className="mt-0.5 text-[14px] leading-snug text-ink">{body}</p>
                </div>
                {i === 0 && (
                  <Link href="/coach/onboarding" className="shrink-0 self-center rounded-full! px-3 py-1.5 text-[14px] font-semibold text-navy hover:bg-navy/5">
                    Edit<span className="sr-only"> professional profile</span>
                  </Link>
                )}
              </li>
            ))}
          </ol>
        </section>

        <section aria-labelledby="profile-heading" className={`${card} p-6 sm:p-8`}>
          <div className="flex items-center justify-between gap-3">
            <h2 id="profile-heading" className="font-serif text-[24px] font-medium tracking-[-0.015em] text-navy">
              Your Coach profile
            </h2>
          </div>
          <div className="mt-5 flex items-center gap-4">
            <span className="inline-flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-full bg-sky-pale text-[20px] font-semibold text-navy">
              {draft.photoUrl ? (
                // eslint-disable-next-line @next/next/no-img-element
                <img src={draft.photoUrl} alt="" className="size-full object-cover" />
              ) : (
                <span aria-hidden="true">{initials(firstName, lastName)}</span>
              )}
            </span>
            <div className="min-w-0">
              <p className="text-[17px] font-semibold text-navy wrap-anywhere">
                {firstName} {lastName}
              </p>
              <p className="mt-0.5 text-[14px] leading-snug text-ink wrap-anywhere">{draft.headline}</p>
            </div>
          </div>

          {draft.skills.length > 0 && (
            <ul aria-label="Subjects and skills" className="mt-5 flex flex-wrap gap-1.5">
              {draft.skills.slice(0, 5).map((s) => (
                <li key={s} className="rounded-full px-3 py-1 text-[13px] font-medium text-navy ring-1 ring-navy/15">
                  {s}
                </li>
              ))}
              {draft.skills.length > 5 && <li className="px-1 py-1 text-[13px] font-medium text-ink">+{draft.skills.length - 5} more</li>}
            </ul>
          )}

          <div className="mt-6">
            <div className="flex items-baseline justify-between text-[14px]">
              <span id="profile-progress-label" className="font-semibold text-navy">
                Profile setup
              </span>
              <span className="font-medium tabular-nums text-ink">{progress.percent}%</span>
            </div>
            <div
              role="progressbar"
              aria-labelledby="profile-progress-label"
              aria-valuenow={progress.percent}
              aria-valuemin={0}
              aria-valuemax={100}
              className="mt-2 h-1.5 overflow-hidden rounded-full bg-navy/8"
            >
              <div className="h-full rounded-full bg-navy" style={{ width: `${progress.percent}%` }} />
            </div>
            {progress.missing.length > 0 && <p className="mt-2 text-[13px] leading-snug text-ink">Next: {progress.missing[0].toLowerCase()}.</p>}
          </div>

          <Link href="/coach/onboarding" className="btn btn-secondary mt-6 w-full ring-1 ring-navy/10">
            View or edit Coach Profile
          </Link>
        </section>
      </div>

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
