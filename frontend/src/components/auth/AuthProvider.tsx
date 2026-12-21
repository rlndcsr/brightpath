"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from "react";
import { flushSync } from "react-dom";
import { ApiError, authApi, type Account, type LoginInput, type RegisterInput, type VerificationEmailMeta } from "@/lib/api";

// Client-side view of the session (data-model.md "AuthState"). It only mirrors what the backend says
// (GET /api/v1/auth/me); the backend remains authoritative for every access decision. The account is
// held in memory only, never in Web Storage (FR-077).

export type AuthStatus = "loading" | "authenticated" | "unauthenticated" | "error";
export type AuthReason = "restricted" | "expired" | null;

export type AuthState = { status: AuthStatus; user: Account | null; reason: AuthReason };

type AuthContextValue = AuthState & {
  /** Re-check the session with the backend. Resolves to the resulting status. */
  refresh: () => Promise<AuthStatus>;
  retry: () => Promise<AuthStatus>;
  /**
   * Creates the account and signs it in. Also returns `meta.verification_email` (Feature 003 TC-4), which only the
   * registration notice uses; null when the response carries none.
   */
  register: (input: RegisterInput) => Promise<{ account: Account; verificationEmail: VerificationEmailMeta | null }>;
  login: (input: LoginInput) => Promise<Account>;
  /** Ends the session. Rejects (and keeps the state) only when the outcome is unknown. */
  logout: () => Promise<void>;
  /** Mirrors names the backend just confirmed (PATCH /api/v1/profile response) into the shared state (FR-091). */
  applyProfile: (names: { first_name: string; last_name: string }) => void;
};

const AuthContext = createContext<AuthContextValue | null>(null);

const RECHECK_INTERVAL_MS = 30_000;

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [state, setState] = useState<AuthState>({ status: "loading", user: null, reason: null });
  const lastCheck = useRef(0);
  const statusRef = useRef<AuthStatus>("loading");
  // Incremented by every authoritative write (Sign In, Sign Up, Sign Out, profile update). A session check that
  // started before such a write must not overwrite it with older data when it finishes (research.md R43).
  const writeVersion = useRef(0);

  useEffect(() => {
    statusRef.current = state.status;
  }, [state.status]);

  // State is only updated in the promise callbacks, i.e. when the backend answers.
  const refresh = useCallback((): Promise<AuthStatus> => {
    lastCheck.current = Date.now();
    const startedAt = writeVersion.current;
    return authApi.me().then(
      ({ data }): AuthStatus => {
        if (writeVersion.current !== startedAt) return statusRef.current;
        setState({ status: "authenticated", user: data, reason: null });
        return "authenticated";
      },
      (error: unknown): AuthStatus => {
        if (error instanceof ApiError && (error.status === 401 || error.status === 403)) {
          const restricted = error.status === 403;
          setState((prev) => ({
            status: "unauthenticated",
            user: null,
            reason: restricted ? "restricted" : prev.status === "authenticated" ? "expired" : prev.reason,
          }));
          return "unauthenticated";
        }
        // Network failure, timeout, 429 or 5xx: never treated as signed out. A failed background
        // re-check keeps a confirmed session on screen; a failed first check shows the error state.
        if (statusRef.current === "authenticated") return "authenticated";
        setState({ status: "error", user: null, reason: null });
        return "error";
      },
    );
  }, []);

  const retry = useCallback(() => {
    setState((prev) => ({ ...prev, status: "loading" }));
    return refresh();
  }, [refresh]);

  useEffect(() => {
    void refresh();

    // Re-check when a page is restored from the back/forward cache or the tab becomes visible again,
    // so a session ended elsewhere is reflected (throttled).
    const recheck = () => {
      if (Date.now() - lastCheck.current >= RECHECK_INTERVAL_MS) void refresh();
    };
    const onPageShow = (event: PageTransitionEvent) => {
      if (event.persisted) void refresh();
    };
    // A page entering the back/forward cache is stored as rendered. Drop the account from memory first
    // (committed synchronously), so a page restored after Sign Out elsewhere never shows account data
    // before the backend has confirmed the session again (FR-077, quickstart J2).
    const onPageHide = (event: PageTransitionEvent) => {
      if (event.persisted) flushSync(() => setState({ status: "loading", user: null, reason: null }));
    };
    const onVisibility = () => {
      if (document.visibilityState === "visible") recheck();
    };
    window.addEventListener("pageshow", onPageShow);
    window.addEventListener("pagehide", onPageHide);
    document.addEventListener("visibilitychange", onVisibility);
    return () => {
      window.removeEventListener("pageshow", onPageShow);
      window.removeEventListener("pagehide", onPageHide);
      document.removeEventListener("visibilitychange", onVisibility);
    };
  }, [refresh]);

  const register = useCallback(async (input: RegisterInput) => {
    const { data, meta } = await authApi.register(input);
    lastCheck.current = Date.now();
    writeVersion.current += 1;
    setState({ status: "authenticated", user: data, reason: null });
    return { account: data, verificationEmail: meta?.verification_email ?? null };
  }, []);

  const login = useCallback(async (input: LoginInput) => {
    const { data } = await authApi.login(input);
    lastCheck.current = Date.now();
    writeVersion.current += 1;
    setState({ status: "authenticated", user: data, reason: null });
    return data;
  }, []);

  const applyProfile = useCallback((names: { first_name: string; last_name: string }) => {
    writeVersion.current += 1;
    setState((prev) =>
      prev.user ? { ...prev, user: { ...prev.user, profile: { first_name: names.first_name, last_name: names.last_name } } } : prev,
    );
  }, []);

  const logout = useCallback(async () => {
    try {
      await authApi.logout();
    } catch (error) {
      // Only 200 or 401 confirm that this browser holds no usable session or Remember Me credential (FR-061):
      // 401 means the request's cookies authenticated nothing. Restricted accounts get 200 too. Anything else
      // (network, timeout, 419 after one retry, 403, 429, 5xx) leaves the outcome unknown, so the state is kept
      // and the user is told Sign Out didn't complete.
      if (!(error instanceof ApiError && error.status === 401)) throw error;
    }
    writeVersion.current += 1;
    setState({ status: "unauthenticated", user: null, reason: null });
  }, []);

  const value = useMemo<AuthContextValue>(
    () => ({ ...state, refresh, retry, register, login, logout, applyProfile }),
    [state, refresh, retry, register, login, logout, applyProfile],
  );

  return <AuthContext value={value}>{children}</AuthContext>;
}

export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext);
  if (!context) throw new Error("useAuth must be used inside <AuthProvider>.");
  return context;
}
