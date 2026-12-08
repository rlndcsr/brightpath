"use client";

import Link from "next/link";
import { useAuth } from "@/components/auth/AuthProvider";
import { RequireAuth } from "@/components/auth/guards";
import { Logo } from "@/components/Logo";
import { SignOutButton } from "./SignOutButton";

/**
 * Frame for signed-in pages: a compact top bar (no marketing header or footer), on the same sky band
 * as the auth pages. Content renders only after the backend confirms the session (FR-071).
 */
export function DashboardShell({ children }: { children: React.ReactNode }) {
  const auth = useAuth();
  const firstName = auth.status === "authenticated" ? auth.user?.profile?.first_name : undefined;

  return (
    <div className="relative flex flex-1 flex-col selection:bg-sky-pale selection:text-navy">
      <div
        aria-hidden="true"
        className="sky pointer-events-none absolute inset-x-0 top-0 h-[320px]"
        style={{ maskImage: "linear-gradient(to bottom, #000 35%, transparent)" }}
      />
      <a className="skip-link" href="#main">
        Skip to content
      </a>
      <header className="relative border-b border-white/60">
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
      <main id="main" className="relative flex flex-1 flex-col">
        <RequireAuth>{children}</RequireAuth>
      </main>
    </div>
  );
}
