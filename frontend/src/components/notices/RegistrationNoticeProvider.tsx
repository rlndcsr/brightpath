"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useRef } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import type { VerificationEmailMeta } from "@/lib/api";

/**
 * The one-time registration notice (Feature 003 TC-4; contracts/ui-routes.md §3; research R13 and R19).
 *
 * `SignUpForm` stores `meta.verification_email` right after the 201, before it navigates to `/home`, and `HomeView`
 * takes it once. The notice is bound to the new account's id and lives only in memory:
 * - `take(userId)` returns it only for that account, and clears it on that read;
 * - it is cleared when the signed-in account changes or signs out, after 60 seconds unread (abandonment), and on
 *   reload (nothing is persisted: no Web Storage, cookies or query parameters).
 * A missing `meta` is stored as `unavailable`, which shows the "request it from your dashboard" variant.
 *
 * Mounted inside `AuthProvider` in the root layout because `CoachStatusProvider` exists only inside the dashboard
 * shell, which the sign-up page cannot reach; Coach notices are neither used nor changed.
 */

export type RegistrationNotice = {
  verification: VerificationEmailMeta;
  /** `performance.now()` when the registration response arrived, so countdowns use the time already elapsed. */
  receivedAt: number;
};

type Stored = RegistrationNotice & { userId: number };

type RegistrationNoticeValue = {
  store: (userId: number, verification: VerificationEmailMeta | null) => void;
  take: (userId: number) => RegistrationNotice | null;
};

const ABANDON_AFTER_MS = 60_000;

const RegistrationNoticeContext = createContext<RegistrationNoticeValue | null>(null);

export function RegistrationNoticeProvider({ children }: { children: React.ReactNode }) {
  const { status, user } = useAuth();
  const notice = useRef<Stored | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

  const clear = useCallback(() => {
    notice.current = null;
    if (timer.current !== null) {
      clearTimeout(timer.current);
      timer.current = null;
    }
  }, []);

  const store = useCallback(
    (userId: number, verification: VerificationEmailMeta | null) => {
      clear();
      notice.current = { userId, verification: verification ?? { delivery: "unavailable" }, receivedAt: performance.now() };
      timer.current = setTimeout(clear, ABANDON_AFTER_MS);
    },
    [clear],
  );

  const take = useCallback(
    (userId: number): RegistrationNotice | null => {
      const current = notice.current;
      if (current === null || current.userId !== userId) return null;
      clear();
      return { verification: current.verification, receivedAt: current.receivedAt };
    },
    [clear],
  );

  // Another account, or none: the notice belongs only to the account that registered.
  const userId = status === "authenticated" ? (user?.id ?? null) : null;
  useEffect(() => {
    if (notice.current === null) return;
    if (status === "loading") return;
    if (userId !== notice.current.userId) clear();
  }, [status, userId, clear]);

  useEffect(() => clear, [clear]);

  const value = useMemo(() => ({ store, take }), [store, take]);
  return <RegistrationNoticeContext value={value}>{children}</RegistrationNoticeContext>;
}

export function useRegistrationNotice(): RegistrationNoticeValue {
  const context = useContext(RegistrationNoticeContext);
  if (!context) throw new Error("useRegistrationNotice must be used inside <RegistrationNoticeProvider>.");
  return context;
}
