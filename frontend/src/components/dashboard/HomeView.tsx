"use client";

import { useEffect, useState } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { useCoachStatus, useOneTimeNotice } from "@/components/coach/CoachStatusProvider";
import { GuardedLink } from "@/components/navigation/NavigationBlocker";
import { useRegistrationNotice } from "@/components/notices/RegistrationNoticeProvider";
import { EmailVerificationPrompt } from "@/components/verification/EmailVerificationPrompt";
import type { VerificationEmailMeta } from "@/lib/api";
import { Icon, type IconName } from "./icons";

/**
 * Signed-in application home (FR-101). Only the first name comes from the account; everything else is fixed,
 * honest product copy. The learning areas are illustrative here and not interactive: no Coaches, services, counts
 * or bookings exist yet, and nothing here implies they do.
 *
 * Feature 002 (supersession row 3; contracts/ui-routes.md §3): the Become a Coach card follows the backend-confirmed
 * Coach state: "Become a Coach" for `none`, "Continue Coach setup" for `draft`, "Go to Coach workspace" otherwise.
 */

// Also used by Coach onboarding (components/coach) for the learning-area icons and descriptions; the supported
// values themselves come from lib/coach/catalog.ts (FR-017).
export const AREAS: { label: string; blurb: string; icon: IconName; tint: string }[] = [
  { label: "Academics", blurb: "School subjects, test prep and study skills", icon: "academics", tint: "bg-sky-pale text-navy" },
  { label: "Technology", blurb: "Coding, data and digital tools", icon: "technology", tint: "bg-lavender-soft/60 text-navy" },
  { label: "Languages", blurb: "Speaking, writing and conversation", icon: "languages", tint: "bg-mint-soft/60 text-navy" },
  { label: "Creative Skills", blurb: "Art, music, writing and design", icon: "creative", tint: "bg-peach-soft/60 text-navy" },
  { label: "Career & Business", blurb: "Workplace skills and growing a business", icon: "career", tint: "bg-sun-soft/70 text-navy" },
  { label: "Gaming & Hobbies", blurb: "Games, crafts and personal interests", icon: "gaming", tint: "bg-sky-pale text-navy" },
];

const STEPS: { title: string; body: string; icon: IconName }[] = [
  { title: "Find a Coach", body: "Browse Coaches by what you want to learn.", icon: "search" },
  { title: "Arrange a learning session", body: "Agree on a time and format that suits you.", icon: "bookings" },
  { title: "Learn and grow", body: "Build skills session by session.", icon: "grow" },
];

const card = "rounded-[28px] bg-white ring-1 ring-navy/8 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)]";

export function HomeView() {
  const { user } = useAuth();
  // "Draft saved." after a confirmed Save and exit from Coach onboarding (FR-036), shown once, from memory only.
  const { message, announced } = useOneTimeNotice("home");
  const { take } = useRegistrationNotice();
  // The one-time registration notice (Feature 003 TC-4), taken once on mount for this account. `checked` keeps the
  // generic unverified notice from flashing before the check; StrictMode's second effect run (which finds nothing) never
  // overwrites a notice that was already taken.
  const [registration, setRegistration] = useState<{
    checked: boolean;
    verification: VerificationEmailMeta | null;
    cooldown: number;
  }>({ checked: false, verification: null, cooldown: 0 });
  const userId = user?.id ?? null;
  useEffect(() => {
    if (userId === null) return;
    const taken = take(userId);
    const takenAt = performance.now();
    // Deferred (and deliberately not cancelled by the cleanup): the notice was already taken above and must not be lost.
    queueMicrotask(() =>
      setRegistration((previous) => {
        if (taken) {
          const retryAfter = "retry_after" in taken.verification ? taken.verification.retry_after : 0;
          const elapsed = (takenAt - taken.receivedAt) / 1000;
          return { checked: true, verification: taken.verification, cooldown: Math.max(0, Math.ceil(retryAfter - elapsed)) };
        }
        return previous.checked ? previous : { checked: true, verification: null, cooldown: 0 };
      }),
    );
  }, [take, userId]);
  if (!user) return null;
  const firstName = user.profile?.first_name ?? "";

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
      {registration.checked && user.email_verified_at === null && (
        <VerificationNotice email={user.email} verification={registration.verification} cooldown={registration.cooldown} />
      )}
      {/* wrap-anywhere: names allow 100 characters, so a long single word must wrap instead of widening the page. */}
      <h1 className="text-balance font-serif text-[36px] font-medium leading-[1.06] tracking-[-0.025em] text-navy wrap-anywhere sm:text-[44px]">
        Welcome, <em className="font-semibold">{firstName}</em>!
      </h1>
      <p className="mt-2 text-[16px] leading-[1.55] text-ink">Your next learning journey starts here.</p>

      <section
        aria-labelledby="home-banner-heading"
        className="relative mt-7 overflow-hidden rounded-[28px] bg-navy px-6 py-8 text-white sm:px-10 sm:py-10"
      >
        <BannerArt />
        <div className="relative max-w-[560px]">
          <h2 id="home-banner-heading" className="text-balance font-serif text-[28px] font-medium leading-[1.12] tracking-[-0.02em] sm:text-[34px]">
            Unlock your potential with BrightPath.
          </h2>
          <p className="mt-3 text-pretty text-[16px] leading-[1.6] text-white/85">
            BrightPath is a learning and coaching marketplace designed to help you connect with Coaches, explore your
            interests and develop new skills.
          </p>
          <GuardedLink href="/discover" className="btn btn-secondary mt-6 gap-2 focus-visible:outline-sky!">
            Discover Coaches
            <Icon name="arrowRight" size={18} className="arrow" />
          </GuardedLink>
        </div>
      </section>

      <section aria-labelledby="areas-heading" className="mt-12">
        <h2 id="areas-heading" className="font-serif text-[26px] font-medium tracking-[-0.015em] text-navy">
          Explore what you can learn
        </h2>
        <p className="mt-1.5 text-[15px] leading-[1.55] text-ink">
          A few of the areas BrightPath is being built for. Coaches aren&apos;t listed yet.
        </p>
        <ul className="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
          {AREAS.map(({ label, blurb, icon, tint }) => (
            <li key={label} className={`${card} flex items-start gap-4 rounded-2xl p-5`}>
              <span aria-hidden="true" className={`inline-flex size-11 shrink-0 items-center justify-center rounded-xl ${tint}`}>
                <Icon name={icon} />
              </span>
              <span>
                <span className="block text-[16px] font-semibold text-navy">{label}</span>
                <span className="mt-0.5 block text-[14px] leading-snug text-ink">{blurb}</span>
              </span>
            </li>
          ))}
        </ul>
      </section>

      <div className="mt-12 grid gap-5 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <section aria-labelledby="how-heading" className={`${card} p-6 sm:p-8`}>
          <h2 id="how-heading" className="font-serif text-[24px] font-medium tracking-[-0.015em] text-navy">
            How BrightPath works
          </h2>
          <ol className="mt-5 grid gap-5 md:grid-cols-3">
            {STEPS.map(({ title, body, icon }, i) => (
              <li key={title}>
                <span aria-hidden="true" className="inline-flex size-10 items-center justify-center rounded-xl bg-sky-pale text-navy">
                  <Icon name={icon} size={20} />
                </span>
                <p className="mt-3 text-[13px] font-semibold uppercase tracking-[0.06em] text-ink">Step {i + 1}</p>
                <p className="mt-0.5 text-[16px] font-semibold text-navy">{title}</p>
                <p className="mt-1 text-[14px] leading-snug text-ink">{body}</p>
              </li>
            ))}
          </ol>
          <p className="mt-6 rounded-2xl bg-canvas px-4 py-3 text-[14px] leading-snug text-navy ring-1 ring-navy/8">
            Coach discovery and booking are still being built. You can&apos;t book or pay for sessions yet.
          </p>
        </section>

        <section aria-labelledby="coach-heading" className={`${card} flex flex-col p-6 sm:p-8`}>
          <span aria-hidden="true" className="inline-flex size-11 items-center justify-center rounded-xl bg-mint-soft/60 text-navy">
            <Icon name="coach" />
          </span>
          <h2 id="coach-heading" className="mt-4 text-balance font-serif text-[24px] font-medium leading-[1.15] tracking-[-0.015em] text-navy">
            Share your knowledge. Become a Coach.
          </h2>
          <p className="mt-2 text-[15px] leading-[1.55] text-ink">Help others learn by sharing your skills, knowledge and experience.</p>
          <CoachEntryAction />
        </section>
      </div>
    </div>
  );
}

/**
 * Non-blocking notice for an unverified account (FR-039), hidden for verified users by the caller. Right after
 * registration it carries the one-time registration message instead of the generic one, so there is never a second
 * prompt. It never says the email was received and never suggests that registration failed (FR-026).
 */
function VerificationNotice({ email, verification, cooldown }: { email: string; verification: VerificationEmailMeta | null; cooldown: number }) {
  let text = "Your email address isn't verified yet. You can request a verification email whenever you like.";
  if (verification) {
    const wait = (until: string, now: string) => (cooldown > 0 ? `${until} ${cooldown} seconds` : now);
    switch (verification.delivery) {
      case "sent":
        text = `We've sent a verification link to ${email}. It expires in ${verification.expires_in_minutes} minutes.`;
        break;
      case "unconfirmed":
        text = `Your account is ready. We couldn't confirm that your verification email was sent. If it doesn't arrive, you can request another ${wait("in", "now")}.`;
        break;
      case "rate_limited":
        text = `Your account is ready. You can request a verification email ${wait("in", "now")}.`;
        break;
      default:
        text = "Your account is ready. You can request a verification email from your dashboard.";
    }
  }

  return (
    <section aria-label="Email verification" className="mb-6 rounded-2xl bg-sky-pale/70 px-4 py-4 ring-1 ring-sky/60">
      <div role="status">
        <p className="flex items-start gap-2.5 text-[14px] font-medium leading-snug text-navy wrap-anywhere">
          <Icon name="info" size={18} className="mt-px shrink-0" />
          <span>{text}</span>
        </p>
      </div>
      <EmailVerificationPrompt initialCooldown={cooldown} className="mt-3" />
    </section>
  );
}

/**
 * The card's action for the backend-confirmed Coach state. While the state is loading, a neutral placeholder holds
 * its place; if it can't be loaded, the action leads to the Coach workspace, where `CoachGate` offers a retry.
 */
function CoachEntryAction() {
  const { phase, coach } = useCoachStatus();
  const className = "btn btn-primary mt-6 gap-2 self-start";

  if (phase === "loading") {
    return (
      <span aria-busy="true" className="mt-6 inline-flex h-11 w-48 animate-pulse rounded-full bg-navy/8 motion-reduce:animate-none">
        <span className="sr-only">Loading your Coach options…</span>
      </span>
    );
  }

  const state = phase === "ready" ? coach?.state : undefined;
  const [href, label] =
    state === "none"
      ? ["/coach/onboarding", "Become a Coach"]
      : state === "draft"
        ? ["/coach/onboarding", "Continue Coach setup"]
        : ["/coach/dashboard", "Go to Coach workspace"];

  return (
    <GuardedLink href={href} className={className}>
      {label}
      <Icon name="arrowRight" size={18} className="arrow" />
    </GuardedLink>
  );
}

/** Decorative rings echoing the BrightPath path motif; hidden from assistive technology and on small screens. */
function BannerArt() {
  return (
    <svg
      aria-hidden="true"
      viewBox="0 0 320 240"
      fill="none"
      className="pointer-events-none absolute -right-10 top-1/2 hidden h-[130%] -translate-y-1/2 xl:block"
    >
      <circle cx="210" cy="120" r="110" stroke="var(--color-sky)" strokeOpacity="0.22" strokeWidth="2" />
      <circle cx="210" cy="120" r="74" stroke="var(--color-sky)" strokeOpacity="0.32" strokeWidth="2" />
      <circle cx="210" cy="120" r="38" fill="var(--color-sun)" fillOpacity="0.9" />
      <path d="M20 200 C 90 190, 120 140, 172 120" stroke="var(--color-mint-soft)" strokeOpacity="0.7" strokeWidth="3" strokeLinecap="round" strokeDasharray="2 10" />
    </svg>
  );
}
