"use client";

import Link from "next/link";
import { useAuth } from "@/components/auth/AuthProvider";
import { EmailVerificationPrompt } from "@/components/verification/EmailVerificationPrompt";

/**
 * The signed-in user's own account details, exactly as the backend returned them (FR-072, SC-016).
 * Nothing here is invented: no bookings, Coaches, or progress, which do not exist yet.
 */
export function DashboardView() {
  const { user } = useAuth();
  if (!user) return null;

  const firstName = user.profile?.first_name ?? "";
  const fullName = [user.profile?.first_name, user.profile?.last_name].filter(Boolean).join(" ");

  return (
    // Side padding and max width come from the workspace shell; this page keeps a comfortable reading width.
    <div className="rise w-full max-w-[720px] pb-16 pt-6 sm:pt-8">
      {/* wrap-anywhere: names allow 100 characters, so a long single word must wrap instead of widening the page. */}
      <h1 className="text-balance font-serif text-[40px] font-medium leading-[1.04] tracking-[-0.025em] text-navy wrap-anywhere sm:text-[48px]">
        Welcome, <em className="font-semibold">{firstName}</em>
      </h1>
      <p className="mt-3 max-w-[520px] text-pretty text-[16px] leading-[1.55] text-ink">
        You&apos;re signed in to BrightPath. Here are your account details.
      </p>

      <section
        aria-labelledby="account-heading"
        className="mt-8 rounded-[28px] bg-white p-6 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)] ring-1 ring-navy/8 sm:p-8"
      >
        <h2 id="account-heading" className="font-serif text-[24px] font-medium tracking-[-0.015em] text-navy">
          Your account
        </h2>
        <dl className="mt-5 divide-y divide-navy/8">
          <Row term="Name">
            <span className="wrap-anywhere">{fullName}</span>
          </Row>
          <Row term="Email">
            <span className="break-all">{user.email}</span>
          </Row>
          <Row term="Account status">
            {user.status === "active" ? (
              <span className="inline-flex items-center gap-2">
                <span aria-hidden="true" className="size-2 rounded-full bg-mint" />
                Active
              </span>
            ) : (
              user.status
            )}
          </Row>
          <Row term="Email verification">
            <span role="status">
              {user.email_verified_at ? (
                <span className="inline-flex items-center gap-2">
                  <span aria-hidden="true" className="size-2 rounded-full bg-mint" />
                  Verified
                </span>
              ) : (
                "Not verified"
              )}
            </span>
            {!user.email_verified_at && <EmailVerificationPrompt className="mt-3 text-[14px] font-normal" />}
          </Row>
        </dl>
      </section>

      <p className="mt-6 flex items-start gap-2.5 rounded-2xl bg-sky-pale/70 px-4 py-3 text-[14px] leading-snug text-navy ring-1 ring-sky/60">
        <svg className="mt-0.5 shrink-0" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
          <circle cx="12" cy="12" r="9" />
          <path d="M12 11v5.5M12 7.5v.01" />
        </svg>
        <span>
          Development preview: finding Coaches and booking sessions aren&apos;t available yet. You can update your
          personal details in{" "}
          <Link href="/dashboard/profile" className="font-semibold underline decoration-navy/35 underline-offset-[3px] hover:decoration-navy">
            My Profile
          </Link>
          .
        </span>
      </p>
    </div>
  );
}

function Row({ term, children }: { term: string; children: React.ReactNode }) {
  return (
    <div className="grid gap-1 py-4 first:pt-0 last:pb-0 sm:grid-cols-[180px_minmax(0,1fr)] sm:gap-6">
      <dt className="text-[14px] font-semibold text-ink">{term}</dt>
      <dd className="text-[16px] font-medium text-navy">{children}</dd>
    </div>
  );
}
