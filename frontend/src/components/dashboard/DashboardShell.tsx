"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useAuth } from "@/components/auth/AuthProvider";
import { RequireAuth } from "@/components/auth/guards";
import { Logo } from "@/components/Logo";
import { AccountMenu } from "./AccountMenu";
import { Icon, type IconName } from "./icons";

/**
 * Application shell for every signed-in page: a full-width white top bar (logo, search placeholder, Messages and
 * Notifications placeholders, account avatar menu), a compact icon sidebar from md up (a short link row below md),
 * and a content frame (max 1440px; 16/24/32px side padding) on the solid neutral canvas. No sky or atmospheric
 * backgrounds here: those belong to the public site. Pages render only after the backend confirms the session
 * (FR-071); workspace controls and personal data appear only once authenticated.
 *
 * Placeholders (search, messages, notifications, and the "coming soon" sidebar items) do nothing and make no
 * requests. They are marked unavailable (disabled, or aria-disabled with a "coming soon" label).
 */
export function DashboardShell({ children }: { children: React.ReactNode }) {
  const auth = useAuth();
  const signedIn = auth.status === "authenticated";

  return (
    <div className="flex flex-1 flex-col bg-canvas selection:bg-sky-pale selection:text-navy">
      <a className="skip-link" href="#main">
        Skip to content
      </a>
      <header className="sticky top-0 z-30 h-16 border-b border-navy/8 bg-white">
        <div className="flex h-full items-center gap-2 px-4 sm:gap-4 sm:px-6 lg:px-8">
          <Link href="/" aria-label="BrightPath home" className="shrink-0 rounded-lg">
            <Logo />
          </Link>
          <div className="flex min-w-0 flex-1 justify-center">{signedIn && <SearchPlaceholder />}</div>
          {signedIn && (
            <div className="flex shrink-0 items-center gap-1 sm:gap-2">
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
        {signedIn && <Sidebar />}
        <div className="flex min-w-0 flex-1 flex-col">
          {signedIn && <MobileNav />}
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

const PRIMARY: { href: string; label: string; icon: IconName }[] = [
  { href: "/dashboard", label: "Dashboard", icon: "dashboard" },
  { href: "/dashboard/profile", label: "My Profile", icon: "profile" },
];

const UPCOMING: { label: string; icon: IconName }[] = [
  { label: "Discover Coaches", icon: "discover" },
  { label: "Bookings", icon: "bookings" },
  { label: "Coach workspace", icon: "coach" },
  { label: "Settings", icon: "settings" },
];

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

/** Compact icon sidebar (md and up). */
function Sidebar() {
  const pathname = usePathname();
  return (
    <nav
      aria-label="Workspace"
      className="sticky top-16 z-20 hidden h-[calc(100svh-4rem)] w-[72px] shrink-0 flex-col items-center border-r border-navy/8 bg-white py-4 md:flex"
    >
      <ul className="flex flex-col items-center gap-1.5">
        {PRIMARY.map(({ href, label, icon }) => {
          const current = pathname === href;
          return (
            <li key={href} className="group relative">
              {current && <span aria-hidden="true" className="absolute -left-[14px] top-1/2 h-6 w-[3px] -translate-y-1/2 rounded-r-full bg-navy" />}
              <Link
                href={href}
                aria-current={current ? "page" : undefined}
                className={`flex size-11 items-center justify-center rounded-xl! transition-colors ${
                  current ? "bg-sky-pale text-navy" : "text-navy/70 hover:bg-navy/5 hover:text-navy"
                }`}
              >
                <Icon name={icon} />
                <span className="sr-only">{label}</span>
              </Link>
              <Tip side="right">{label}</Tip>
            </li>
          );
        })}
      </ul>
      <span aria-hidden="true" className="my-3 h-px w-8 bg-navy/10" />
      <ul aria-label="Coming soon" className="flex flex-col items-center gap-1.5">
        {UPCOMING.map(({ label, icon }) => (
          <li key={label}>
            <PlaceholderIconButton icon={icon} label={label} tipSide="right" />
          </li>
        ))}
      </ul>
    </nav>
  );
}

/** Below md: the working destinations as a short row. Upcoming items are listed only in the desktop sidebar. */
function MobileNav() {
  const pathname = usePathname();
  return (
    <nav aria-label="Workspace" className="border-b border-navy/8 bg-white md:hidden">
      <ul className="flex gap-1.5 px-4 py-2 sm:px-6">
        {PRIMARY.map(({ href, label, icon }) => {
          const current = pathname === href;
          return (
            <li key={href}>
              <Link
                href={href}
                aria-current={current ? "page" : undefined}
                className={`inline-flex h-10 items-center gap-2 rounded-full! px-3.5 text-[15px] font-semibold transition-colors ${
                  current ? "bg-sky-pale text-navy" : "text-navy/75 hover:bg-navy/5 hover:text-navy"
                }`}
              >
                <Icon name={icon} size={20} />
                {label}
              </Link>
            </li>
          );
        })}
      </ul>
    </nav>
  );
}
