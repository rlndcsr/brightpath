import Link from "next/link";
import { BrandPanel } from "@/components/auth/BrandPanel";
import { RedirectIfAuthenticated } from "@/components/auth/guards";
import { Logo } from "@/components/Logo";

// Standalone frame for Sign Up and Sign In (spec FR-027): no site header or footer, just the
// brand, a way home, the form column and, from 1024px, the brand panel. It persists across
// /login <-> /signup navigation, so only the form column changes.
export default function AuthLayout({ children }: { children: React.ReactNode }) {
  return (
    <div className="relative flex flex-1 flex-col selection:bg-sky-pale selection:text-navy lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(0,1.02fr)] lg:gap-8 lg:p-5">
      {/* Below 1024px the panel is omitted; a short sky band keeps the brand at the top. */}
      <div
        aria-hidden="true"
        className="sky pointer-events-none absolute inset-x-0 top-0 h-[300px] lg:hidden"
        style={{ maskImage: "linear-gradient(to bottom, #000 35%, transparent)" }}
      />

      <div className="relative flex min-w-0 flex-col px-5 sm:px-8 lg:px-4">
        <a className="skip-link" href="#main">
          Skip to content
        </a>
        {/* Same 440px axis as the form, so logo, heading and card share one column. */}
        <header className="mx-auto flex h-[76px] w-full max-w-[440px] items-center justify-between">
          <Link href="/" aria-label="BrightPath home" className="rounded-lg">
            <Logo />
          </Link>
          <Link
            href="/"
            className="group inline-flex min-h-11 items-center gap-1.5 whitespace-nowrap rounded-full! px-2 text-[15px] sm:px-3 font-medium text-navy/85 transition-colors hover:bg-white/70 hover:text-navy"
          >
            <svg className="transition-transform duration-150 group-hover:-translate-x-0.5" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
              <path d="M19 12H5M11 6l-6 6 6 6" />
            </svg>
            Back to home
          </Link>
        </header>

        <main id="main" className="flex flex-1 flex-col items-center justify-center pb-14 pt-4 lg:pb-8 lg:pt-2">
          <div className="rise w-full max-w-[440px]">
            <RedirectIfAuthenticated>{children}</RedirectIfAuthenticated>
          </div>
        </main>
      </div>

      <aside aria-label="About BrightPath" className="sticky top-5 hidden h-[calc(100svh-2.5rem)] lg:block">
        <BrandPanel />
      </aside>
    </div>
  );
}
