"use client";

import { motion, useReducedMotion, useScroll, useTransform } from "motion/react";
import { useEffect, useId, useState } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { useCoachStatus, useOneTimeNotice } from "@/components/coach/CoachStatusProvider";
import { GuardedLink } from "@/components/navigation/NavigationBlocker";
import { useRegistrationNotice } from "@/components/notices/RegistrationNoticeProvider";
import { EASE_ENTER, RevealList } from "@/components/motion/Motion";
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
export const AREAS: { label: string; blurb: string; icon: IconName }[] = [
  { label: "Academics", blurb: "School subjects, test prep and study skills", icon: "academics" },
  { label: "Technology", blurb: "Coding, data and digital tools", icon: "technology" },
  { label: "Languages", blurb: "Speaking, writing and conversation", icon: "languages" },
  { label: "Creative Skills", blurb: "Art, music, writing and design", icon: "creative" },
  { label: "Career & Business", blurb: "Workplace skills and growing a business", icon: "career" },
  { label: "Gaming & Hobbies", blurb: "Games, crafts and personal interests", icon: "gaming" },
];

const STEPS: { title: string; body: string }[] = [
  { title: "Find a Coach", body: "Browse Coaches by what you want to learn." },
  { title: "Arrange a learning session", body: "Agree on a time and format that suits you." },
  { title: "Learn and grow", body: "Build skills session by session." },
];

// Home is visited often: its entrance plays once per page load, not on every return within the session.
let entrancePlayed = false;

/** True on the first Home render of this page load; later visits render at rest. */
function useEntranceOnce() {
  const [play] = useState(() => !entrancePlayed);
  useEffect(() => {
    entrancePlayed = true;
  }, []);
  return play;
}

/** Props for an element that rises after `ms` while the entrance plays (CSS; at rest under reduced motion). */
function rise(play: boolean, ms: number, className = ""): { className: string; style?: React.CSSProperties } {
  return play ? { className: `rise ${className}`.trim(), style: { "--d": `${ms}ms` } as React.CSSProperties } : { className };
}

export function HomeView() {
  const { user } = useAuth();
  const play = useEntranceOnce();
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
  // The entrance waits for the notice check (a microtask after mount), so it plays on the final layout instead of being
  // pushed down by the verification notice mid-way. Until then the sections are hidden for that instant only.
  const settled = registration.checked;
  const entering = play && settled;

  return (
    <div className="w-full pb-16 pt-6 sm:pt-8">
      <div role="status" className={announced ? "mb-6" : undefined}>
        {announced && (
          <p className="flex items-start gap-2.5 rounded-xl border border-mint/50 bg-mint/12 px-4 py-3 text-[14px] font-medium leading-snug text-navy">
            <Icon name="check" size={18} className="mt-px shrink-0 text-success" />
            {message}
          </p>
        )}
      </div>
      {registration.checked && user.email_verified_at === null && (
        <VerificationNotice email={user.email} verification={registration.verification} cooldown={registration.cooldown} />
      )}

      <div style={play && !settled ? { visibility: "hidden" } : undefined}>
      {/* Welcome and the brand band: the one expressive moment of the workspace (navy, the gold sun and the path).
          The navy surface stands at rest; only its contents move. */}
      <section aria-labelledby="home-banner-heading" className="on-dark relative overflow-hidden rounded-[20px] bg-navy text-white">
        {/* Mounted once the layout is final, so its one-time entrance is not spent while hidden. */}
        {(!play || settled) && <BannerArt play={entering} />}
        {/* Entrance: the greeting first, then what to do, 60ms apart (about 0.8s in all; controls work throughout). */}
        <div className="relative max-w-[600px] px-6 py-8 sm:px-10 sm:py-11">
          {/* wrap-anywhere: names allow 100 characters, so a long single word must wrap instead of widening the page. */}
          <h1
            {...rise(entering, 60, "text-balance font-serif text-[34px] font-medium leading-[1.06] tracking-[-0.025em] wrap-anywhere sm:text-[44px]")}
          >
            Welcome, <em className="font-semibold text-sun">{firstName}</em>!
          </h1>
          <p {...rise(entering, 120, "mt-2 text-[16px] leading-[1.55] text-white/80")}>
            Your next learning journey starts here.
          </p>
          <div {...rise(entering, 180)}>
            <h2 id="home-banner-heading" className="mt-7 border-t border-white/15 pt-6 text-balance font-serif text-[24px] font-medium leading-[1.15] tracking-[-0.02em] sm:text-[28px]">
              Unlock your potential with BrightPath.
            </h2>
            <p className="mt-2.5 max-w-[520px] text-pretty text-[15px] leading-[1.6] text-white/80">
              BrightPath is a learning and coaching marketplace designed to help you connect with Coaches, explore your
              interests and develop new skills.
            </p>
          </div>
          <div {...rise(entering, 240)}>
            <GuardedLink href="/discover" className="btn mt-6 border-white bg-white text-navy hover:bg-sky-pale">
              Discover Coaches
              <Icon name="arrowRight" size={18} className="arrow" />
            </GuardedLink>
          </div>
        </div>
      </section>

      <section aria-labelledby="areas-heading" className="mt-12">
        <h2 id="areas-heading" {...rise(entering, 300, "font-serif text-[26px] font-medium leading-tight tracking-[-0.02em] text-navy")}>
          Explore what you can learn
        </h2>
        <p {...rise(entering, 300, "mt-1.5 text-[15px] leading-[1.55] text-ink")}>
          A few of the areas BrightPath is being built for. Coaches aren&apos;t listed yet.
        </p>
        {/* One grid of tiles separated by hairlines, not six floating cards. Not interactive: nothing to browse yet. */}
        {/* Arrives once as a list (40-60ms apart) on the first visit; no hover: the tiles are not interactive. */}
        {/* The cells stay put (white, so the hairline grid never shows through); only their contents arrive. */}
        <RevealList
          enabled={entering}
          playIfVisible
          revealContents
          delay={0.36}
          className="surface mt-5 grid gap-px overflow-hidden bg-navy/[0.07] sm:grid-cols-2 xl:grid-cols-3"
        >
          {AREAS.map(({ label, blurb, icon }) => (
            <li key={label} className="bg-white px-5 py-5">
              <div className="flex items-start gap-4">
                <Icon name={icon} size={24} className="mt-0.5 shrink-0 text-navy/75" />
                <span className="min-w-0">
                  <span className="block text-[16px] font-semibold text-navy">{label}</span>
                  <span className="mt-0.5 block text-[14px] leading-snug text-ink">{blurb}</span>
                </span>
              </div>
            </li>
          ))}
        </RevealList>
      </section>

      <div
        {...rise(entering, 420, "mt-12 grid items-start gap-5 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]")}
      >
        <section aria-labelledby="how-heading" className="surface p-6 sm:p-7">
          <h2 id="how-heading" className="font-serif text-[22px] font-medium tracking-[-0.02em] text-navy">
            How BrightPath works
          </h2>
          <ol className="mt-6 grid gap-6 md:grid-cols-3 md:gap-5">
            {STEPS.map(({ title, body }, i) => (
              <li key={title} className="relative">
                <span
                  aria-hidden="true"
                  className="inline-flex size-9 items-center justify-center rounded-full border border-sun bg-sun-soft/40 font-serif text-[17px] font-semibold text-navy"
                >
                  {i + 1}
                </span>
                <p className="mt-3 text-[16px] font-semibold text-navy">
                  <span className="sr-only">Step {i + 1}: </span>
                  {title}
                </p>
                <p className="mt-1 text-[14px] leading-snug text-ink">{body}</p>
              </li>
            ))}
          </ol>
          <p className="mt-7 flex items-start gap-2 border-t border-navy/8 pt-4 text-[14px] leading-snug text-ink">
            <Icon name="info" size={18} className="mt-px shrink-0 text-navy/60" />
            Coach discovery and booking are still being built. You can&apos;t book or pay for sessions yet.
          </p>
        </section>

        <section aria-labelledby="coach-heading" className="flex flex-col rounded-2xl border border-sky/60 bg-sky-pale/45 p-6 sm:p-7">
          <h2 id="coach-heading" className="text-balance font-serif text-[22px] font-medium leading-[1.2] tracking-[-0.02em] text-navy">
            Share your knowledge. Become a Coach.
          </h2>
          <p className="mt-2 text-[15px] leading-[1.55] text-ink">Help others learn by sharing your skills, knowledge and experience.</p>
          <div className="pt-6">
            <CoachEntryAction />
          </div>
        </section>
      </div>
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
    <section aria-label="Email verification" className="mb-6 rounded-xl border border-sky/60 bg-sky-pale/60 px-4 py-4">
      <div role="status">
        <p className="flex items-start gap-2.5 text-[14px] font-medium leading-snug text-navy wrap-anywhere">
          <Icon name="info" size={18} className="mt-px shrink-0 text-navy/70" />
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
  const className = "btn btn-primary gap-2 self-start";

  if (phase === "loading") {
    return (
      <span aria-busy="true" className="inline-flex h-11 w-48 animate-pulse rounded-[10px] bg-navy/8 motion-reduce:animate-none">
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

/**
 * BrightPath's motion signature, "the path to the sun" (DESIGN.md §14). Decorative and hidden from assistive technology
 * and below `lg`. On the first visit of a page load the rings settle, the dotted path travels toward the sun and the
 * sun arrives (about 1.1s, after the words). While the band scrolls away, the layers part slightly: the sun lags most,
 * the rings less, the path not at all. Motion values drive both, with no React state per frame. Reduced motion, and
 * return visits for the entrance: the finished picture, still.
 */
function BannerArt({ play }: { play: boolean }) {
  const reduce = useReducedMotion();
  const enter = play && !reduce;
  const maskId = `bp-path-${useId().replace(/:/g, "")}`;
  // The band is always the first thing on Home, so page scroll is its progress: over the first 480px the sun lags
  // 18 units and the rings 8 (an element-targeted useScroll did not report progress for this absolutely placed art).
  const { scrollY } = useScroll();
  const sunY = useTransform(scrollY, [0, 480], [0, 18]);
  const ringsY = useTransform(scrollY, [0, 480], [0, 8]);
  const path = "M20 200 C 90 190, 120 140, 172 120";

  return (
    <div aria-hidden="true" className="pointer-events-none absolute -right-12 top-1/2 hidden h-[120%] -translate-y-1/2 lg:block">
    <svg viewBox="0 0 320 240" fill="none" className="h-full w-auto">
      {enter && (
        <defs>
          {/* The dotted line is revealed by a solid stroke drawn along it, so the dots themselves never stretch. */}
          <mask id={maskId} maskUnits="userSpaceOnUse" x="0" y="0" width="320" height="240">
            <motion.path
              d={path}
              stroke="#fff"
              strokeWidth="8"
              strokeLinecap="butt"
              initial={{ pathLength: 0 }}
              animate={{ pathLength: 1 }}
              transition={{ duration: 0.7, delay: 0.25, ease: [0.65, 0, 0.35, 1] }}
            />
          </mask>
        </defs>
      )}
      <motion.g style={reduce ? undefined : { y: ringsY }}>
        <motion.g
          initial={enter ? { opacity: 0, scale: 0.94 } : false}
          animate={{ opacity: 1, scale: 1 }}
          transition={{ duration: 0.6, ease: EASE_ENTER }}
          style={{ originX: "210px", originY: "120px" }}
        >
          <circle cx="210" cy="120" r="110" stroke="var(--color-sky)" strokeOpacity="0.22" strokeWidth="2" />
          <circle cx="210" cy="120" r="74" stroke="var(--color-sky)" strokeOpacity="0.32" strokeWidth="2" />
        </motion.g>
      </motion.g>
      <motion.g style={reduce ? undefined : { y: sunY }}>
        <motion.circle
          cx="210"
          cy="120"
          r="38"
          fill="var(--color-sun)"
          fillOpacity="0.9"
          initial={enter ? { opacity: 0, scale: 0.5 } : false}
          animate={{ opacity: 1, scale: 1 }}
          // Scale carries the arrival; opacity switches on instantly, so the gold never passes through brown on navy.
          transition={{ duration: 0.6, delay: 0.5, ease: EASE_ENTER, opacity: { duration: 0, delay: 0.5 } }}
        />
      </motion.g>
      <path
        d={path}
        mask={enter ? `url(#${maskId})` : undefined}
        stroke="var(--color-mint-soft)"
        strokeOpacity="0.7"
        strokeWidth="3"
        strokeLinecap="round"
        strokeDasharray="2 10"
      />
    </svg>
    </div>
  );
}
