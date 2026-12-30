"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { ApiError, coachApi, type CoachStatus } from "@/lib/api";

/**
 * Backend-confirmed Coach state for the signed-in workspace (FR-073 to FR-076; contracts/ui-routes.md §2, §3;
 * research R20). It mirrors `GET /api/v1/coach` only: the backend decides state and capabilities, and refuses every
 * request on its own. Held in memory, keyed by the account ID, never in Web Storage.
 *
 * - Loads once the session is confirmed; another account starts again from "loading".
 * - `refresh()` re-reads the state after a Coach mutation or a 403 or 409. It keeps the current state on screen
 *   meanwhile, so a page holding unsaved input is never unmounted by a background refresh.
 * - `apply()` takes the §1 shape returned by a mutation (activation, lifecycle) directly.
 * - Every load, refresh and apply takes a sequence number; an older response never overwrites a newer state.
 * - A 401 or 403 re-checks the session, so the Feature 001 handling (Sign In) applies.
 */

export type CoachStatusPhase = "loading" | "ready" | "error";

/**
 * A one-time confirmation of a backend-confirmed mutation, shown once by the page it names (activation → Coach
 * Dashboard; Save and exit → Home, FR-036; a saved or published service → its editor or preview, Feature 004). In
 * memory only: never Web Storage or the URL.
 */
export type CoachNotice = { page: "home" | "dashboard" | "service"; text: string };

type CoachStatusValue = {
  phase: CoachStatusPhase;
  coach: CoachStatus | null;
  refresh: () => Promise<CoachStatus | null>;
  retry: () => void;
  /** Takes a mutation's §1 state; an optional notice is shown once by the Coach Dashboard. */
  apply: (next: CoachStatus, notice?: string) => void;
  /** Holds a notice for the next page it names. Call only after the backend confirmed the change. */
  flash: (notice: CoachNotice) => void;
  notice: CoachNotice | null;
  clearNotice: () => void;
};

type State = { owner: number | null; phase: CoachStatusPhase; coach: CoachStatus | null; notice: CoachNotice | null };

const Context = createContext<CoachStatusValue | null>(null);

export function CoachStatusProvider({ children }: { children: React.ReactNode }) {
  const auth = useAuth();
  const { refresh: refreshAuth } = auth;
  const userId = auth.status === "authenticated" ? (auth.user?.id ?? null) : null;
  const [state, setState] = useState<State>({ owner: null, phase: "loading", coach: null, notice: null });
  const sequence = useRef(0);

  // Another account (or none) never sees the previous account's state, not even for one render.
  const current: State = state.owner === userId ? state : { owner: userId, phase: "loading", coach: null, notice: null };

  const load = useCallback(
    (owner: number): Promise<CoachStatus | null> => {
      const id = ++sequence.current;
      return coachApi.status().then(
        ({ data }) => {
          if (id !== sequence.current) return null;
          setState((prev) => ({ owner, phase: "ready", coach: data, notice: prev.owner === owner ? prev.notice : null }));
          return data;
        },
        (error: unknown) => {
          if (id !== sequence.current) return null;
          if (error instanceof ApiError && (error.status === 401 || error.status === 403)) void refreshAuth();
          // A failed refresh keeps a confirmed state on screen; a failed first load shows the error card.
          setState((prev) => (prev.owner === owner && prev.coach ? prev : { owner, phase: "error", coach: null, notice: null }));
          return null;
        },
      );
    },
    [refreshAuth],
  );

  useEffect(() => {
    if (userId === null) {
      sequence.current += 1;
      return;
    }
    void load(userId);
  }, [userId, load]);

  const refresh = useCallback(() => (userId === null ? Promise.resolve(null) : load(userId)), [userId, load]);

  const retry = useCallback(() => {
    if (userId === null) return;
    setState({ owner: userId, phase: "loading", coach: null, notice: null });
    void load(userId);
  }, [userId, load]);

  const apply = useCallback(
    (next: CoachStatus, notice = "") => {
      if (userId === null) return;
      sequence.current += 1;
      setState({ owner: userId, phase: "ready", coach: next, notice: notice ? { page: "dashboard", text: notice } : null });
    },
    [userId],
  );

  const flash = useCallback(
    (notice: CoachNotice) => setState((prev) => (prev.owner === userId && userId !== null ? { ...prev, notice } : prev)),
    [userId],
  );

  const clearNotice = useCallback(() => setState((prev) => (prev.notice ? { ...prev, notice: null } : prev)), []);

  const value = useMemo<CoachStatusValue>(
    () => ({ phase: current.phase, coach: current.coach, refresh, retry, apply, flash, notice: current.notice, clearNotice }),
    [current.phase, current.coach, current.notice, refresh, retry, apply, flash, clearNotice],
  );

  return <Context value={value}>{children}</Context>;
}

export function useCoachStatus(): CoachStatusValue {
  const value = useContext(Context);
  if (!value) throw new Error("useCoachStatus must be used inside <CoachStatusProvider>.");
  return value;
}

/**
 * Takes the notice meant for `page` once, on mount, and clears it so it never shows again. The text is written into
 * the page's polite live region one frame after mount (`announced`), so screen readers announce it (ui-routes §8).
 */
export function useOneTimeNotice(page: CoachNotice["page"]): { message: string; announced: boolean } {
  const { notice, clearNotice } = useCoachStatus();
  const [message] = useState(notice?.page === page ? notice.text : "");
  const [announced, setAnnounced] = useState(false);

  useEffect(() => {
    if (!message) return;
    clearNotice();
    const frame = requestAnimationFrame(() => setAnnounced(true));
    return () => cancelAnimationFrame(frame);
  }, [message, clearNotice]);

  return { message, announced };
}

/** True for states that have a Coach profile (everything except `none` and `draft`). */
export const hasCoachProfile = (coach: CoachStatus | null) => !!coach && coach.state !== "none" && coach.state !== "draft";
