"use client";

import { usePathname } from "next/navigation";
import { useState } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { RequireAuth } from "@/components/auth/guards";
import { CoachStatusProvider, hasCoachProfile, useCoachStatus } from "@/components/coach/CoachStatusProvider";
import { Logo } from "@/components/Logo";
import { GuardedLink, NavigationBlockerProvider } from "@/components/navigation/NavigationBlocker";
import type { CoachStatus } from "@/lib/api";
import { AccountMenu } from "./AccountMenu";
import { Icon, type IconName } from "./icons";

/**
 * Application shell for every signed-in page: a full-width white top bar (logo, search placeholder, Messages and
 * Notifications placeholders, account avatar menu), a sidebar from md up that expands (232px, icons and labels) or
 * collapses (72px, icons with tooltips), a short link row below md, and a content frame (max 1440px; 16/24/32px
 * side padding) on the solid neutral canvas. No sky or atmospheric backgrounds here: those belong to the public
 * site. Pages render only after the backend confirms the session (FR-071); workspace controls and personal data
 * appear only once authenticated. Dashboard and My Profile live in the account menu (Increment 4).
 *
 * Placeholders (search, messages, notifications, and the "coming soon" sidebar items) do nothing and make no
 * requests. They are marked unavailable (disabled, or aria-disabled with a "coming soon" label).
 *
 * Feature 002 (contracts/ui-routes.md §3; FR-071 to FR-075, FR-108): navigation follows the backend-confirmed Coach
 * state from `CoachStatusProvider`, never an in-memory flag, and every link here is a `GuardedLink`, so unsaved
 * changes on a page are protected by the `NavigationBlocker` dialog.
 */
export function DashboardShell({ children }: { children: React.ReactNode }) {
  return (
    <NavigationBlockerProvider>
      <CoachStatusProvider>
        <Shell>{children}</Shell>
      </CoachStatusProvider>
    </NavigationBlockerProvider>
  );
}

function Shell({ children }: { children: React.ReactNode }) {
  const auth = useAuth();
  const signedIn = auth.status === "authenticated";
  // In-memory only (FR-099): every full page load starts expanded.
  const [sidebarExpanded, setSidebarExpanded] = useState(true);
  const pathname = usePathname();
  const { phase, coach } = useCoachStatus();
  const confirmed = phase === "ready" ? coach : null;
  // Coach navigation on Coach pages for accounts with a Coach profile; onboarding keeps the Learner sidebar.
  const mode: Mode = hasCoachProfile(confirmed) && pathname.startsWith("/coach") ? "coach" : "learner";
  // The switcher marks Coach as current anywhere in Coach onboarding or the Coach workspace (US3 scenario 8, FR-075).
  const switcherMode: Mode = pathname.startsWith("/coach") ? "coach" : "learner";
  const nav = mode === "coach" ? coachNav(confirmed) : learnerNav(confirmed?.state === "none" || confirmed?.state === "draft");

  return (
    <div className="flex flex-1 flex-col bg-canvas selection:bg-sky-pale selection:text-navy">
      <a className="skip-link" href="#main">
        Skip to content
      </a>
      <header className="sticky top-0 z-30 h-16 border-b border-navy/8 bg-white">
        <div className="flex h-full items-center gap-2 px-4 sm:gap-4 sm:px-6 lg:px-8">
          <GuardedLink href="/" aria-label="BrightPath home" className="shrink-0 rounded-lg">
            <Logo />
          </GuardedLink>
          <div className="flex min-w-0 flex-1 justify-center">{signedIn && <SearchPlaceholder />}</div>
          {signedIn && (
            <div className="flex shrink-0 items-center gap-1 sm:gap-2">
              <WorkspaceSwitcher mode={switcherMode} className="mr-1 hidden sm:mr-2 sm:inline-flex" />
              <PlaceholderIconButton icon="messages" label="Messages" tipSide="below" />
              <PlaceholderIconButton icon="notifications" label="Notifications" tipSide="below" />
              <span className="ml-1 sm:ml-2">
                <AccountMenu />
              </span>
            </div>
          )}
        </div>
      </header>

      <div className="flex flex-1">
        {signedIn && <Sidebar nav={nav} expanded={sidebarExpanded} onToggle={() => setSidebarExpanded((v) => !v)} />}
        <div className="flex min-w-0 flex-1 flex-col">
          {signedIn && <MobileNav nav={nav} switcher={<WorkspaceSwitcher mode={switcherMode} className="inline-flex sm:hidden" />} />}
          <main id="main" className="flex flex-1 flex-col">
            <div className="mx-auto w-full max-w-[1440px] flex-1 px-4 sm:px-6 lg:px-8">
              <RequireAuth>{children}</RequireAuth>
            </div>
          </main>
        </div>
      </div>
    </div>
  );
}

type Mode = "learner" | "coach";
type NavLink = { href: string; label: string; icon: IconName };
type Nav = { label: string; primary: NavLink[]; upcoming: { label: string; icon: IconName }[] };

// "Become a Coach" is shown only for the backend-confirmed `none` and `draft` states (supersession row 2); while the
// state is loading or unknown it is not offered.
const learnerNav = (becomeCoach: boolean): Nav => ({
  label: "Learner workspace",
  primary: [
    { href: "/home", label: "Home", icon: "home" },
    { href: "/discover", label: "Discover Coaches", icon: "discover" },
    ...(becomeCoach ? [{ href: "/coach/onboarding", label: "Become a Coach", icon: "coach" as const }] : []),
  ],
  upcoming: [
    { label: "My Bookings", icon: "bookings" },
    { label: "Messages", icon: "messages" },
    { label: "Saved Coaches", icon: "saved" },
  ],
});

// Coach items depend on the backend's capabilities, and unavailable items are never working links (FR-075).
// Overview needs `view_dashboard`, My Coach Profile needs `view_profile`; Services to Earnings stay Coming soon (FR-077).
const coachNav = (coach: CoachStatus | null): Nav => ({
  label: "Coach workspace",
  primary: [
    ...(coach?.capabilities.view_dashboard ? [{ href: "/coach/dashboard", label: "Overview", icon: "dashboard" as const }] : []),
    ...(coach?.capabilities.view_profile ? [{ href: "/coach/profile", label: "My Coach Profile", icon: "profile" as const }] : []),
  ],
  upcoming: [
    { label: "My Services", icon: "services" },
    { label: "Bookings", icon: "bookings" },
    { label: "Availability", icon: "clock" },
    { label: "Messages", icon: "messages" },
    { label: "Earnings", icon: "wallet" },
  ],
});

/**
 * Learner / Coach segmented switch. Links, not toggles: Learner goes to /home and Coach to /coach/dashboard, where
 * `CoachGate` routes by the backend-confirmed state (contracts/ui-routes.md §3). aria-current marks the active one.
 */
function WorkspaceSwitcher({ mode, className = "" }: { mode: Mode; className?: string }) {
  const options: { key: Mode; label: string; href: string }[] = [
    { key: "learner", label: "Learner", href: "/home" },
    { key: "coach", label: "Coach", href: "/coach/dashboard" },
  ];
  return (
    <nav aria-label="Switch workspace" className={`items-center rounded-full bg-canvas p-1 ring-1 ring-navy/10 ${className}`}>
      {options.map(({ key, label, href }) => {
        const active = key === mode;
        return (
          <GuardedLink
            key={key}
            href={href}
            aria-current={active ? "true" : undefined}
            className={`inline-flex h-8 items-center rounded-full! px-3.5 text-[13px] font-semibold transition-colors duration-150 ${
              active ? "bg-navy text-white shadow-[0_1px_2px_rgb(27_37_80/0.2)]" : "text-navy/70 hover:bg-white hover:text-navy"
            }`}
          >
            {label}
            {active && <span className="sr-only"> (current workspace)</span>}
          </GuardedLink>
        );
      })}
    </nav>
  );
}

const SIDEBAR_ID = "workspace-sidebar";

/** Label shown beside (sidebar) or below (top bar) an icon-only control on hover and keyboard focus. */
function Tip({ children, side }: { children: React.ReactNode; side: "right" | "below" }) {
  const place = side === "right" ? "left-full top-1/2 ml-3 -translate-y-1/2" : "right-0 top-full mt-2";
  return (
    <span
      aria-hidden="true"
      className={`pointer-events-none absolute z-40 whitespace-nowrap rounded-lg bg-navy px-2.5 py-1.5 text-[13px] font-medium text-white opacity-0 shadow-[0_6px_16px_rgb(27_37_80/0.18)] transition-opacity duration-150 group-hover:opacity-100 group-focus-within:opacity-100 ${place}`}
    >
      {children}
    </span>
  );
}

/** A focusable, inert control for a feature that isn't available yet: announced as unavailable, does nothing. */
function PlaceholderIconButton({ icon, label, tipSide }: { icon: IconName; label: string; tipSide: "right" | "below" }) {
  return (
    <span className="group relative inline-flex">
      <button
        type="button"
        aria-disabled="true"
        className="inline-flex size-10 cursor-not-allowed items-center justify-center rounded-xl! text-navy/45 sm:size-11"
      >
        <Icon name={icon} />
        <span className="sr-only">{label} (coming soon)</span>
      </button>
      <Tip side={tipSide}>{label} · Coming soon</Tip>
    </span>
  );
}

function SearchPlaceholder() {
  return (
    <div role="search" className="relative hidden w-full max-w-[440px] md:block">
      <label htmlFor="workspace-search" className="sr-only">
        Search BrightPath (coming soon)
      </label>
      <Icon name="search" size={18} className="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-navy/40" />
      <input
        id="workspace-search"
        type="search"
        disabled
        placeholder="Search BrightPath"
        className="h-10 w-full cursor-not-allowed rounded-full border border-navy/10 bg-canvas pl-11 pr-24 text-[14px] text-navy placeholder:text-ink/75"
      />
      <span className="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 rounded-full bg-white px-2.5 py-1 text-[12px] font-semibold text-ink ring-1 ring-navy/10">
        Coming soon
      </span>
    </div>
  );
}

// Sidebar rows share one geometry in both modes (48px-wide hit area at 72px, 13px icon inset), so icons stay put
// while the width animates; labels clip inside their row instead of spilling over the content.
const row = "flex h-11 w-full items-center gap-3 overflow-hidden whitespace-nowrap rounded-xl! px-[13px] text-[15px]";

/** Sidebar (md and up): expanded with labels, or collapsed to icons with tooltips. */
function Sidebar({ nav, expanded, onToggle }: { nav: Nav; expanded: boolean; onToggle: () => void }) {
  const pathname = usePathname();
  return (
    <nav
      id={SIDEBAR_ID}
      aria-label={nav.label}
      className={`sticky top-16 z-20 hidden h-[calc(100svh-4rem)] shrink-0 flex-col border-r border-navy/8 bg-white px-3 py-4 transition-[width] duration-200 ease-out motion-reduce:transition-none md:flex ${
        expanded ? "w-[232px]" : "w-[72px]"
      }`}
    >
      <ul hidden={nav.primary.length === 0} className="flex flex-col gap-1">
        {nav.primary.map(({ href, label, icon }) => {
          const current = pathname === href;
          return (
            <li key={href} className="group relative">
              {current && <span aria-hidden="true" className="absolute -left-3 top-1/2 h-6 w-[3px] -translate-y-1/2 rounded-r-full bg-navy" />}
              <GuardedLink
                href={href}
                aria-current={current ? "page" : undefined}
                className={`${row} transition-colors ${
                  current ? "bg-sky-pale font-semibold text-navy" : "font-medium text-navy/75 hover:bg-navy/5 hover:text-navy"
                }`}
              >
                <Icon name={icon} className="shrink-0" />
                <span className={expanded ? "truncate" : "sr-only"}>{label}</span>
              </GuardedLink>
              {!expanded && <Tip side="right">{label}</Tip>}
            </li>
          );
        })}
      </ul>

      {nav.primary.length > 0 && <span aria-hidden="true" className="mx-2 my-3 h-px bg-navy/10" />}
      {expanded && (
        <p aria-hidden="true" className="px-[13px] pb-1.5 text-[12px] font-semibold uppercase tracking-[0.06em] text-ink">
          Coming soon
        </p>
      )}
      <ul aria-label="Coming soon" className="flex flex-col gap-1">
        {nav.upcoming.map(({ label, icon }) => (
          <li key={label} className="group relative">
            <button type="button" aria-disabled="true" className={`${row} cursor-not-allowed font-medium text-navy/70`}>
              <Icon name={icon} className="shrink-0" />
              <span className={expanded ? "truncate" : "sr-only"}>
                {label}
                <span className="sr-only"> (coming soon)</span>
              </span>
            </button>
            {!expanded && <Tip side="right">{label} · Coming soon</Tip>}
          </li>
        ))}
      </ul>

      <div className="group relative mt-auto border-t border-navy/8 pt-3">
        <button
          type="button"
          aria-expanded={expanded}
          aria-controls={SIDEBAR_ID}
          onClick={onToggle}
          className={`${row} font-medium text-navy/70 transition-colors hover:bg-navy/5 hover:text-navy`}
        >
          <Icon
            name="chevronLeft"
            className={`shrink-0 transition-transform duration-200 motion-reduce:transition-none ${expanded ? "" : "rotate-180"}`}
          />
          <span className={expanded ? "truncate" : "sr-only"}>{expanded ? "Collapse sidebar" : "Expand sidebar"}</span>
        </button>
        {!expanded && <Tip side="right">Expand sidebar</Tip>}
      </div>
    </nav>
  );
}

/**
 * Below md: the working destinations as a short, horizontally scrollable row (upcoming items are listed only in the
 * desktop sidebar). Below sm, the workspace switcher sits above it because the top bar has no room for it.
 */
function MobileNav({ nav, switcher }: { nav: Nav; switcher: React.ReactNode }) {
  const pathname = usePathname();
  return (
    <div className="border-b border-navy/8 bg-white px-4 py-1.5 sm:px-6 md:hidden">
      <div className="pt-1.5 sm:hidden">{switcher}</div>
      <nav aria-label={nav.label} hidden={nav.primary.length === 0} className="-mx-1">
        <ul className="flex gap-1.5 overflow-x-auto p-1">
          {nav.primary.map(({ href, label, icon }) => {
            const current = pathname === href;
            return (
              <li key={href} className="shrink-0">
                <GuardedLink
                  href={href}
                  aria-current={current ? "page" : undefined}
                  className={`inline-flex h-10 items-center gap-2 rounded-full! px-3.5 text-[15px] font-semibold transition-colors ${
                    current ? "bg-sky-pale text-navy" : "text-navy/75 hover:bg-navy/5 hover:text-navy"
                  }`}
                >
                  <Icon name={icon} size={20} />
                  {label}
                </GuardedLink>
              </li>
            );
          })}
        </ul>
      </nav>
    </div>
  );
}
