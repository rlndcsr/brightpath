"use client";

import { AnimatePresence, motion, useReducedMotion } from "motion/react";
import { usePathname } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { RequireAuth } from "@/components/auth/guards";
import { CoachStatusProvider, hasCoachProfile, useCoachStatus } from "@/components/coach/CoachStatusProvider";
import { Logo } from "@/components/Logo";
import { EASE_ENTER } from "@/components/motion/Motion";
import { GuardedLink, NavigationBlockerProvider } from "@/components/navigation/NavigationBlocker";
import type { CoachStatus } from "@/lib/api";
import { AccountMenu } from "./AccountMenu";
import { Icon, type IconName } from "./icons";

/**
 * Application shell for every signed-in page: a full-width white top bar (logo, search placeholder, Messages and
 * Notifications placeholders, account avatar menu), a sidebar from lg (1024px) up that expands (232px, icons and labels)
 * or collapses (72px, icons with tooltips), a hamburger-triggered navigation drawer below lg (same items, one list
 * component), and a content frame (max 1440px; 16/24/32px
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
/** Links set only by the gated marketplace presentation prototype; without them these items stay Coming soon. */
type PrototypeLinks = { coachServices: string; learnerBookings: string; coachBookings: string };

export function DashboardShell({ children, prototypeLinks }: { children: React.ReactNode; prototypeLinks?: PrototypeLinks }) {
  return (
    <NavigationBlockerProvider>
      <CoachStatusProvider>
        <Shell prototypeLinks={prototypeLinks}>{children}</Shell>
      </CoachStatusProvider>
    </NavigationBlockerProvider>
  );
}

function Shell({ children, prototypeLinks }: { children: React.ReactNode; prototypeLinks?: PrototypeLinks }) {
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
  const nav =
    mode === "coach"
      ? coachNav(confirmed, prototypeLinks)
      : learnerNav(confirmed?.state === "none" || confirmed?.state === "draft", prototypeLinks);
  // Navigation drawer below lg. Any route change closes it (adjusting state during render, not in an effect).
  const [drawerOpen, setDrawerOpen] = useState(false);
  const [drawerPath, setDrawerPath] = useState(pathname);
  if (drawerPath !== pathname) {
    setDrawerPath(pathname);
    setDrawerOpen(false);
  }
  const menuButton = useRef<HTMLButtonElement>(null);

  return (
    <div className="flex flex-1 flex-col bg-canvas selection:bg-sky-pale selection:text-navy">
      <a className="skip-link" href="#main">
        Skip to content
      </a>
      <header className="sticky top-0 z-30 h-16 border-b border-navy/8 bg-white">
        <div className="flex h-full items-center gap-2 px-4 sm:gap-4 sm:px-6 lg:px-8">
          {signedIn && (
            <button
              ref={menuButton}
              type="button"
              onClick={() => setDrawerOpen(true)}
              aria-label="Open navigation"
              aria-haspopup="dialog"
              aria-expanded={drawerOpen}
              aria-controls={DRAWER_ID}
              className="-ml-1.5 inline-flex size-10 shrink-0 items-center justify-center rounded-lg text-navy transition-colors duration-150 hover:bg-navy/[0.045] motion-reduce:transition-none lg:hidden"
            >
              <Icon name="menu" />
            </button>
          )}
          <GuardedLink href="/" aria-label="BrightPath home" className="shrink-0 rounded-md">
            <Logo />
          </GuardedLink>
          <div className="flex min-w-0 flex-1 justify-center">{signedIn && <SearchPlaceholder />}</div>
          {signedIn && (
            <div className="flex shrink-0 items-center gap-1 sm:gap-2">
              <WorkspaceSwitcher mode={switcherMode} className="mr-1 hidden sm:mr-2 sm:inline-flex" />
              {/* Below sm the Messages placeholder is listed in the drawer's Coming soon group instead, so the bar fits 320px. */}
              <span className="hidden sm:inline-flex">
                <PlaceholderIconButton icon="messages" label="Messages" tipSide="below" />
              </span>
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
          <main id="main" className="flex flex-1 flex-col">
            <div className="mx-auto w-full max-w-[1440px] flex-1 px-4 sm:px-6 lg:px-8">
              <RequireAuth>{children}</RequireAuth>
            </div>
          </main>
        </div>
      </div>
      {signedIn && (
        <NavDrawer
          open={drawerOpen}
          onClose={() => setDrawerOpen(false)}
          returnFocus={menuButton}
          nav={nav}
          switcher={<WorkspaceSwitcher mode={switcherMode} onNavigate={() => setDrawerOpen(false)} className="flex w-fit" />}
        />
      )}
    </div>
  );
}

/** Nested routes keep their section current (e.g. a Coach profile under Discover Coaches). */
const isCurrent = (pathname: string, href: string) => pathname === href || pathname.startsWith(`${href}/`);

type Mode = "learner" | "coach";
type NavLink = { href: string; label: string; icon: IconName };
type Nav = { label: string; primary: NavLink[]; upcoming: { label: string; icon: IconName }[] };

// "Become a Coach" is shown only for the backend-confirmed `none` and `draft` states (supersession row 2); while the
// state is loading or unknown it is not offered.
const learnerNav = (becomeCoach: boolean, links?: PrototypeLinks): Nav => ({
  label: "Learner workspace",
  primary: [
    { href: "/home", label: "Home", icon: "home" },
    { href: "/discover", label: "Discover Coaches", icon: "discover" },
    ...(links ? [{ href: links.learnerBookings, label: "My Bookings", icon: "bookings" as const }] : []),
    ...(becomeCoach ? [{ href: "/coach/onboarding", label: "Become a Coach", icon: "coach" as const }] : []),
  ],
  upcoming: [
    ...(links ? [] : [{ label: "My Bookings", icon: "bookings" as const }]),
    { label: "Messages", icon: "messages" },
    { label: "Saved Coaches", icon: "saved" },
  ],
});

// Coach items depend on the backend's capabilities, and unavailable items are never working links (FR-075).
// Overview needs `view_dashboard`, My Coach Profile needs `view_profile`; Services to Earnings stay Coming soon (FR-077).
const coachNav = (coach: CoachStatus | null, links?: PrototypeLinks): Nav => ({
  label: "Coach workspace",
  primary: [
    ...(coach?.capabilities.view_dashboard ? [{ href: "/coach/dashboard", label: "Overview", icon: "dashboard" as const }] : []),
    ...(links && coach?.capabilities.view_dashboard ? [{ href: links.coachServices, label: "My Services", icon: "services" as const }] : []),
    ...(links && coach?.capabilities.view_dashboard ? [{ href: links.coachBookings, label: "Bookings", icon: "bookings" as const }] : []),
    ...(coach?.capabilities.view_profile ? [{ href: "/coach/profile", label: "My Coach Profile", icon: "profile" as const }] : []),
  ],
  upcoming: [
    ...(links ? [] : [{ label: "My Services", icon: "services" as const }, { label: "Bookings", icon: "bookings" as const }]),
    { label: "Availability", icon: "clock" },
    { label: "Messages", icon: "messages" },
    { label: "Earnings", icon: "wallet" },
  ],
});

/**
 * Learner / Coach segmented switch. Links, not toggles: Learner goes to /home and Coach to /coach/dashboard, where
 * `CoachGate` routes by the backend-confirmed state (contracts/ui-routes.md §3). aria-current marks the active one.
 */
function WorkspaceSwitcher({ mode, className = "", onNavigate }: { mode: Mode; className?: string; onNavigate?: () => void }) {
  const options: { key: Mode; label: string; href: string }[] = [
    { key: "learner", label: "Learner", href: "/home" },
    { key: "coach", label: "Coach", href: "/coach/dashboard" },
  ];
  return (
    <nav aria-label="Switch workspace" className={`items-center gap-0.5 rounded-full bg-navy/[0.05] p-[3px] ${className}`}>
      {options.map(({ key, label, href }) => {
        const active = key === mode;
        return (
          <GuardedLink
            key={key}
            href={href}
            onClick={onNavigate}
            aria-current={active ? "true" : undefined}
            className={`inline-flex h-8 items-center rounded-full px-3.5 text-[13px] font-semibold transition-colors duration-150 motion-reduce:transition-none ${
              active ? "bg-navy text-white shadow-[0_1px_2px_rgb(27_37_80/0.2)]" : "text-navy/75 hover:bg-white hover:text-navy"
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
const DRAWER_ID = "workspace-drawer";

/** Label shown beside (sidebar) or below (top bar) an icon-only control on hover and keyboard focus. */
function Tip({ children, side }: { children: React.ReactNode; side: "right" | "below" }) {
  const place = side === "right" ? "left-full top-1/2 ml-3 -translate-y-1/2" : "right-0 top-full mt-2";
  return (
    <span
      aria-hidden="true"
      className={`pointer-events-none absolute z-40 whitespace-nowrap rounded-md bg-navy px-2 py-1 text-[13px] font-medium text-white opacity-0 shadow-[0_4px_12px_rgb(27_37_80/0.18)] transition-opacity duration-150 group-hover:opacity-100 group-focus-within:opacity-100 ${place}`}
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
        className="inline-flex size-10 cursor-not-allowed items-center justify-center rounded-lg text-navy/45 sm:size-11"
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
      <Icon name="search" size={18} className="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-navy/40" />
      <input
        id="workspace-search"
        type="search"
        disabled
        placeholder="Search BrightPath"
        className="h-10 w-full cursor-not-allowed rounded-[10px] border border-navy/10 bg-canvas pl-10 pr-28 text-[14px] text-navy placeholder:text-ink/75"
      />
      <span className="tag tag-muted pointer-events-none absolute right-2 top-1/2 min-h-6 -translate-y-1/2 bg-white px-2 text-[12px] font-semibold">
        Coming soon
      </span>
    </div>
  );
}

// Sidebar rows share one geometry in both modes (48px-wide hit area at 72px, 13px icon inset), so icons stay put
// while the width animates; labels clip inside their row instead of spilling over the content.
const row = "flex h-10 w-full items-center gap-3 overflow-hidden whitespace-nowrap rounded-lg px-[13px] text-[15px]";

/** Sidebar (lg and up): expanded with labels, or collapsed to icons with tooltips. */
function Sidebar({ nav, expanded, onToggle }: { nav: Nav; expanded: boolean; onToggle: () => void }) {
  return (
    <nav
      id={SIDEBAR_ID}
      aria-label={nav.label}
      className={`sticky top-16 z-20 hidden h-[calc(100svh-4rem)] shrink-0 flex-col border-r border-navy/8 bg-white px-3 py-4 transition-[width] duration-200 ease-out motion-reduce:transition-none lg:flex ${
        expanded ? "w-[232px]" : "w-[72px]"
      }`}
    >
      <NavItems nav={nav} expanded={expanded} />

      <div className="group relative mt-auto border-t border-navy/8 pt-3">
        <button
          type="button"
          aria-expanded={expanded}
          aria-controls={SIDEBAR_ID}
          onClick={onToggle}
          className={`${row} font-medium text-navy/70 transition-colors hover:bg-navy/[0.045] hover:text-navy`}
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

/** The workspace's destinations and its Coming soon items: one list for the sidebar and the drawer. */
function NavItems({ nav, expanded, onNavigate }: { nav: Nav; expanded: boolean; onNavigate?: () => void }) {
  const pathname = usePathname();
  return (
    <>
      <ul hidden={nav.primary.length === 0} className="flex flex-col gap-0.5">
        {nav.primary.map(({ href, label, icon }) => {
          const current = isCurrent(pathname, href);
          return (
            <li key={href} className="group relative">
              <GuardedLink
                href={href}
                onClick={onNavigate}
                aria-current={current ? "page" : undefined}
                className={`${row} transition-colors duration-150 motion-reduce:transition-none ${
                  current ? "bg-sky-pale/80 font-semibold text-navy" : "font-medium text-navy/75 hover:bg-navy/[0.045] hover:text-navy"
                }`}
              >
                <Icon name={icon} className={`shrink-0 ${current ? "text-navy" : "text-navy/60"}`} />
                <span className={expanded ? "truncate" : "sr-only"}>{label}</span>
              </GuardedLink>
              {!expanded && <Tip side="right">{label}</Tip>}
            </li>
          );
        })}
      </ul>

      {nav.primary.length > 0 && <span aria-hidden="true" className="mx-2 my-4 h-px bg-navy/8" />}
      {expanded && (
        <p aria-hidden="true" className="px-[13px] pb-1.5 text-[13px] font-semibold text-ink">
          Coming soon
        </p>
      )}
      <ul aria-label="Coming soon" className="flex flex-col gap-0.5">
        {nav.upcoming.map(({ label, icon }) => (
          <li key={label} className="group relative">
            <button type="button" aria-disabled="true" className={`${row} cursor-not-allowed font-medium text-navy/70`}>
              <Icon name={icon} className="shrink-0 text-navy/45" />
              <span className={expanded ? "truncate" : "sr-only"}>
                {label}
                <span className="sr-only"> (coming soon)</span>
              </span>
            </button>
            {!expanded && <Tip side="right">{label} · Coming soon</Tip>}
          </li>
        ))}
      </ul>
    </>
  );
}

/**
 * Navigation drawer below lg: a native modal dialog (focus moves inside, the page is inert, Tab stays within, Escape
 * closes), sliding in from the left over a subtle backdrop. It closes on a navigation choice, a backdrop click, Escape,
 * a route change or on reaching the desktop layout; the page does not scroll behind it, and focus returns to the
 * hamburger button. Motion is a short slide and fade, none under reduced motion.
 */
function NavDrawer({
  open,
  onClose,
  returnFocus,
  nav,
  switcher,
}: {
  open: boolean;
  onClose: () => void;
  returnFocus: React.RefObject<HTMLButtonElement | null>;
  nav: Nav;
  switcher: React.ReactNode;
}) {
  const dialog = useRef<HTMLDialogElement>(null);
  const closeButton = useRef<HTMLButtonElement>(null);
  const reduce = useReducedMotion();
  const latestClose = useRef(onClose);
  useEffect(() => {
    latestClose.current = onClose;
  });

  useEffect(() => {
    const d = dialog.current;
    if (!open || !d) return;
    if (!d.open) d.showModal();
    closeButton.current?.focus();
    const root = document.documentElement;
    const overflow = root.style.overflow;
    root.style.overflow = "hidden";
    const desktop = window.matchMedia("(min-width: 1024px)");
    const onDesktop = () => {
      if (desktop.matches) latestClose.current();
    };
    desktop.addEventListener("change", onDesktop);
    return () => {
      root.style.overflow = overflow;
      desktop.removeEventListener("change", onDesktop);
    };
  }, [open]);

  // After the exit animation: close the native dialog and return focus to the hamburger button.
  const finish = () => {
    if (dialog.current?.open) dialog.current.close();
    returnFocus.current?.focus();
  };
  const duration = reduce ? 0 : 0.24;

  return (
    <dialog
      ref={dialog}
      id={DRAWER_ID}
      aria-label={`${nav.label} navigation`}
      onCancel={(e) => {
        e.preventDefault();
        onClose();
      }}
      onClose={() => {
        if (open) onClose();
      }}
      className="fixed inset-0 m-0 h-dvh max-h-none w-screen max-w-none overflow-hidden bg-transparent p-0 backdrop:bg-transparent lg:hidden"
    >
      <AnimatePresence onExitComplete={finish}>
        {open && (
          <motion.div
            key="backdrop"
            aria-hidden="true"
            onClick={onClose}
            className="absolute inset-0 bg-navy/30"
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            exit={{ opacity: 0 }}
            transition={{ duration }}
          />
        )}
        {open && (
          <motion.div
            key="panel"
            className="absolute inset-y-0 left-0 flex w-[min(18rem,calc(100vw-3rem))] flex-col overflow-y-auto border-r border-navy/8 bg-white shadow-[0_12px_32px_-12px_rgb(27_37_80/0.35)]"
            initial={{ x: reduce ? 0 : "-100%" }}
            animate={{ x: 0 }}
            exit={{ x: reduce ? 0 : "-100%" }}
            transition={{ duration, ease: EASE_ENTER }}
          >
            <div className="flex h-16 shrink-0 items-center justify-between gap-2 border-b border-navy/8 pl-4 pr-3">
              <GuardedLink href="/" aria-label="BrightPath home" onClick={onClose} className="rounded-md">
                <Logo />
              </GuardedLink>
              <button
                ref={closeButton}
                type="button"
                onClick={onClose}
                aria-label="Close navigation"
                className="inline-flex size-10 shrink-0 items-center justify-center rounded-lg text-navy transition-colors duration-150 hover:bg-navy/[0.045] motion-reduce:transition-none"
              >
                <Icon name="close" />
              </button>
            </div>
            <div className="px-4 pt-4 sm:hidden">{switcher}</div>
            <nav aria-label={nav.label} className="flex flex-col px-3 py-4">
              <NavItems nav={nav} expanded onNavigate={onClose} />
            </nav>
          </motion.div>
        )}
      </AnimatePresence>
    </dialog>
  );
}
