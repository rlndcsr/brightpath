"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useAuth } from "@/components/auth/AuthProvider";
import { RequireAuth } from "@/components/auth/guards";
import { Logo } from "@/components/Logo";
import { SignOutButton } from "./SignOutButton";

/**
 * Frame for signed-in pages: a compact white top bar (no marketing header or footer) over a solid neutral
 * canvas. The sky and other atmospheric backgrounds belong to the public site only; every page under this
 * shell inherits the plain workspace look. Content renders only after the backend confirms the session (FR-071).
 */
export function DashboardShell({ children }: { children: React.ReactNode }) {
  const auth = useAuth();
  const firstName = auth.status === "authenticated" ? auth.user?.profile?.first_name : undefined;

  return (
    <div className="relative flex flex-1 flex-col bg-canvas selection:bg-sky-pale selection:text-navy">
      <a className="skip-link" href="#main">
        Skip to content
      </a>
      <header className="relative border-b border-navy/8 bg-white">
        <div className="mx-auto flex h-[76px] w-full max-w-[960px] items-center justify-between gap-4 px-5 sm:px-8">
          <Link href="/" aria-label="BrightPath home" className="rounded-lg">
            <Logo />
          </Link>
          {auth.status === "authenticated" && (
            <div className="flex items-center gap-3">
              {firstName && (
                <span className="hidden max-w-[220px] truncate text-[15px] font-medium text-navy/85 sm:inline">{firstName}</span>
              )}
              <SignOutButton />
            </div>
          )}
        </div>
      </header>
      {auth.status === "authenticated" && <DashboardNav />}
      <main id="main" className="relative flex flex-1 flex-col">
        <RequireAuth>{children}</RequireAuth>
      </main>
    </div>
  );
}

const NAV = [
  { href: "/dashboard", label: "Dashboard" },
  { href: "/dashboard/profile", label: "My Profile" },
] as const;

/** Signed-in area navigation (Increment 3, contracts/ui-routes.md). */
function DashboardNav() {
  const pathname = usePathname();

  return (
    <nav aria-label="Dashboard" className="relative">
      <ul className="mx-auto flex w-full max-w-[960px] gap-1.5 px-5 pt-4 sm:px-8">
        {NAV.map(({ href, label }) => {
          const current = pathname === href;
          return (
            <li key={href}>
              <Link
                href={href}
                aria-current={current ? "page" : undefined}
                className={`inline-flex h-10 items-center rounded-full px-4 text-[15px] font-semibold transition-colors ${
                  current ? "bg-white text-navy shadow-[0_1px_2px_rgb(27_37_80/0.08)] ring-1 ring-navy/10" : "text-navy/75 hover:bg-white hover:text-navy"
                }`}
              >
                {label}
              </Link>
            </li>
          );
        })}
      </ul>
    </nav>
  );
}
